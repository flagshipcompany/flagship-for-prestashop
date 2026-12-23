<?php
// Standalone CLI fixtures. No shop, credentials or network required.
if (PHP_SAPI !== 'cli') {
    exit;
}

define('_PS_VERSION_', '8.2.5');

define('_COOKIE_KEY_', bin2hex(random_bytes(32)));

class CarrierModule
{
    public object $context;
    public bool $active = true;
    public bool $configure = false;

    public function getPermission($permission, $employee)
    {
        return $this->configure && $permission === 'configure';
    }

    public function l($text) { return $text; }
    public function displayError($text) { return 'error'; }
    public function displayConfirmation($text) { return 'saved'; }
}

class PrestaShopLogger
{
    public static array $messages = [];
    public static function addLog($message, $level) { self::$messages[] = $message; }
}

class Country
{
    public static function getIsoById($id) { return 'CA'; }
}

class Tools
{
    public static function strlen($s) { return mb_strlen($s); }
}


class Carrier
{
    public string $name;

    public function __construct(int $id)
    {
        $this->name = [1 => 'Ground', 2 => 'Express', 3 => 'Unavailable'][$id];
    }
}

class Cart
{
    public int $id = 1;
    public int $id_shop = 1;
    public int $id_currency = 1;
    public int $id_address_delivery = 10;
    public array $products = [['id_product' => 12, 'quantity' => 1, 'weight' => 2]];

    public function getProducts(): array
    {
        return $this->products;
    }
}

class Address
{
    public static string $postalCode = 'H2X 1Y4';
    public string $postcode;
    public string $city = 'Montreal';
    public int $id_state = 0;
    public int $id_country = 4;

    public function __construct(public int $id)
    {
        $this->postcode = self::$postalCode;
    }
}

class Context
{
    public static function getContext(): object
    {
        static $context;
        return $context ??= (object) [
            'controller' => (object) ['php_self' => 'order'],
            'cart' => new Cart(),
            'cookie' => (object) ['rates' => 1, 'rate' => 'Ground-1-0,'],
        ];
    }
}

class Configuration
{
    public static array $values = ['flagship_markup' => 10, 'flagship_fee' => 2, 'flagship_state' => 0];

    public static function get(string $name)
    {
        return self::$values[$name] ?? false;
    }

    public static function updateValue(string $name, $value): bool
    {
        self::$values[$name] = $value;
        return true;
    }
}

class Cache
{
    public static array $values = [];

    public static function isStored(string $key): bool
    {
        return isset(self::$values[$key]);
    }

    public static function retrieve(string $key)
    {
        return self::$values[$key] ?? null;
    }

    public static function store(string $key, array $rates): void
    {
        self::$values[$key] = $rates;
    }
}

require_once dirname(__DIR__).'/flagshipshipping.php';

function expectSame($expected, $actual, string $label): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($label.' expected '.var_export($expected, true).' got '.var_export($actual, true));
    }
    echo "PASS $label\n";
}


class StubClient extends FlagshipApiClient
{
    public array $responses = [];
    public array $requests = [];

    protected function send(array $options): array
    {
        $this->requests[] = $options;
        if (!$this->responses) {
            throw new RuntimeException('Unexpected API request');
        }

        return array_shift($this->responses);
    }
}
