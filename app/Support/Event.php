<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Date, lieu et libellés de la fête (équivalent des constantes de app/main.py). */
class Event
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août',
        'septembre', 'octobre', 'novembre', 'décembre'];

    private const WEEKDAYS = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public static function timezone(): string
    {
        return config('bikini.timezone');
    }

    /** Date ISO sans fuseau = heure locale de la fête. */
    public static function parseLocal(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, self::timezone())->setTimezone(self::timezone());
    }

    public static function start(): CarbonImmutable
    {
        return self::parseLocal(config('bikini.date'));
    }

    public static function end(): CarbonImmutable
    {
        return self::start()->addMinutes((int) round(config('bikini.duration_hours') * 60));
    }

    public static function deadline(): ?CarbonImmutable
    {
        $value = trim((string) config('bikini.deadline'));

        return $value === '' ? null : self::parseLocal($value);
    }

    public static function deadlinePassed(): bool
    {
        $deadline = self::deadline();

        return $deadline !== null && CarbonImmutable::now('UTC')->greaterThanOrEqualTo($deadline);
    }

    public static function dateLabel(DateTimeInterface $moment, bool $weekday = false): string
    {
        $moment = CarbonImmutable::instance($moment)->setTimezone(self::timezone());
        $day = $weekday ? self::WEEKDAYS[$moment->dayOfWeekIso - 1].' ' : '';

        return $day.$moment->day.' '.self::MONTHS[$moment->month - 1].' '.$moment->year.' à '.$moment->format('H:i');
    }

    public static function locationIsSet(): bool
    {
        $location = trim(config('bikini.location'));

        return $location !== '' && $location !== 'Adresse à définir';
    }

    public static function mapsUrl(): string
    {
        if (config('bikini.maps_url')) {
            return config('bikini.maps_url');
        }

        return self::locationIsSet()
            ? 'https://www.google.com/maps/search/?'.http_build_query(['api' => 1, 'query' => config('bikini.location')])
            : '';
    }

    /** Dates stockées en UTC (sans fuseau), affichées dans le fuseau de la fête. */
    public static function localTime(?string $value, string $format = 'd/m/Y H:i'): string
    {
        if (! $value) {
            return '';
        }

        return CarbonImmutable::parse($value, 'UTC')->setTimezone(self::timezone())->format($format);
    }

    public static function googleCalendarUrl(string $site): string
    {
        $format = 'Ymd\THis\Z';
        $params = [
            'action' => 'TEMPLATE',
            'text' => config('bikini.title'),
            'dates' => self::start()->utc()->format($format).'/'.self::end()->utc()->format($format),
            'details' => 'Tenue : '.config('bikini.dress_code')."\nRéponse : {$site}/rsvp",
        ];
        if (self::locationIsSet()) {
            $params['location'] = config('bikini.location');
        }

        return 'https://calendar.google.com/calendar/render?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }
}
