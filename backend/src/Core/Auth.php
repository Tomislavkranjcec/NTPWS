<?php
declare(strict_types=1);

namespace App\Core;

use App\Repositories\UserRepository;

/**
 * Trenutni korisnik. Korisnik se pri SVAKOM zahtjevu ponovno učitava iz baze,
 * pa deaktivacija računa ili promjena uloge odmah vrijedi i za već otvorene sesije.
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        $id = Session::get('user_id');
        if (!is_int($id)) {
            return null;
        }
        $user = (new UserRepository())->findById($id);
        if ($user === null || !$user['is_active']) {
            // Račun obrisan ili deaktiviran: sesija se odmah poništava
            Session::set('user_id', null);
            return null;
        }
        // Lozinka promijenjena u drugoj sesiji -> ova sesija više ne vrijedi
        $stamp = Session::get('auth_stamp');
        if ($stamp !== self::stamp($user)) {
            Session::set('user_id', null);
            return null;
        }
        return self::$user = $user;
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        Session::set('auth_stamp', self::stamp($user));
        Csrf::rotate();
        self::$user = $user;
        self::$loaded = true;
    }

    /** Osvježava pečat nakon promjene lozinke u ovoj sesiji. */
    public static function refresh(array $user): void
    {
        Session::set('auth_stamp', self::stamp($user));
        self::$user = $user;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = null;
        self::$loaded = true;
    }

    public static function require(): array
    {
        $user = self::user();
        if ($user === null) {
            throw HttpException::unauthorized();
        }
        return $user;
    }

    public static function requirePermission(string $permission): array
    {
        $user = self::require();
        if (!Permissions::allows($user, $permission)) {
            throw HttpException::forbidden();
        }
        return $user;
    }

    public static function can(string $permission): bool
    {
        return Permissions::allows(self::user(), $permission);
    }

    private static function stamp(array $user): string
    {
        // Promjenom lozinke mijenja se hash, a time i pečat
        return substr(hash('sha256', $user['password_hash']), 0, 16);
    }
}
