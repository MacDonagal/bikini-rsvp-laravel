<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Textes modifiables depuis l'administration (comment venir, tenue, déroulé…). */
class PageText extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
