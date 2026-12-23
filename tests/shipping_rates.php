<?php
require __DIR__.'/bootstrap.php';

class TestShipping extends FlagshipShipping
{
    public int $requests = 0;
    public bool $available = true;

    public function __construct()
    {
        $this->id_carrier = 1;
    }

    protected function fetchRates(Address $address, array $products): array
    {
        ++$this->requests;
        if (!$this->available) {
            return [];
        }

        $base = $products[0]['quantity'] * 10;
        $base += $address->postcode === 'H2X 1Y4' ? 0 : 20;

        return [
            ['service' => ['courier_name' => 'UPS', 'courier_desc' => 'Ground'], 'price' => ['subtotal' => $base]],
            ['service' => ['courier_name' => 'UPS', 'courier_desc' => 'Express'], 'price' => ['subtotal' => 50]],
        ];
    }
}

$module = new TestShipping();
$cart = Context::getContext()->cart;
$cost = fn() => $module->getOrderShippingCost($cart, 99);

expectSame(13.0, $cost(), 'First quote ignores legacy cookie and includes markup and fee');
$module->id_carrier = 2;
expectSame(57.0, $cost(), 'Second carrier uses its own price');
$module->id_carrier = 3;
expectSame(false, $cost(), 'Unquoted carrier is unavailable');
expectSame(1, $module->requests, 'One quote shared across carriers');

$module->id_carrier = 1;
$cart->products[0]['quantity'] = 2;
expectSame(24.0, $cost(), 'Quantity change refreshes price');
Address::$postalCode = 'V6B 1A1';
expectSame(46.0, $cost(), 'Address edit with same ID refreshes price');
$cart->id_address_delivery++;
$cost();
expectSame(4, $module->requests, 'Different address ID refreshes quote');
$cart->products[0]['id_product']++;
$cost();
expectSame(5, $module->requests, 'Different product refreshes quote');
$cart->id++;
$cost();
expectSame(6, $module->requests, 'Different cart refreshes quote');

Cache::$values = [];
$module->available = false;
expectSame(false, $cost(), 'New request with unavailable API cannot reuse an earlier price');

class PackedShipping extends FlagshipShipping
{
    public function __construct(public StubClient $client)
    {
        $this->id_carrier = 1;
    }

    protected function getBoxes(): array
    {
        return [['box_model' => 'Small', 'max_weight' => 10]];
    }

    protected function shopClient(?int $shopId = null): FlagshipApiClient
    {
        return $this->client;
    }
}

$client = new StubClient('fixture', SMARTSHIP_TEST_API_URL);
$module = new PackedShipping($client);
$cart->products[0] += ['name' => 'Book', 'is_virtual' => false, 'width' => 1, 'height' => 2, 'depth' => 3];
Configuration::$values['flagship_packing_api'] = 1;
$packing = [200, json_encode(['content' => ['packages' => [
    ['length' => 5, 'width' => 4, 'height' => 3, 'weight' => 4, 'box_model' => 'Small'],
]]])];
$quotes = [200, json_encode(['content' => [
    ['service' => ['courier_desc' => 'Ground'], 'price' => ['subtotal' => 30, 'taxes' => [5]]],
    ['service' => ['courier_desc' => 'Ground'], 'price' => ['subtotal' => 20]],
    ['service' => ['courier_desc' => 'Ground'], 'price' => ['subtotal' => -1]],
    ['service' => ['courier_desc' => 'Ground'], 'price' => ['subtotal' => 'invalid']],
]])];
$client->responses = [$packing, $quotes];
$cost = fn() => $module->getOrderShippingCost($cart, 99);
expectSame(24.0, $cost(), 'Packing uses lowest valid subtotal before PrestaShop tax');
$items = fn($n) => json_decode($client->requests[$n][CURLOPT_POSTFIELDS], true);
expectSame(2, count($items(0)['items']), 'Packing receives the correct product quantity');
expectSame('Small', $items(1)['packages']['items'][0]['description'], 'Packed box reaches quote request');
expectSame(24.0, $cost(), 'Repeated lookup reuses packing and quote');
$cart->id_shop++;
$client->responses = [$packing, [200, 'invalid']];
expectSame(false, $cost(), 'Different shop cannot reuse another shop quote');
$cart->id_currency++;
$client->responses = [$packing, $quotes];
expectSame(24.0, $cost(), 'Currency change refreshes the quote');
$cart->products[0]['weight']++;
$client->responses = [[200, '{"content":{"packages":[{}]}}']];
expectSame(false, $cost(), 'Invalid packing cannot supply a rate');
expectSame(7, count($client->requests), 'Failed packing skips the quote request');
