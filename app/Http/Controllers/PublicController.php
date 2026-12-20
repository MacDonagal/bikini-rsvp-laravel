<?php

namespace App\Http\Controllers;

use App\Support\Event;
use App\Support\GuideTexts;
use App\Support\Site;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PublicController extends Controller
{
    public function home(Request $request)
    {
        return view('index', [
            'edit_token' => $this->cookieToken($request),
            'closed' => $this->registrationsClosed(),
            'guide' => GuideTexts::sections(GuideTexts::load()),
            'google_calendar_url' => Event::googleCalendarUrl(Site::baseUrl()),
        ]);
    }

    /**
     * Robots d'aperçu de liens (Facebook, Messenger, WhatsApp, Telegram…) autorisés, sinon pas de
     * carte avec image quand le lien est partagé. Les autres robots restent bloqués.
     */
    public function robots(): Response
    {
        $previews = ['facebookexternalhit', 'Facebot', 'WhatsApp', 'TelegramBot', 'Twitterbot',
            'Slackbot-LinkExpanding', 'Discordbot', 'LinkedInBot'];
        $allowed = implode('', array_map(fn ($name) => "User-agent: {$name}\n", $previews));

        return response("{$allowed}Allow: /\n\nUser-agent: *\nDisallow: /\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    private static function icsText(string $value): string
    {
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** Lignes de 75 octets maximum (RFC 5545), sans couper un caractère UTF-8. */
    private static function icsFold(string $line): string
    {
        $out = [];
        $current = '';
        foreach (mb_str_split($line) as $char) {
            if (strlen($current.$char) > 74) {
                $out[] = $current;
                $current = ' '.$char;
            } else {
                $current .= $char;
            }
        }
        $out[] = $current;

        return implode("\r\n", $out);
    }

    public function ics(): Response
    {
        $format = 'Ymd\THis\Z';
        $site = Site::baseUrl();
        $title = config('bikini.title');
        $parts = ['Tenue : '.config('bikini.dress_code')];
        $access = trim(GuideTexts::load()['access'] ?? '');
        if ($access !== '') {
            $parts[] = "Comment venir :\n".$access;
        }
        $parts[] = "Réponse et infos : {$site}/";
        $start = Event::start()->utc();
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Bikini RSVP//FR', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:bikini-rsvp-'.$start->format($format).'@bikini-rsvp',
            'DTSTAMP:'.CarbonImmutable::now('UTC')->format($format),
            'DTSTART:'.$start->format($format),
            'DTEND:'.Event::end()->utc()->format($format),
            'SUMMARY:'.self::icsText($title),
            'DESCRIPTION:'.self::icsText(implode("\n\n", $parts)),
            "URL:{$site}/",
        ];
        if (Event::locationIsSet()) {
            $lines[] = 'LOCATION:'.self::icsText(config('bikini.location'));
        }
        array_push($lines, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.self::icsText($title), 'TRIGGER:-P1D', 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR');
        $body = implode("\r\n", array_map([self::class, 'icsFold'], $lines))."\r\n";

        return response($body, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="bikini-party.ics"',
        ]);
    }
}
