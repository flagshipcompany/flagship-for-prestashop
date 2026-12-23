<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class FlagshipApiClient
{
    public function __construct(
        protected string $token,
        protected string $baseUrl
    ) {
    }

    public function getAvailableServices(): array
    {
        $groups = $this->request('GET', '/ship/available_services');
        $valid = fn($services, $courier) => $this->validServices((string) $courier, $services);
        $checked = array_filter($groups, $valid, ARRAY_FILTER_USE_BOTH);
        return $checked === $groups ? array_filter($groups) : [];
    }

    protected function validServices(string $courier, $services): bool
    {
        if (!is_array($services) || !preg_match('/^[a-zA-Z0-9 _-]+$/D', $courier)) {
            return false;
        }

        $valid = fn($service) => is_string($service['courier_description'] ?? null)
            && trim($service['courier_description']) !== ''
            && !preg_match('/[<>[:cntrl:]]/', $service['courier_description']);
        return array_filter($services, $valid) === $services;
    }

    public function validateToken(): bool
    {
        return $this->request('GET', '/check-token') === ['valid' => true];
    }

    public function createQuote(array $payload): array
    {
        return $this->request('POST', '/ship/rates', $payload);
    }

    public function prepareShipment(array $payload): array
    {
        return $this->shipment($this->request('POST', '/ship/prepare', $payload));
    }

    public function updateShipment(int $shipmentId, array $payload): array
    {
        $result = $this->request('PUT', '/ship/shipments/'.$shipmentId, $payload);
        return $this->shipment($result, $shipmentId);
    }

    public function getShipmentById(int $shipmentId): array
    {
        $result = $this->request('GET', '/ship/shipments/'.$shipmentId);
        return $this->shipment($result, $shipmentId);
    }

    protected function shipment(array $result, ?int $expectedId = null): array
    {
        $id = filter_var($result['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1 || ($expectedId !== null && $id !== $expectedId)) {
            return [];
        }

        $result['id'] = $id;
        return $result;
    }

    public function packingRequest(array $payload): array
    {
        $result = $this->request('POST', '/ship/packing', $payload);
        $packages = $result['packages'] ?? null;
        if (!is_array($packages) || !$packages) {
            return [];
        }

        return array_filter($packages, [$this, 'validPackage']) === $packages ? $result : [];
    }

    protected function validPackage($package): bool
    {
        if (!is_string($package['box_model'] ?? null)) {
            return false;
        }

        $dimensions = array_intersect_key($package, array_flip(['length', 'width', 'height', 'weight']));
        $positive = fn($value) => is_numeric($value) && is_finite((float) $value) && $value > 0;
        return count(array_filter($dimensions, $positive)) === 4;
    }

    protected function request(string $method, string $path, ?array $payload = null): array
    {
        if (!in_array($this->baseUrl, [SMARTSHIP_API_URL, SMARTSHIP_TEST_API_URL], true)) {
            return [];
        }
        if (!preg_match('/^[!-~]+$/D', $this->token)) {
            return [];
        }

        $options = $this->options($method, $path, $payload);
        if (!$options) {
            return [];
        }

        [$status, $body] = $this->send($options);
        if ($status < 200 || $status >= 300 || !is_string($body)) {
            return $this->failure($method, $path, $status);
        }

        // FlagShip confirms a valid token with an empty HTTP 200 response.
        if ($path === '/check-token' && trim($body) === '') {
            return ['valid' => $status === 200];
        }

        $data = json_decode($body, true);
        if ($path === '/check-token') {
            return ['valid' => $status === 200 && is_array($data) && isset($data['content'])
                && $data['content'] !== false && empty($data['error'])];
        }
        if (!is_array($data['content'] ?? null)) {
            return $this->failure($method, $path, $status);
        }

        return $data['content'];
    }

    protected function options(string $method, string $path, ?array $payload): array
    {
        $options = [
            CURLOPT_URL => $this->baseUrl.$path,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['X-Smartship-Token: '.$this->token, 'Accept: application/json'],
        ];
        if ($payload === null) {
            return $options;
        }

        $body = json_encode($payload);
        if ($body === false) {
            return [];
        }

        $options[CURLOPT_HTTPHEADER][] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = $body;
        return $options;
    }

    protected function send(array $options): array
    {
        $curl = curl_init();
        if (!$curl || !curl_setopt_array($curl, $options)) {
            return [0, false];
        }

        $body = curl_exec($curl);
        return [(int) curl_getinfo($curl, CURLINFO_HTTP_CODE), $body];
    }

    protected function failure(string $method, string $path, int $status): array
    {
        // The paths are internal constants or numeric shipment IDs. Never log headers or bodies.
        PrestaShopLogger::addLog("FlagShip $method $path failed (HTTP $status)", 3);
        return [];
    }
}
