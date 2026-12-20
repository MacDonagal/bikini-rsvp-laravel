<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Co-organisateur ajouté depuis /admin. L'administrateur principal reste celui du .env. */
class Admin extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['password_hash'];
}
