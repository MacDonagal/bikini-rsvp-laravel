<?php

namespace App\Support;

use App\Models\Rsvp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Notifications Telegram aux organisateurs (bot + discussion). Facultatif. */
class Telegram
{
    private const HINTS = [
        'chat not found' => 'vérifie TELEGRAM_CHAT_ID (avec le signe moins pour un groupe) et que le bot est bien dans la discussion.',
        'unauthorized' => 'le jeton TELEGRAM_BOT_TOKEN est incorrect : recopie-le depuis @BotFather.',
        'not found' => 'le jeton TELEGRAM_BOT_TOKEN semble incorrect : recopie-le depuis @BotFather.',
        'kicked' => 'le bot a été retiré du groupe : ajoute-le à nouveau.',
        'blocked' => 'le bot est bloqué dans cette discussion : débloque-le.',
        'upgraded to a supergroup' => "le groupe a changé d'identifiant : refais getUpdates et mets à jour TELEGRAM_CHAT_ID.",
        'not enough rights' => "le bot n'a pas le droit d'écrire dans ce groupe.",
    ];

    public static function configured(): bool
    {
        return config('bikini.telegram_bot_token') !== '' && config('bikini.telegram_chat_id') !== '';
    }

    public static function expectedTotalLine(): ?string
    {
        try {
            $total = (int) Rsvp::where('attending', true)->sum('adults') + (int) Rsvp::where('attending', true)->sum('children');
        } catch (Throwable) {
            return null;
        }
        $s = $total > 1 ? 's' : '';

        return "Total : {$total} personne{$s} attendue{$s}";
    }

    /** Envoie un message. Renvoie [réussi, explication en français]. */
    public static function send(string $text): array
    {
        $token = config('bikini.telegram_bot_token');
        $chat = config('bikini.telegram_chat_id');
        if ($token === '' || $chat === '') {
            return [false, "Telegram n'est pas configuré : renseigne TELEGRAM_BOT_TOKEN et TELEGRAM_CHAT_ID dans .env, puis relance le site."];
        }
        try {
            $response = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage",
                ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => true]);
        } catch (Throwable) {
            // Pas de détail : le message d'erreur contiendrait le jeton du bot.
            return [false, 'Impossible de joindre Telegram : vérifie la connexion Internet du serveur.'];
        }
        $data = $response->json();
        if ($response->successful() && is_array($data) && ($data['ok'] ?? false)) {
            return [true, 'Message de test envoyé : regarde ta discussion Telegram.'];
        }
        $detail = is_array($data) && ! empty($data['description']) ? (string) $data['description'] : 'erreur HTTP '.$response->status();
        $detail = str_replace($token, '***', $detail);
        $hint = '';
        foreach (self::HINTS as $key => $text) {
            if (str_contains(strtolower($detail), $key)) {
                $hint = $text;
                break;
            }
        }

        return [false, trim("Telegram a refusé le message ({$detail}). {$hint}")];
    }

    /** Message après une réponse (les allergies et le message restent dans le bureau protégé). */
    public static function notify(string $name, bool $attending, int $adults, int $children, bool $edited = false, ?string $addedBy = null): void
    {
        if (! self::configured()) {
            return;
        }
        $lines = [$edited ? '✏️ Réponse modifiée' : ($addedBy ? "➕ Réponse ajoutée par {$addedBy}" : '🍍 Nouvelle réponse'), $name];
        if ($attending) {
            $people = [$adults.' adulte'.($adults > 1 ? 's' : '')];
            if ($children) {
                $people[] = $children.' enfant'.($children > 1 ? 's' : '');
            }
            $lines[] = '🎉 Présent · '.implode(', ', $people);
        } else {
            $lines[] = '😢 Absent';
        }
        if ($total = self::expectedTotalLine()) {
            $lines[] = $total;
        }
        if (config('bikini.site_url')) {
            $lines[] = config('bikini.site_url').'/admin';
        }
        [$sent, $detail] = self::send(implode("\n", $lines));
        if (! $sent) {
            Log::warning("Notification Telegram non transmise ; réponse conservée en base. {$detail}");
        }
    }
}
