<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Reçu d'envoi unique : un double clic sur « Envoyer » n'enregistre qu'une réponse. */
class Receipt extends Model
{
    protected $table = 'submission_receipts';

    protected $primaryKey = 'token';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
