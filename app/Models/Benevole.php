<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Benevole extends Model
{
    protected $table = 'benevole';

    protected $primaryKey = 'idbenevole';

    public $timestamps = false;

    protected $fillable = [
        'idcompte', 'idlieu', 'telephone', 'photo',
        'photo_contenu', 'photo_mime',
        'presentation', 'motivation', 'diponible',
    ];

    protected $casts = ['diponible' => 'boolean', 'datenaissance' => 'date'];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return \App\Support\ImagePublique::url($this->photo);
    }

    public function domaines(): BelongsToMany
    {
        return $this->belongsToMany(Domaine::class, 'preferer_domaine', 'idbenevole', 'codedomaine');
    }

    public function activites(): BelongsToMany
    {
        return $this->belongsToMany(TypeActivite::class, 'preferer_activite', 'idbenevole', 'codeactivite');
    }

    public function disponibilites(): HasMany
    {
        return $this->hasMany(Disponibilite::class, 'idbenevole', 'idbenevole');
    }

    public function missionsFavorises(): BelongsToMany
    {
        return $this->belongsToMany(Mission::class, 'favoriser_mission', 'idbenevole', 'idmission');
    }

    public function scopeVisiblesAuxAssociations(Builder $query): Builder
    {
        return $query->where('diponible', true)->whereHas('compte', fn ($q) => $q->where('statut', 'ACTIF'));
    }
}
