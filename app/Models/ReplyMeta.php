<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lien de modification personnel et date de dernière modification d'une réponse. */
class ReplyMeta extends Model
{
    protected $table = 'reply_meta';

    protected $primaryKey = 'rsvp_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
