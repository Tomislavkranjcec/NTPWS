<?php
declare(strict_types=1);

namespace App\Core;

/**
 * CSRF zaštita (synchronizer token). Autentifikacija se temelji na kolačiću sesije,
 * pa svaki zahtjev koji mijenja podatke mora poslati zaglavlje X-CSRF-Token.
 */
final class Csrf
{
    private const KEY = '_csrf';

    public static function token(): string
    {
        $token = Session::get(self::KEY);
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            Session::set(self::KEY, $token);
        }
        return $token;
    }

    public static function rotate(): string
    {
        Session::set(self::KEY, null);
        return self::token();
    }

    public static function verify(Request $request): void
    {
        if (in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $sent = $request->header('x-csrf-token') ?? (string) $request->post('_csrf', '');
        $expected = Session::get(self::KEY);
        if (!is_string($expected) || $sent === '' || !hash_equals($expected, $sent)) {
            throw new HttpException(403, 'CSRF_INVALID', 'Sigurnosni token nije ispravan. Osvježite stranicu i pokušajte ponovno.');
        }
    }
}
