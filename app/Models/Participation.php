<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Participation extends Model
{
    protected $table = 'participation';

    protected $primaryKey = 'idparticipation';

    public $timestamps = false;

    protected $casts = ['date_accomplie' => 'datetime', 'date_validation' => 'datetime', 'debuteffectif' => 'datetime'];
}
