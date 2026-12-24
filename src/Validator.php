<?php
declare(strict_types=1);

/** An error whose message is safe to show to the person using the panel. */
final class UserError extends RuntimeException
{
}

/** Every value that can reach OSCam goes through here first. */
final class V
{

    private static function match(string $pattern, string $value, string $message): string
    {
        if (preg_match($pattern, $value) !== 1) {
            throw new UserError($message);
        }
        return $value;
    }

    public static function panelUser(string $v): string
    {
        return self::match('/^[A-Za-z0-9_.-]{3,32}$/D', trim($v), 'Username: 3-32 letters, digits, dot, dash or underscore');
    }

    public static function clientUser(string $v): string
    {
        return self::match('/^(?=.{3,32}$)[A-Za-z0-9_.!@#-]+(?: [A-Za-z0-9_.!@#-]+)*$/D', trim($v),
            'Client username: 3-32 characters (letters, digits and _ . ! @ # -)');
    }

    public static function clientPassword(string $v): string
    {
        return self::match('/^[\x21-\x7e]{6,32}$/D', $v, 'Client password: 6-32 visible characters, no spaces');
    }

    /** Shown in OSCam as the account description, so it must stay on one plain line. */
    public static function description(string $v): string
    {
        $v = trim($v);
        if (mb_strlen($v) > 60 || preg_match('/[\x00-\x1f\x7f#]/u', $v)) {
            throw new UserError('Description: up to 60 characters, one line, no # sign');
        }
        return $v;
    }

    public static function staffPassword(string $v, string $username): string
    {
        $kinds = 0;
        foreach (['/[a-z]/', '/[A-Z]/', '/\d/', '/[^A-Za-z0-9]/'] as $p) {
            $kinds += preg_match($p, $v);
        }
        if (strlen($v) < 10 || strlen($v) > 128 || $kinds < 2 || strcasecmp($v, $username) === 0) {
            throw new UserError('Password: at least 10 characters with two kinds (letters, digits, symbols)');
        }
        return $v;
    }

    /** @return int[] */
    public static function groups(string $raw): array
    {
        $out = [];
        foreach (preg_split('/[,\s]+/', trim($raw), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            if (!ctype_digit($part) || (int) $part < 1 || (int) $part > 64) {
                throw new UserError('Groups must be numbers from 1 to 64, separated by commas');
            }
            $out[(int) $part] = (int) $part;
        }
        sort($out);
        return $out;
    }

    public static function int(string $v, int $min, int $max, string $name): int
    {
        $v = trim($v) === '' ? (string) $min : trim($v);
        if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
            throw new UserError(sprintf(t('%s must be a number from %s to %s'), t($name), $min, $max));
        }
        return (int) $v;
    }

    /** Empty means no expiry. */
    public static function expiry(string $v): string
    {
        $v = trim($v);
        if ($v === '') {
            return '';
        }
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            throw new UserError(t('Invalid expiry date'));
        }
        if ($v < date('Y-m-d')) {
            throw new UserError('The expiry date cannot be in the past');
        }
        return $v;
    }

    public static function ipList(string $v): string
    {
        $ips = preg_split('/[,\s]+/', trim($v), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                throw new UserError('Allowed IPs must be a list of IP addresses');
            }
        }
        return implode(',', $ips);
    }
}
