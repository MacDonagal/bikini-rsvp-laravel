<?php

namespace App\Support;

/**
 * Jeton signé glissé dans le formulaire. À l'envoi, son empreinte sert de reçu unique :
 * un double clic ou un renvoi du formulaire n'enregistre qu'une seule réponse.
 */
class SubmissionToken
{
    public const MAX_AGE = 86400;

    private static function sign(string $payload): string
    {
        return hash_hmac('sha256', 'rsvp-submission-v3|'.$payload, (string) config('app.key'));
    }

    public static function make(): string
    {
        $payload = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=').'.'.time();

        return $payload.'.'.self::sign($payload);
    }

    /** Empreinte du reçu si le jeton est valide et récent, sinon null. */
    public static function receipt(mixed $token): ?string
    {
        if (! is_string($token) || substr_count($token, '.') !== 2) {
            return null;
        }
        [$random, $time, $signature] = explode('.', $token);
        $payload = $random.'.'.$time;
        if (! hash_equals(self::sign($payload), $signature) || ! ctype_digit($time)
            || time() - (int) $time > self::MAX_AGE) {
            return null;
        }

        return hash('sha256', $random);
    }
}
