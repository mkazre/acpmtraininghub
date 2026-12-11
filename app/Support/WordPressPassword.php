<?php

namespace App\Support;

/**
 * Verifies password hashes imported from WordPress so migrated members can log in
 * with their existing password. After a successful check the hash is upgraded to bcrypt.
 */
class WordPressPassword
{
    protected const ITOA64 = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function isWordPressHash(?string $hash): bool
    {
        return $hash && (str_starts_with($hash, '$P$') || str_starts_with($hash, '$H$') || str_starts_with($hash, '$wp') || (strlen($hash) === 32 && ctype_xdigit($hash)));
    }

    public static function check(string $password, string $hash): bool
    {
        // WordPress 6.8+: '$wp' . bcrypt( base64( hmac-sha384(password, 'wp-sha384') ) )
        if (str_starts_with($hash, '$wp')) {
            $pre = base64_encode(hash_hmac('sha384', trim($password), 'wp-sha384', true));

            return password_verify($pre, substr($hash, 3));
        }
        // Legacy phpass portable hashes
        if (str_starts_with($hash, '$P$') || str_starts_with($hash, '$H$')) {
            return hash_equals($hash, self::cryptPrivate($password, $hash));
        }
        // Very old plain md5
        if (strlen($hash) === 32 && ctype_xdigit($hash)) {
            return hash_equals($hash, md5($password));
        }

        return password_verify($password, $hash);
    }

    protected static function cryptPrivate(string $password, string $setting): string
    {
        $output = '*0';
        if (substr($setting, 0, 2) === $output) {
            $output = '*1';
        }
        $id = substr($setting, 0, 3);
        if ($id !== '$P$' && $id !== '$H$') {
            return $output;
        }
        $countLog2 = strpos(self::ITOA64, $setting[3]);
        if ($countLog2 < 7 || $countLog2 > 30) {
            return $output;
        }
        $count = 1 << $countLog2;
        $salt = substr($setting, 4, 8);
        if (strlen($salt) !== 8) {
            return $output;
        }
        $hash = md5($salt.$password, true);
        do {
            $hash = md5($hash.$password, true);
        } while (--$count);

        return substr($setting, 0, 12).self::encode64($hash, 16);
    }

    protected static function encode64(string $input, int $count): string
    {
        $output = '';
        $i = 0;
        do {
            $value = ord($input[$i++]);
            $output .= self::ITOA64[$value & 0x3F];
            if ($i < $count) {
                $value |= ord($input[$i]) << 8;
            }
            $output .= self::ITOA64[($value >> 6) & 0x3F];
            if ($i++ >= $count) {
                break;
            }
            if ($i < $count) {
                $value |= ord($input[$i]) << 16;
            }
            $output .= self::ITOA64[($value >> 12) & 0x3F];
            if ($i++ >= $count) {
                break;
            }
            $output .= self::ITOA64[($value >> 18) & 0x3F];
        } while ($i < $count);

        return $output;
    }
}
