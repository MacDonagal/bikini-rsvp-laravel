<?php

namespace App\Support;

use App\Models\PageText;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Infos pratiques modifiables depuis /admin : comment venir, tenue, déroulé de la soirée.
 * Texte simple : une ligne vide sépare les paragraphes, une ligne qui commence par « - »
 * devient une puce, et les liens http(s) deviennent cliquables.
 */
class GuideTexts
{
    public const TEXT_LIMIT = 3000;

    public const DEFAULT_DRESS = "Thème Bikini Bottom ! 🌺\n"
        ."- Chemise hawaïenne, bermuda, tongs et couleurs vives\n"
        ."- Ou déguise-toi en ton habitant préféré du fond de l'océan : éponge, étoile de mer, calamar, crabe, plancton…\n"
        ."- Un simple accessoire suffit : collier de fleurs, bob, lunettes de soleil\n\n"
        ."Pas d'obligation : viens surtout comme tu te sens bien !";

    /** [clé, titre, icône, aide pour l'administrateur, valeur par défaut] */
    public static function fields(): array
    {
        return [
            ['access', 'Comment venir', '🧭',
                'Adresse précise, parking, transports en commun, sonnette ou code de la porte, lien Google Maps…', ''],
            ['dress', 'Tenue vestimentaire', '👕', 'Idées de déguisement, ce qui est conseillé ou non.', self::DEFAULT_DRESS],
            ['program', 'Déroulé de la soirée', '🗓️',
                "Heure d'arrivée, apéro, platines de pizza, gâteau, fin de soirée, ce qu'il faut apporter…", ''],
        ];
    }

    public static function keys(): array
    {
        return array_column(self::fields(), 0);
    }

    private static function inline(string $text): string
    {
        $escaped = e($text);

        return preg_replace('~(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~u', '<a href="$1" target="_blank" rel="noopener">$1</a>', $escaped);
    }

    /** Transforme le texte simple en HTML sûr (paragraphes, puces, liens). */
    public static function richText(?string $value): HtmlString
    {
        $html = '';
        foreach (preg_split('/\n\s*\n/', trim((string) $value)) as $block) {
            $paragraph = [];
            $items = [];
            $flushParagraph = function () use (&$paragraph, &$html) {
                if ($paragraph) {
                    $html .= '<p>'.implode('<br>', $paragraph).'</p>';
                    $paragraph = [];
                }
            };
            $flushItems = function () use (&$items, &$html) {
                if ($items) {
                    $html .= '<ul>'.implode('', array_map(fn ($item) => "<li>{$item}</li>", $items)).'</ul>';
                    $items = [];
                }
            };
            foreach (preg_split('/\r?\n/', $block) as $line) {
                if (trim($line) === '') {
                    continue;
                }
                if (preg_match('/^\s*[-•*]\s+/u', $line)) {
                    $flushParagraph();
                    $items[] = self::inline(trim(preg_replace('/^\s*[-•*]\s+/u', '', $line)));
                } else {
                    $flushItems();
                    $paragraph[] = self::inline(trim($line));
                }
            }
            $flushParagraph();
            $flushItems();
        }

        return new HtmlString($html);
    }

    /** Textes enregistrés, ou valeurs par défaut s'ils n'ont jamais été modifiés. */
    public static function load(): array
    {
        $texts = [];
        foreach (self::fields() as [$key, , , , $default]) {
            $texts[$key] = $default;
        }
        try {
            foreach (PageText::whereIn('key', self::keys())->get() as $row) {
                $texts[$row->key] = $row->value ?? '';
            }
        } catch (Throwable) {
            // Base indisponible : valeurs par défaut.
        }

        return $texts;
    }

    public static function save(array $values): void
    {
        foreach (self::keys() as $key) {
            $value = is_string($values[$key] ?? null) ? $values[$key] : '';
            $value = mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, self::TEXT_LIMIT);
            PageText::updateOrCreate(['key' => $key], ['value' => $value, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        }
    }

    /** Sections à afficher sur l'accueil (les textes vides sont masqués). */
    public static function sections(array $texts): array
    {
        $sections = [];
        foreach (self::fields() as [$key, $title, $icon]) {
            if (trim($texts[$key] ?? '') !== '') {
                $sections[] = ['key' => $key, 'title' => $title, 'icon' => $icon, 'html' => self::richText($texts[$key])];
            }
        }

        return $sections;
    }
}
