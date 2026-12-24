<?php
declare(strict_types=1);

/** Encryption at rest, password hashing and TOTP. */
final class Security
{
    private string $key;

    public function __construct(string $base64Key)
    {
        $key = base64_decode($base64Key, true);
        if ($key === false || strlen($key) !== 32) {
            throw new RuntimeException('config "app_key" must be base64 of 32 bytes');
        }
        $this->key = $key;
    }

    /** $context binds the ciphertext to its row, so it cannot be copied onto another account. */
    public function encrypt(string $plain, string $context): string
    {
        $nonce = random_bytes(24);
        return base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, $context, $nonce, $this->key));
    }

    public function decrypt(string $token, string $context): string
    {
        $raw = (string) base64_decode($token, true);
        $plain = strlen($raw) > 24
            ? sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw, 24), $context, substr($raw, 0, 24), $this->key)
            : false;
        if ($plain === false) {
            throw new RuntimeException('cannot decrypt: wrong key or damaged data');
        }
        return $plain;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT);
    }

    public static function totpSecret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $out = '';
        for ($i = 0; $i < 32; $i++) {
            $out .= $alphabet[random_int(0, 31)];
        }
        return $out;
    }

    public static function totpCode(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $ch) {
            $bits .= str_pad(decbin((int) strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $ch)), 5, '0', STR_PAD_LEFT);
        }
        $bin = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $bin .= chr((int) bindec($byte));
            }
        }
        $mac = hash_hmac('sha1', pack('J', $step), $bin, true);
        $off = ord($mac[19]) & 15;
        $num = unpack('N', substr($mac, $off, 4))[1] & 0x7fffffff;
        return str_pad((string) ($num % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** The matching time step, newer than $lastStep (no replay), or null. */
    public static function totpMatch(string $secret, string $code, int $lastStep): ?int
    {
        $now = intdiv(time(), 30);
        for ($step = $now - 1; $step <= $now + 1; $step++) {
            if ($step > $lastStep && hash_equals(self::totpCode($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }
}
