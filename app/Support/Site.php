<?php

namespace App\Support;

/** Petites aides partagées par les contrôleurs et les vues. */
class Site
{
    public static function baseUrl(): string
    {
        return config('bikini.site_url') ?: rtrim(request()->getSchemeAndHttpHost(), '/');
    }

    /** Variables communes à toutes les pages (équivalent de render() en Python). */
    public static function viewDefaults(): array
    {
        $site = self::baseUrl();
        $deadline = Event::deadline();

        return [
            'event_title' => config('bikini.title'),
            'event_date' => Event::start()->toIso8601String(),
            'event_date_label' => Event::dateLabel(Event::start()),
            'event_location' => config('bikini.location'),
            'event_timezone' => Event::timezone(),
            'event_dress_code' => config('bikini.dress_code'),
            'location_is_set' => Event::locationIsSet(),
            'maps_url' => Event::mapsUrl(),
            'deadline_label' => $deadline ? Event::dateLabel($deadline, true) : '',
            'site_url' => $site,
            'og_image' => Assets::ogImage($site),
            'version' => config('app.version'),
            'sfx' => Assets::sfxList(),
            // Dans les vues : $asset('css/bikini.css') et $hasAsset('characters/bob.png').
            'asset' => fn (string $path) => Assets::url($path),
            'hasAsset' => fn (string $path) => Assets::has($path),
        ];
    }
}
