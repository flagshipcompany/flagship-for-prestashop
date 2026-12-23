<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FlagshipInputs
{
    protected const SWITCHES = ['test_env', 'residential', 'packing_api', 'tracking_email', 'email_on_label'];

    public static function settings(array $input, array $provinceIds): array
    {
        $settings = [];
        foreach (self::SWITCHES as $name) {
            $field = 'flagship_'.$name;
            $settings[$field] = self::toggle($input[$field] ?? null);
        }

        foreach (['fee', 'markup'] as $name) {
            $field = 'flagship_'.$name;
            $value = $input[$field] ?? '';
            $settings[$field] = self::amount($value === '' ? '0' : $value, $name);
        }

        $province = filter_var($input['flagship_state'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($province, array_map('intval', $provinceIds), true)) {
            throw new InvalidArgumentException('Select a valid shipper province.');
        }
        $settings['flagship_state'] = $province;

        foreach (['postal_code', 'city', 'attn', 'name', 'phone', 'phone_ext', 'addr', 'suite'] as $name) {
            $field = 'flagship_'.$name;
            $optional = in_array($name, ['phone_ext', 'suite'], true);
            $settings[$field] = self::text($input[$field] ?? '', $name, $optional);
        }

        return $settings;
    }

    protected static function toggle($value): int
    {
        if (!in_array($value, ['0', '1', 0, 1], true)) {
            throw new InvalidArgumentException('Select enabled or disabled for each switch.');
        }

        return (int) $value;
    }

    protected static function text($value, string $name, bool $optional = false): string
    {
        if (!is_string($value) || !preg_match('/^[^<>[:cntrl:]]*$/uD', $value)) {
            throw new InvalidArgumentException("Invalid characters in $name.");
        }
        if (!$optional && trim($value) === '') {
            throw new InvalidArgumentException("Please enter $name.");
        }

        return trim($value);
    }

    protected static function amount($value, string $name): float
    {
        if (!is_string($value) || !preg_match('/^[0-9]+(?:\.[0-9]{1,2})?$/D', $value) || !is_finite((float) $value)) {
            throw new InvalidArgumentException("Enter a nonnegative $name with up to two decimal places.");
        }

        return (float) $value;
    }

    public static function box(array $input): array
    {
        $model = self::text($input['model'] ?? '', 'box model');
        if (Tools::strlen($model) > 25) {
            throw new InvalidArgumentException('Box models are limited to 25 characters.');
        }

        $box = ['model' => $model];
        foreach (['length', 'width', 'height'] as $name) {
            $box[$name] = self::dimension($input[$name] ?? null);
        }

        $box['weight'] = self::amount($input['weight'] ?? null, 'weight');
        $box['max_weight'] = self::amount($input['max_weight'] ?? null, 'maximum weight');
        if ($box['weight'] <= 0 || $box['max_weight'] > 99.99 || $box['weight'] > $box['max_weight']) {
            throw new InvalidArgumentException('Use weights from 0.01 to 99.99. Maximum weight must cover box weight.');
        }

        return $box;
    }

    protected static function dimension($value): int
    {
        $dimension = filter_var($value, FILTER_VALIDATE_INT);
        if (!$dimension || $dimension < 1 || $dimension > 4294967295) {
            throw new InvalidArgumentException('Box dimensions must be positive whole numbers.');
        }

        return $dimension;
    }
}
