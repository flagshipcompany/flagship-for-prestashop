<?php
require __DIR__.'/bootstrap.php';

function expectInvalid(callable $run, string $label): void
{
    try {
        $run();
    } catch (InvalidArgumentException $e) {
        echo "PASS $label\n";
        return;
    }
    throw new RuntimeException($label);
}

$box = ['model' => 'Small', 'width' => '1', 'height' => '2', 'length' => '3', 'weight' => '0.5', 'max_weight' => '10'];
expectSame(0.5, FlagshipInputs::box($box)['weight'], 'Valid decimal box weight');
foreach (['model' => str_repeat('x', 26), 'length' => '1.5', 'width' => '-1', 'height' => '0', 'weight' => 'NaN', 'max_weight' => '0.1'] as $name => $bad) {
    expectInvalid(fn() => FlagshipInputs::box([$name => $bad] + $box), "Reject invalid $name");
}

$input = [
    'flagship_state' => '90', 'flagship_city' => 'Montreal', 'flagship_postal_code' => 'H2X 1Y4',
    'flagship_name' => 'Store', 'flagship_attn' => 'Test', 'flagship_phone' => '5145550100',
    'flagship_addr' => '1 Sample St', 'flagship_test_env' => '0', 'flagship_packing_api' => '0',
    'flagship_tracking_email' => '0', 'flagship_email_on_label' => '0', 'flagship_residential' => '1',
    'flagship_fee' => '2.50', 'flagship_markup' => '0',
];
$settings = FlagshipInputs::settings($input, [90]);
expectSame(0.0, $settings['flagship_markup'], 'Allow zero markup');
foreach (['flagship_fee' => '-2', 'flagship_markup' => 'INF', 'flagship_state' => '91', 'flagship_city' => [], 'flagship_test_env' => '2'] as $name => $bad) {
    expectInvalid(fn() => FlagshipInputs::settings([$name => $bad] + $input, [90]), "Reject invalid $name");
}

