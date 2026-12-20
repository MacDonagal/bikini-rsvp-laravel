<?php

namespace App\Support;

use App\Models\ReplyMeta;
use App\Models\Rsvp;

/** Réponses du bureau, personnes présentes et commande des platines. */
class Replies
{
    /** Réponses (plus récentes d'abord) avec personnes et lien ; crée les liens manquants (anciennes réponses). */
    public static function load(): array
    {
        $rows = Rsvp::with(['guests', 'meta'])->orderByDesc('created_at')->orderByDesc('id')->get();
        $replies = [];
        foreach ($rows as $rsvp) {
            $meta = $rsvp->meta ?? ReplyMeta::create(['rsvp_id' => $rsvp->id, 'edit_token' => self::newToken()]);
            $replies[] = ['rsvp' => $rsvp, 'guests' => $rsvp->guests, 'meta' => $meta];
        }

        return $replies;
    }

    public static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
    }

    /** Personnes présentes d'une réponse. Anciennes réponses : totaux du foyer, sans prénom. */
    public static function people(array $reply): array
    {
        $rsvp = $reply['rsvp'];
        if (! $rsvp->attending) {
            return [];
        }
        if ($reply['guests']->isNotEmpty()) {
            return $reply['guests']->map(fn ($g) => [
                'name' => $g->name, 'child' => (bool) $g->is_child, 'note' => $g->note,
                'diets' => array_values(array_filter(RsvpForm::dietKeys(), fn ($key) => (bool) $g->{$key})),
            ])->all();
        }
        $diets = array_values(array_filter(RsvpForm::HOUSEHOLD_DIETS, fn ($key) => (bool) $rsvp->{$key}));
        $label = "{$rsvp->first_name} {$rsvp->last_name} (foyer)";

        return array_merge(
            array_fill(0, max(0, $rsvp->adults), ['name' => $label, 'child' => false, 'diets' => $diets, 'note' => $rsvp->other_allergies]),
            array_fill(0, max(0, $rsvp->children), ['name' => $label, 'child' => true, 'diets' => $diets, 'note' => null]),
        );
    }

    /** Un chiffre après la virgule, arrondi classique (0,25 -> 0,3), virgule française. */
    public static function decimalFr(float $value): string
    {
        return str_replace('.', ',', number_format(round($value + 1e-12, 1, PHP_ROUND_HALF_UP), 1, '.', ''));
    }

    /**
     * Regroupe les personnes présentes par combinaison de régimes pour la commande des platines.
     * Le nombre de platines est arrondi une seule fois, sur le total : arrondir par régime
     * compterait une platine entière pour une seule personne sans gluten.
     *
     * @return array{0: array, 1: array, 2: int} [groupes, précisions, platines]
     */
    public static function platterSummary(array $replies): array
    {
        $perPlatter = (float) config('bikini.platter_people');
        $labels = RsvpForm::dietLabels();
        $groups = [];
        foreach ($replies as $reply) {
            foreach (self::people($reply) as $person) {
                $diets = $person['diets'];
                if (in_array('vegan', $diets, true)) {
                    $diets = array_diff($diets, ['vegetarian']);
                }
                $key = implode('+', array_values(array_filter(RsvpForm::dietKeys(), fn ($k) => in_array($k, $diets, true))));
                $groups[$key] ??= ['key' => $key, 'adults' => 0, 'children' => 0, 'names' => []];
                $groups[$key][$person['child'] ? 'children' : 'adults']++;
                $groups[$key]['names'][] = $person['name'].($person['child'] ? ' (enfant)' : '');
            }
        }
        $result = [];
        foreach ($groups as $key => $group) {
            $weight = $group['adults'] + $group['children'] * 0.5;
            $result[] = $group + [
                'label' => $key === '' ? 'Sans restriction' : implode(' + ', array_map(fn ($k) => $labels[$k], explode('+', $key))),
                'plain' => $key === '',
                'people' => $group['adults'] + $group['children'],
                'share' => $weight / $perPlatter,
                'share_label' => self::decimalFr($weight / $perPlatter),
            ];
        }
        // Sans restriction d'abord, puis les groupes les plus nombreux (ordre stable sinon).
        $order = array_keys($result);
        usort($order, fn ($a, $b) => [! $result[$a]['plain'], -$result[$a]['people'], $a] <=> [! $result[$b]['plain'], -$result[$b]['people'], $b]);
        $result = array_map(fn ($i) => $result[$i], $order);

        $notes = [];
        foreach ($replies as $reply) {
            if ($reply['guests']->isEmpty()) {
                continue;
            }
            foreach (self::people($reply) as $person) {
                if ($person['note']) {
                    $notes[] = [$person['name'], $person['note']];
                }
            }
        }
        $total = array_sum(array_map(fn ($g) => $g['adults'] + $g['children'] * 0.5, $result));
        $platters = $total ? (int) ceil($total / $perPlatter - 1e-9) : 0;

        return [$result, $notes, $platters];
    }

    /** Formate un nombre sans zéros inutiles (6.0 -> « 6 », 6.5 -> « 6.5 »), comme '%g'. */
    public static function plainNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');
    }
}
