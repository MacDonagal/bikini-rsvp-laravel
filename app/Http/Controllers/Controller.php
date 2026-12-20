<?php

namespace App\Http\Controllers;

use App\Models\ReplyMeta;
use App\Models\Rsvp;
use App\Models\Setting;
use App\Support\Event;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

abstract class Controller
{
    public const EDIT_COOKIE = 'bikini_reply';

    protected function validCsrf(Request $request): bool
    {
        $expected = (string) $request->session()->token();
        $given = $request->input('_token');

        return $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }

    /** Fermées par l'administration ou après RSVP_DEADLINE. */
    protected function registrationsClosed(): bool
    {
        return Event::deadlinePassed() || Setting::find('registrations_closed')?->value === '1';
    }

    /** [meta, réponse] pour un lien de modification, ou [null, null]. */
    protected function findReply(?string $token): array
    {
        if (! $token || strlen($token) > 64) {
            return [null, null];
        }
        $meta = ReplyMeta::where('edit_token', $token)->first();

        return $meta ? [$meta, Rsvp::find($meta->rsvp_id)] : [null, null];
    }

    /** Lien de modification mémorisé dans ce navigateur, s'il est toujours valide. */
    protected function cookieToken(Request $request): ?string
    {
        $token = $request->cookie(self::EDIT_COOKIE);
        if (! is_string($token) || $token === '') {
            return null;
        }

        return $this->findReply($token)[1] ? $token : null;
    }

    protected function editCookie(string $token): Cookie
    {
        return cookie(self::EDIT_COOKIE, $token, 400 * 24 * 60, '/', null, config('bikini.cookie_secure'), true, false, 'lax');
    }
}
