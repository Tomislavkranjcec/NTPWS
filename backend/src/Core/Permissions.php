<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Matrica ovlasti po ulogama. Backend provjerava ovlast prije svake zaštićene radnje;
 * skrivanje gumba u sučelju samo je pomoć korisniku, ne zaštita.
 */
final class Permissions
{
    public const ROLE_USER    = 'korisnik';
    public const ROLE_OFFICER = 'referent';
    public const ROLE_EDITOR  = 'urednik';
    public const ROLE_ADMIN   = 'administrator';

    private const MAP = [
        // Vijesti
        'news.create'        => [self::ROLE_EDITOR, self::ROLE_ADMIN],
        'news.edit_own'      => [self::ROLE_EDITOR, self::ROLE_ADMIN],
        'news.edit_any'      => [self::ROLE_ADMIN],
        'news_categories.manage' => [self::ROLE_ADMIN],
        // Korisnici
        'users.manage'       => [self::ROLE_ADMIN],
        'activity.view'      => [self::ROLE_ADMIN],
        // Prijave
        'reports.create'     => [self::ROLE_USER, self::ROLE_OFFICER, self::ROLE_EDITOR, self::ROLE_ADMIN],
        'reports.manage'     => [self::ROLE_OFFICER, self::ROLE_ADMIN],
        'reports.delete_any' => [self::ROLE_ADMIN],
        'report_categories.manage' => [self::ROLE_ADMIN],
        'comments.moderate'  => [self::ROLE_OFFICER, self::ROLE_ADMIN],
        // Ulaz u administracijsko sučelje
        'admin.access'       => [self::ROLE_OFFICER, self::ROLE_EDITOR, self::ROLE_ADMIN],
    ];

    public static function allows(?array $user, string $permission): bool
    {
        if ($user === null || empty($user['is_active'])) {
            return false;
        }
        return in_array($user['role'], self::MAP[$permission] ?? [], true);
    }

    /** Popis svih ovlasti korisnika – šalje se frontendu radi prikaza izbornika. */
    public static function forRole(string $role): array
    {
        $list = [];
        foreach (self::MAP as $permission => $roles) {
            if (in_array($role, $roles, true)) {
                $list[] = $permission;
            }
        }
        return $list;
    }
}
