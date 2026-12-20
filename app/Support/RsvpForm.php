<?php

namespace App\Support;

use App\Models\Guest;
use App\Models\Rsvp;
use Illuminate\Support\Collection;

/** Lecture et validation du formulaire de réponse (création, modification, ajout par un organisateur). */
class RsvpForm
{
    public const MAX_GUESTS = 20;

    public const NAME_LIMIT = 60;

    public const NOTE_LIMIT = 300;

    public const MESSAGE_LIMIT = 2000;

    /** [clé, libellé, emoji]. Les clés correspondent aux colonnes de la table guests. */
    public const DIETS = [
        ['gluten', 'Sans gluten', '🌾'],
        ['lactose', 'Sans lactose', '🥛'],
        ['vegetarian', 'Végétarien', '🥦'],
        ['vegan', 'Vegan', '🌱'],
        ['no_pork', 'Sans porc', '🐷'],
        ['nuts', 'Sans fruits à coque', '🥜'],
    ];

    /** Colonnes « foyer » de la table rsvps, conservées pour l'export et les anciennes réponses. */
    public const HOUSEHOLD_DIETS = ['gluten', 'lactose', 'nuts', 'vegetarian', 'vegan'];

    /**
     * Blague des organisateurs : ces prénoms sont refoulés par la police de Bikini Bottom
     * (même règle côté navigateur dans app.js). Clé : prénom sans accents ni majuscules.
     */
    public const BANNED_NAMES = ['fabrice' => 'Fabrice', 'oceane' => 'Océane'];

    /** Espaces insécables : le prénom et la ponctuation ne sont jamais coupés en fin de ligne. */
    public const POLICE_TEMPLATE = "Halte-là\u{00a0}! Le nom «\u{00a0}{name}\u{00a0}» figure sur la liste noire de Bikini Bottom. "
        ."Invitation refusée. Circulez, il n'y a rien à voir\u{00a0}!";

    public static function dietKeys(): array
    {
        return array_column(self::DIETS, 0);
    }

    public static function dietLabels(): array
    {
        return array_combine(array_column(self::DIETS, 0), array_column(self::DIETS, 1));
    }

    public static function policeMessage(string $name = 'Fabrice'): string
    {
        return str_replace('{name}', $name, self::POLICE_TEMPLATE);
    }

    /** Mots d'un prénom, sans accents ni majuscules : « Fabrice-Émile » -> ["fabrice", "emile"]. */
    public static function nameWords(string $value): array
    {
        $plain = \Normalizer::normalize($value, \Normalizer::FORM_D);
        $plain = strtolower(preg_replace('/[^\x00-\x7F]/', '', $plain ?: ''));
        preg_match_all('/[a-z]+/', $plain, $matches);

        return $matches[0];
    }

    /** Prénom refoulé (tel qu'affiché) du répondant ou d'une personne ajoutée, sinon null. */
    public static function bannedByPolice(array $state): ?string
    {
        $names = [$state['first_name'], ...array_column($state['guests'], 'name')];
        foreach ($names as $name) {
            foreach (self::nameWords($name) as $word) {
                if (isset(self::BANNED_NAMES[$word])) {
                    return self::BANNED_NAMES[$word];
                }
            }
        }

        return null;
    }

    public static function emptyGuest(string $name = ''): array
    {
        return ['name' => $name, 'child' => false, 'diets' => [], 'note' => ''];
    }

    public static function newState(): array
    {
        return ['first_name' => '', 'last_name' => '', 'attending' => '', 'message' => '',
            'guests' => [self::emptyGuest()]];
    }

    /** État du formulaire à partir d'une réponse enregistrée. */
    public static function stateFromReply(Rsvp $rsvp, Collection $guests): array
    {
        $rows = $guests->map(fn (Guest $g) => [
            'name' => $g->name, 'child' => (bool) $g->is_child, 'note' => $g->note ?? '',
            'diets' => array_values(array_filter(self::dietKeys(), fn ($key) => (bool) $g->{$key})),
        ])->all();
        if (! $rows && $rsvp->attending) {
            // Réponse antérieure à la 4.0 : seuls les totaux du foyer existent.
            for ($i = 0; $i < $rsvp->adults; $i++) {
                $rows[] = self::emptyGuest($i === 0 ? $rsvp->first_name : '');
            }
            for ($i = 0; $i < $rsvp->children; $i++) {
                $rows[] = ['child' => true] + self::emptyGuest();
            }
        }

        return [
            'first_name' => $rsvp->first_name, 'last_name' => $rsvp->last_name,
            'attending' => $rsvp->attending ? 'yes' : 'no', 'message' => $rsvp->message ?? '',
            'guests' => $rows ?: [self::emptyGuest($rsvp->first_name)],
        ];
    }

