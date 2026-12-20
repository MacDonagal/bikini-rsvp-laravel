<?php

namespace App\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** Fichiers de public/static et leur date (?v=…) : un fichier remplacé change d'URL. */
class Assets
{
    private static ?array $versions = null;

    public static function versions(): array
    {
        if (self::$versions !== null && ! app()->runningUnitTests()) {
            return self::$versions;
        }
        $root = public_path('static');
        $versions = [];
        if (is_dir($root)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->isFile()) {
                    $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                    $versions[$path] = (string) $file->getMTime();
                }
            }
        }
        ksort($versions);

        return self::$versions = $versions;
    }

    /** Pas de cache entre deux requêtes en production : un son déposé apparaît sans redémarrer. */
    public static function forget(): void
    {
        self::$versions = null;
    }

    public static function has(string $path): bool
    {
        return isset(self::versions()[$path]);
    }

    public static function url(string $path): string
    {
        return '/static/'.$path.'?v='.(self::versions()[$path] ?? config('app.version'));
    }

    /** Effets sonores présents (« nom.mp3@version », séparés par des virgules) pour app.js. */
    public static function sfxList(): string
    {
        $list = '';
        foreach (self::versions() as $path => $version) {
            if (str_starts_with($path, 'audio/sfx/') && str_ends_with($path, '.mp3')) {
                $list .= basename($path).'@'.$version.',';
            }
        }

        return $list;
    }

    /** Image d'aperçu des liens partagés : image déposée sur le serveur, sinon l'image par défaut. */
    public static function ogImage(string $site): string
    {
        foreach (['branding/og.png', 'branding/og.jpg', 'og-default.png'] as $path) {
            if (self::has($path)) {
                return $site.self::url($path);
            }
        }

        return '';
    }
}
