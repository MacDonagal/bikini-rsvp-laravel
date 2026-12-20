<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Une personne d'un foyer, avec ses propres régimes (commande des platines de pizza). */
class Guest extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = [
        'is_child' => 'boolean', 'gluten' => 'boolean', 'lactose' => 'boolean', 'vegetarian' => 'boolean',
        'vegan' => 'boolean', 'no_pork' => 'boolean', 'nuts' => 'boolean', 'position' => 'integer',
    ];
}
