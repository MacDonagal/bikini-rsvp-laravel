<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Réponse d'un foyer. adults/children et les cases alimentaires sont des totaux calculés
 * à partir de la table guests ; le détail par personne se trouve dans Guest.
 * Dates en UTC sans fuseau (texte), comme dans la base de la version Python.
 */
class Rsvp extends Model
{
    protected $table = 'rsvps';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'attending' => 'boolean', 'adults' => 'integer', 'children' => 'integer',
        'gluten' => 'boolean', 'lactose' => 'boolean', 'nuts' => 'boolean',
        'vegetarian' => 'boolean', 'vegan' => 'boolean',
    ];

    public function guests(): HasMany
    {
        return $this->hasMany(Guest::class)->orderBy('position');
    }

    public function meta(): HasOne
    {
        return $this->hasOne(ReplyMeta::class);
    }
}
