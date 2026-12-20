<?php

namespace App\Support;

use App\Models\Guest;
use App\Models\Receipt;
use App\Models\ReplyMeta;
use App\Models\Rsvp;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Enregistrement des réponses (création et modification) + notification Telegram après la réponse HTTP. */
class ReplyStore
{
    public static function now(): string
    {
        return now('UTC')->format('Y-m-d H:i:s.u');
    }

    public static function guestRows(int $rsvpId, array $guests): array
    {
        $rows = [];
        foreach ($guests as $i => $guest) {
            $row = ['rsvp_id' => $rsvpId, 'position' => $i, 'name' => $guest['name'], 'is_child' => $guest['child'],
                'note' => $guest['note'] !== '' ? $guest['note'] : null];
            foreach (RsvpForm::dietKeys() as $key) {
                $row[$key] = in_array($key, $guest['diets'], true);
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return array{0: string, 1: ?string} ['saved'|'duplicate'|'error', lien de modification] */
    public static function create(string $receipt, array $state, ?string $addedBy = null): array
    {
        [$values, $guests] = RsvpForm::householdValues($state);
        $token = Replies::newToken();
        try {
            // Reçu unique et réponse enregistrés ensemble, y compris pour deux envois simultanés.
            DB::transaction(function () use ($receipt, $values, $guests, $token) {
                Receipt::create(['token' => $receipt]);
                $rsvp = Rsvp::create($values + ['created_at' => self::now()]);
                foreach (self::guestRows($rsvp->id, $guests) as $row) {
                    Guest::create($row);
                }
                ReplyMeta::create(['rsvp_id' => $rsvp->id, 'edit_token' => $token]);
            });
        } catch (QueryException $e) {
            if (Receipt::find($receipt)) {
                return ['duplicate', null];
            }
            Log::error("Impossible d'enregistrer une réponse.");

            return ['error', null];
        } catch (Throwable) {
            Log::error("Impossible d'enregistrer une réponse.");

            return ['error', null];
        }
        self::notifyLater($values, false, $addedBy);

        return ['saved', $token];
    }

    /** @return string 'saved'|'missing'|'error' */
    public static function update(string $token, array $state): string
    {
        [$values, $guests] = RsvpForm::householdValues($state);
        try {
            $result = DB::transaction(function () use ($token, $values, $guests) {
                $meta = ReplyMeta::where('edit_token', $token)->first();
                $rsvp = $meta ? Rsvp::find($meta->rsvp_id) : null;
                if (! $rsvp) {
                    return 'missing';
                }
                $rsvp->update($values);
                Guest::where('rsvp_id', $rsvp->id)->delete();
                foreach (self::guestRows($rsvp->id, $guests) as $row) {
                    Guest::create($row);
                }
                $meta->update(['updated_at' => self::now()]);

                return 'saved';
            });
        } catch (Throwable) {
            Log::error('Impossible de modifier une réponse.');

            return 'error';
        }
        if ($result === 'saved') {
            self::notifyLater($values, true);
        }

        return $result;
    }

    private static function notifyLater(array $values, bool $edited, ?string $addedBy = null): void
    {
        $name = "{$values['first_name']} {$values['last_name']}";
        dispatch(fn () => Telegram::notify($name, $values['attending'], $values['adults'], $values['children'], $edited, $addedBy))
            ->afterResponse();
    }
}
