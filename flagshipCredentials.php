<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

final class FlagshipCredentials
{
    protected const PREFIX = 'fs:v2:';
    protected const LEGACY_PREFIX = 'fs:v1:';
    protected const CIPHER = 'aes-256-gcm';
    protected const IV_BYTES = 12;
    protected const TAG_BYTES = 16;

    public static function supported(): bool
    {
        return extension_loaded('openssl')
            && function_exists('openssl_encrypt')
            && function_exists('openssl_decrypt')
            && function_exists('openssl_get_cipher_methods')
            && in_array(self::CIPHER, openssl_get_cipher_methods(), true)
            && defined('_COOKIE_KEY_') && is_string(_COOKIE_KEY_) && _COOKIE_KEY_ !== '';
    }

    public static function read(?int $shopId = null): string
    {
        $stored = (string) Configuration::get('flagship_api_token', null, null, $shopId);
        if (!str_starts_with($stored, 'fs:')) {
            // Plaintext from older installations is migrated on the next settings save.
            return $stored;
        }

        if (!self::supported()) {
            return '';
        }

        $test = (bool) Configuration::get('flagship_test_env', null, null, $shopId);
        if (str_starts_with($stored, self::LEGACY_PREFIX)) {
            return self::readLegacy($stored, $test);
        }
        if (!str_starts_with($stored, self::PREFIX)) {
            return '';
        }

        $bytes = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        $headerSize = self::IV_BYTES + self::TAG_BYTES;
        if ($bytes === false || strlen($bytes) <= $headerSize) {
            return '';
        }

        $iv = substr($bytes, 0, self::IV_BYTES);
        $tag = substr($bytes, self::IV_BYTES, self::TAG_BYTES);
        $ciphertext = substr($bytes, $headerSize);
        $token = openssl_decrypt(
            $ciphertext, self::CIPHER, self::key($test, 'v2'), OPENSSL_RAW_DATA, $iv, $tag, self::PREFIX
        );

        return $token === false ? '' : $token;
    }

    public static function encrypt(string $token, bool $test): string
    {
        if (!self::supported() || $token === '') {
            throw new RuntimeException('Cannot protect the FlagShip API token.');
        }

        $iv = random_bytes(self::IV_BYTES);
        $ciphertext = openssl_encrypt(
            $token, self::CIPHER, self::key($test, 'v2'), OPENSSL_RAW_DATA, $iv, $tag, self::PREFIX, self::TAG_BYTES
        );
        if ($ciphertext === false || !is_string($tag) || strlen($tag) !== self::TAG_BYTES) {
            throw new RuntimeException('Could not encrypt the FlagShip API token.');
        }

        return self::PREFIX.base64_encode($iv.$tag.$ciphertext);
    }

    // Read-only migration path. New credentials never use Sodium.
    protected static function readLegacy(string $stored, bool $test): string
    {
        if (!function_exists('sodium_crypto_secretbox_open')) {
            return '';
        }

        $bytes = base64_decode(substr($stored, strlen(self::LEGACY_PREFIX)), true);
        $size = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
        if ($bytes === false || strlen($bytes) <= $size + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '';
        }

        $nonce = substr($bytes, 0, $size);
        $token = sodium_crypto_secretbox_open(substr($bytes, $size), $nonce, self::key($test, 'v1'));
        return $token === false ? '' : $token;
    }

    protected static function key(bool $test, string $version): string
    {
        $environment = $test ? 'test' : 'live';
        return hash_hkdf('sha256', _COOKIE_KEY_, 32, "flagshipshipping/$environment/$version");
    }
}
