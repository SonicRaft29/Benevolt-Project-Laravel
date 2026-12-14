<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    protected $casts = ['capacite' => 'integer'];

    public function scopeLieuxProposes(Builder $query, Mission $mission): Builder
    {
        $query->where('offre_mission.idmission', $mission->idmission);
        if ($mission->modalitepresence === 'PRESENTIEL') {
            $query->whereHas('lieu', fn ($q) => $q->publics());
        }

        return $query;
    }

    public function scopeDuCalendrier(Builder $query, Mission $mission): Builder
    {
        $query->lieuxProposes($mission);
        if ($mission->nature === 'PONCTUELLE') {
            $query->whereHas('creneau', fn ($q) => $q->where('idmission', $mission->idmission)
                ->whereColumn('fin_creneau', '>', 'debut_creneau'));
        } else {
            $query->whereNull('idcreneau');
        }

        return $query;
    }

    public function scopeAvecInscritsConfirmes(Builder $query): Builder
    {
        return $query->withCount(['engagements as inscrits' => fn ($q) => $q->whereHas('inscription', fn ($i) => $i->where('statut', 'CONFIRMEE'))]);
    }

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

        $inscrits = $this->getAttribute('inscrits');
        if ($inscrits === null) {
            $inscrits = $this->engagements()->whereHas('inscription', fn ($q) => $q->where('statut', 'CONFIRMEE'))->count();
        }

        return max(0, $this->capacite - $inscrits);
    }
}
