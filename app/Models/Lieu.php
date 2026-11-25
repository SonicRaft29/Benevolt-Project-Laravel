<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lieu extends Model
{
    protected $table = 'lieu';
    protected $primaryKey = 'idlieu';
    public $timestamps = false;

    protected $fillable = [
        'ville',
        'codepostal',
        'rue',
        'departement',
        'latitude',
        'longitude',
    ];

    protected $casts = [
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
    ];
}