<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ValidationCompte extends Model
{
    protected $table = 'validation_compte';

    protected $primaryKey = 'idcompte';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['demandele' => 'datetime', 'traiteele' => 'datetime'];
}
