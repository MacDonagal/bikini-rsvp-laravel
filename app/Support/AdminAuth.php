<?php

namespace App\Support;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * L'administrateur principal (ADMIN_USERNAME / ADMIN_PASSWORD du .env) gère l'équipe.
 * Les co-organisateurs sont en base, mot de passe haché (bcrypt).
 */
class AdminAuth
{
    public const NAME_MAX = 40;

    public const PASSWORD_MIN = 12;

    public static function ownerName(): string
    {
        return (string) config('bikini.admin_username');
    }

    public static function normalizeName(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value)));
    }

    public static function hash(string $password): string
    {
        return Hash::make($password);
    }

    /**
     * Vérifie un mot de passe. Les comptes créés par la version Python (« scrypt$… ») ne sont pas
     * reconnus : l'admin principal leur redonne un mot de passe depuis « Équipe d'organisation ».
     */
    public static function check(string $password, ?string $stored): bool
    {
        try {
            return is_string($stored) && str_starts_with($stored, '$') && Hash::check($password, $stored);
        } catch (Throwable) {
            return false;
        }
    }

    /** Nom de l'administrateur connecté, ou null. Un co-organisateur retiré est déconnecté aussitôt. */
    public static function current(Request $request): ?string
    {
        $name = $request->session()->get('admin_user');
        if ($request->session()->get('admin') !== true || ! is_string($name) || $name === '') {
            return null;
        }
        if ($name === self::ownerName()) {
            return $name;
        }

        return Admin::where('username', $name)->exists() ? $name : null;
    }

    public static function isAdmin(Request $request): bool
    {
        return self::current($request) !== null;
    }

    public static function isOwner(Request $request): bool
    {
        return self::current($request) === self::ownerName();
    }

    /** Résultat de la connexion : nom du compte, ou null. Même durée de calcul pour un nom inconnu. */
    public static function attempt(string $username, string $password): ?string
    {
        $usernameOk = hash_equals(self::ownerName(), $username);
        $passwordOk = hash_equals((string) config('bikini.admin_password'), $password);
        $account = $usernameOk ? null : Admin::where('username', self::normalizeName($username))->first();
        $accountOk = self::check($password, $account?->password_hash ?? self::dummyHash()) && $account !== null;
        if ($usernameOk && $passwordOk) {
            return self::ownerName();
        }

        return $accountOk ? $account->username : null;
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}