    /** Transforme les champs envoyés en état de formulaire, sans valider. */
    public static function readState(array $form): array
    {
        $text = fn ($key) => is_string($form[$key] ?? null) ? trim($form[$key]) : '';
        $guests = [];
        for ($i = 0; $i < self::MAX_GUESTS + 5; $i++) {
            $prefix = "guest-{$i}-";
            $present = false;
            foreach (array_keys($form) as $key) {
                if (str_starts_with((string) $key, $prefix)) {
                    $present = true;
                    break;
                }
            }
            if (! $present) {
                continue;
            }
            $guests[] = [
                'name' => $text($prefix.'name'),
                'child' => ($form[$prefix.'kind'] ?? '') === 'child',
                'diets' => array_values(array_filter(self::dietKeys(), fn ($key) => ($form[$prefix.$key] ?? '') === 'on')),
                'note' => $text($prefix.'note'),
            ];
        }

        return [
            'first_name' => $text('first_name'),
            'last_name' => $text('last_name'),
            'attending' => is_string($form['attending'] ?? null) ? $form['attending'] : '',
            'message' => $text('message'),
            'guests' => $guests ?: [self::emptyGuest()],
        ];
    }

    /** Boutons « ajouter / retirer » utilisables sans JavaScript. Renvoie true si traité. */
    public static function applyAction(array &$state, string $action): bool
    {
        if ($action === 'add') {
            if (count($state['guests']) < self::MAX_GUESTS) {
                $state['guests'][] = self::emptyGuest();
            }

            return true;
        }
        if (str_starts_with($action, 'remove-')) {
            $index = substr($action, 7);
            if (ctype_digit($index) && (int) $index < count($state['guests']) && count($state['guests']) > 1) {
                array_splice($state['guests'], (int) $index, 1);
            }

            return true;
        }

        return false;
    }

    public static function isBlank(array $guest): bool
    {
        return $guest['name'] === '' && ! $guest['diets'] && $guest['note'] === '';
    }

    /**
     * Valide l'état et renvoie les erreurs (tableau vide si tout va bien).
     * Modifie l'état : lignes vides retirées, prénom du répondant utilisé par défaut.
     */
    public static function validate(array &$state): array
    {
        if ($banned = self::bannedByPolice($state)) {
            return ['police' => self::policeMessage($banned)];
        }
        $errors = [];
        foreach (['first_name' => 'prénom', 'last_name' => 'nom'] as $field => $label) {
            $length = mb_strlen($state[$field]);
            if ($length < 1 || $length > 100) {
                $errors[$field] = "Indique ton {$label} (100 caractères maximum).";
            }
        }
        if (! in_array($state['attending'], ['yes', 'no'], true)) {
            $errors['attending'] = 'Indique si tu seras là.';
        }
        if (mb_strlen($state['message']) > self::MESSAGE_LIMIT) {
            $errors['message'] = 'Limite : '.self::MESSAGE_LIMIT.' caractères.';
        }
        if ($state['attending'] !== 'yes') {
            return $errors;
        }

        $guests = $state['guests'];
        if ($guests && $guests[0]['name'] === '') {
            $guests[0]['name'] = mb_substr($state['first_name'], 0, self::NAME_LIMIT);
        }
        // Les lignes laissées entièrement vides (hors la première) sont ignorées.
        $guests = array_values(array_filter($guests, fn ($g, $i) => $i === 0 || ! self::isBlank($g), ARRAY_FILTER_USE_BOTH));
        $state['guests'] = $guests;
        if (! $guests || (count($guests) === 1 && self::isBlank($guests[0]))) {
            $errors['guests'] = 'Indique au moins une personne.';
        } elseif (count($guests) > self::MAX_GUESTS) {
            $errors['guests'] = self::MAX_GUESTS.' personnes maximum par réponse.';
        }
        foreach ($guests as $i => $guest) {
            $number = $i + 1;
            $length = mb_strlen($guest['name']);
            if ($length < 1 || $length > self::NAME_LIMIT) {
                $errors["guest-{$i}-name"] = "Personne {$number} : indique son prénom (".self::NAME_LIMIT.' caractères maximum).';
            }
            if (mb_strlen($guest['note']) > self::NOTE_LIMIT) {
                $errors["guest-{$i}-note"] = "Personne {$number} : précision limitée à ".self::NOTE_LIMIT.' caractères.';
            }
        }

        return $errors;
    }

    /** Valeurs de la table rsvps (totaux du foyer) et personnes, à partir d'un état validé. */
    public static function householdValues(array $state): array
    {
        $attending = $state['attending'] === 'yes';
        $guests = $attending ? $state['guests'] : [];
        $children = count(array_filter($guests, fn ($g) => $g['child']));
        $values = [
            'first_name' => $state['first_name'], 'last_name' => $state['last_name'],
            'attending' => $attending, 'adults' => count($guests) - $children, 'children' => $children,
            'message' => $state['message'] !== '' ? $state['message'] : null,
        ];
        foreach (self::HOUSEHOLD_DIETS as $key) {
            $values[$key] = (bool) array_filter($guests, fn ($g) => in_array($key, $g['diets'], true));
        }
        $notes = [];
        foreach ($guests as $guest) {
            if ($guest['note'] !== '') {
                $notes[] = "{$guest['name']} : {$guest['note']}";
            }
        }
        $pork = array_column(array_filter($guests, fn ($g) => in_array('no_pork', $g['diets'], true)), 'name');
        if ($pork) {
            $notes[] = 'Sans porc : '.implode(', ', $pork);
        }
        $values['other_allergies'] = $notes ? implode(' ; ', $notes) : null;

        return [$values, $guests];
    }
}