$client = new StubClient('fixture', SMARTSHIP_API_URL);
$client->responses = [[302, ''], [500, '{"content":["sensitive"]}'], [0, false], [200, 'sensitive']];
ob_start();
foreach (['redirect', 'HTTP error', 'network error', 'malformed JSON'] as $case) {
    $result = $client->createQuote(['address' => 'sensitive']);
    if ($result !== []) {
        throw new RuntimeException($case);
    }
}
expectSame('', ob_get_clean(), 'API failures return no raw output');
expectSame(4, count(PrestaShopLogger::$messages), 'Failures are recorded');
expectSame(false, (bool) preg_grep('/sensitive|fixture/', PrestaShopLogger::$messages), 'No token or payload in logs');
$options = $client->requests[0];
expectSame(false, $options[CURLOPT_FOLLOWLOCATION], 'No redirects');
expectSame(true, $options[CURLOPT_TIMEOUT] > 0 && $options[CURLOPT_CONNECTTIMEOUT] > 0, 'Bounded timeouts');
expectSame(true, $options[CURLOPT_SSL_VERIFYPEER] && $options[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS checks enabled');
$other = new StubClient('fixture', 'https://example.invalid');
expectSame(false, $other->validateToken(), 'Unrecognized API origin rejected before transport');
$client->responses = [[200, '{"content":{"id":17}}'], [200, '{"content":{"id":12}}']];
expectSame([], $client->updateShipment(12, []), 'Reject mismatched shipment ID');
expectSame(12, $client->updateShipment(12, [])['id'], 'Accept matching shipment ID');

class SettingsModule extends FlagshipShipping
{
    public function __construct(public StubClient $client) {}
    protected function apiClient(string $token, bool $test): FlagshipApiClient { return $this->client; }
    public function save(array $settings, $token) { return $this->saveSettings($settings, $token); }
}

$module = new SettingsModule($client);
Configuration::$values['flagship_api_token'] = 'existing';
// FlagShip's CheckToken controller returns an empty HTTP 200 or a 403.
$client->responses = [[200, ''], [403, ''], [200, '']];
expectSame('saved', $module->save($settings, ''), 'Save migrates legacy credential');
expectSame('existing', FlagshipCredentials::read(), 'Migrated token is readable');
expectSame(false, str_contains(Configuration::$values['flagship_api_token'], 'existing'), 'Stored token is encrypted');
$before = Configuration::$values;
expectSame('error', $module->save(['flagship_fee' => 20] + $settings, 'invalid'), 'Reject unverified rotation');
expectSame($before, Configuration::$values, 'Rejected rotation changes no settings');
$settings['flagship_test_env'] = 1;
expectSame('error', $module->save($settings, ''), 'Environment switch requires replacement token');
expectSame('saved', $module->save($settings, 'replacement'), 'Rotate validated token');
expectSame('replacement', FlagshipCredentials::read(), 'Replacement available to shop');
Configuration::$values['flagship_test_env'] = 0;
expectSame('', FlagshipCredentials::read(), 'Encrypted test token cannot be used in live mode');
Configuration::$values['flagship_api_token'] = 'fs:v1:invalid';
expectSame('', FlagshipCredentials::read(), 'Unreadable credential fails closed');

$client->responses = [
    [200, '{"content":{"ups":[{"courier_description":"UPS Standard"}]}}'],
    [200, '{"content":{"ups":[{}]}}'],
    [200, '{"content":false}'],
    [200, 'not-json'],
];
expectSame('UPS Standard', $client->getAvailableServices()['ups'][0]['courier_description'], 'Accept valid carrier catalog');
expectSame([], $client->getAvailableServices(), 'Reject malformed carrier catalog');
expectSame(false, $client->validateToken(), 'Reject negative validation response');
expectSame(false, $client->validateToken(), 'Reject malformed validation response');

expectSame(true, FlagshipCredentials::supported(), 'OpenSSL AES-256-GCM is available');
$token = 'fixture-credential';
$stored = FlagshipCredentials::encrypt($token, false);
expectSame(true, str_starts_with($stored, 'fs:v2:'), 'New tokens use the OpenSSL format');
expectSame(false, $stored === FlagshipCredentials::encrypt($token, false), 'Each save uses a fresh IV');
Configuration::$values['flagship_api_token'] = $stored;
expectSame($token, FlagshipCredentials::read(), 'OpenSSL round trip in live mode');

$bytes = base64_decode(substr($stored, strlen('fs:v2:')), true);
foreach (['IV' => 0, 'tag' => 12, 'ciphertext' => 28] as $part => $offset) {
    $changed = $bytes;
    $changed[$offset] = chr(ord($changed[$offset]) ^ 1);
    Configuration::$values['flagship_api_token'] = 'fs:v2:'.base64_encode($changed);
    expectSame('', FlagshipCredentials::read(), "Reject modified $part");
}

foreach (['fs:v2:!', 'fs:v2:'.base64_encode(substr($bytes, 0, 27)), 'fs:v3:unknown'] as $broken) {
    Configuration::$values['flagship_api_token'] = $broken;
    expectSame('', FlagshipCredentials::read(), 'Reject malformed or unknown credential format');
}

$settings['flagship_test_env'] = 0;
$client->responses = [[200, '{"content":true}']];
if (function_exists('sodium_crypto_secretbox') && function_exists('sodium_crypto_secretbox_open')) {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $legacyKey = hash_hkdf('sha256', _COOKIE_KEY_, 32, 'flagshipshipping/live/v1');
    $legacy = sodium_crypto_secretbox($token, $nonce, $legacyKey);
    Configuration::$values['flagship_api_token'] = 'fs:v1:'.base64_encode($nonce.$legacy);
    expectSame($token, FlagshipCredentials::read(), 'Existing Sodium credential remains readable');
    expectSame('saved', $module->save($settings, ''), 'Settings save migrates Sodium credential');
} else {
    Configuration::$values['flagship_api_token'] = 'fs:v1:'.base64_encode(random_bytes(64));
    expectSame('', FlagshipCredentials::read(), 'No Sodium means no legacy decryption');
    expectSame('error', $module->save($settings, ''), 'Missing legacy token requires re-entry');
    expectSame('saved', $module->save($settings, $token), 'Replace legacy credential without Sodium');
}
expectSame(true, str_starts_with(Configuration::$values['flagship_api_token'], 'fs:v2:'), 'Save upgrades legacy format');
expectSame($token, FlagshipCredentials::read(), 'Upgraded credential is readable with OpenSSL');
