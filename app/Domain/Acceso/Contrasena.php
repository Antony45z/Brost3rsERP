<?php

namespace App\Domain\Acceso;

final class Contrasena
{
    public static function verificar(string $password, ?string $hash): bool
    {
        $parts = explode('$', $hash ?? '');
        if (count($parts) === 4 && $parts[0] === 'pbkdf2' && ctype_digit($parts[1])) {
            $iterations = (int) $parts[1];
            $salt = base64_decode($parts[2], true);
            $expected = base64_decode($parts[3], true);
            if ($iterations >= 100000 && $iterations <= 1000000 && is_string($salt) && strlen($salt) === 16 && is_string($expected) && strlen($expected) === 32) {
                return hash_equals($expected, hash_pbkdf2('sha256', $password, $salt, $iterations, 32, true));
            }
        }

        return $hash !== null && password_verify($password, $hash);
    }

    public static function crear(string $password): string
    {
        $salt = random_bytes(16);
        $key = hash_pbkdf2('sha256', $password, $salt, 600000, 32, true);

        return implode('$', ['pbkdf2', '600000', base64_encode($salt), base64_encode($key)]);
    }
}
