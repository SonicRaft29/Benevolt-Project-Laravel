<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OffreMission extends Model
{
    protected $table = 'offre_mission';
    protected $primaryKey = 'idoffremission';
    public $timestamps = false;

    protected $fillable = [
        'idmission',
        'idcreneau',
        'idlieu',
        'capacite',
    ];

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'idmission', 'idmission');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }
}