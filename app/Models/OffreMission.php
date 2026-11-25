<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    // HISTOIRE 8 : le créneau de l'offre (date et heures)
    public function creneau(): BelongsTo
    {
        return $this->belongsTo(Creneau::class, 'idcreneau', 'idcreneau');
    }

    // HISTOIRE 8 : les engagements pris sur cette offre (sert à compter les inscrits)
    public function engagements(): HasMany
    {
        return $this->hasMany(Engagement::class, 'idoffremission', 'idoffremission');
    }

    // HISTOIRE 8 : places restantes = capacité - inscriptions confirmées
    public function placesRestantes(): ?int
    {
        if ($this->capacite === null) {
            return null;
        }

        return max(0, $this->capacite - ($this->inscrits ?? 0));
    }
}