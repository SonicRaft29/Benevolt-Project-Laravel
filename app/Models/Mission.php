<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Mission extends Model
{
    public const STATUTS_ACTIFS = ['PUBLIEE', 'EN_ATTENTE_MODERATION', 'EN_ATTENTE_JURIDIQUE', 'MODIFICATIONS_DEMANDEES'];

    public const STATUTS = [
        'BROUILLON' => 'Brouillon', 'EN_ATTENTE_MODERATION' => 'En attente de modération',
        'EN_ATTENTE_JURIDIQUE' => 'En attente d’avis juridique', 'MODIFICATIONS_DEMANDEES' => 'Modifications demandées',
        'PUBLIEE' => 'Publiée', 'REFUSEE' => 'Refusée', 'ARCHIVEE' => 'Archivée',
    ];

    protected $table = 'mission';

    protected $primaryKey = 'idmission';

    public $timestamps = false;

    protected $fillable = [
        'idassociation',
        'idadhesionmembre',
        'titre',
        'description',
        'videopresentation',
        'nature',
        'modalitepresence',
        'sensible',
        'competencessouhaitees',
        'informationspratiques',
        'formationproposee',
        'debutsouhaite',
        'duree',
        'frequence',
        'justificatifsexiges',
        'inscriptiondirecte',
        'statut',
        'creele',
        'soumisele',
        'publieele',
        'derniereconfirmation',
    ];

    protected $casts = [
        'sensible' => 'boolean',
        'inscriptiondirecte' => 'boolean',
        'debutsouhaite' => 'datetime',
        'creele' => 'datetime',
        'soumisele' => 'datetime',
        'publieele' => 'datetime',
        'derniereconfirmation' => 'datetime',
    ];

    public function scopeRechercher(Builder $query, ?string $recherche): Builder
    {
        $recherche = Str::lower(Str::squish($recherche ?? ''));
        $mots = $recherche === '' ? [] : array_unique(explode(' ', $recherche));

        foreach ($mots as $mot) {
            // LIKE traite % et _ comme des jokers : les échapper pour rechercher
            // littéralement la saisie. Les valeurs restent liées comme paramètres.
            $motif = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $mot).'%';

            $query->where(function (Builder $champs) use ($motif) {
                $champs->whereRaw("LOWER(titre) LIKE ? ESCAPE '!'", [$motif])
                    ->orWhereRaw("LOWER(description) LIKE ? ESCAPE '!'", [$motif]);
            });
        }

        return $query;
    }

    public function scopePubliques(Builder $query): Builder
    {
        return $query->where('statut', 'PUBLIEE')->whereHas('association', fn ($q) => $q->where('statutverification', 'VERIFIEE'));
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class, 'idassociation', 'idassociation');
    }

    public function referent(): BelongsTo
    {
        return $this->belongsTo(AdhesionMembre::class, 'idadhesionmembre', 'idadhesionmembre');
    }

    public function creneaux(): HasMany
    {
        return $this->hasMany(Creneau::class, 'idmission', 'idmission');
    }

    public function offres(): HasMany
    {
        return $this->hasMany(OffreMission::class, 'idmission', 'idmission');
    }

    public function messagesMission(): HasMany
    {
        return $this->hasMany(MessageMission::class, 'idmission', 'idmission');
    }

    public function diffusionsPartenaires(): HasMany
    {
        return $this->hasMany(DiffusionPartenaire::class, 'idmission', 'idmission');
    }

    public function rapports(): HasMany
    {
        return $this->hasMany(RapportMission::class, 'idmission', 'idmission');
    }

    public function signalements(): HasMany
    {
        return $this->hasMany(Signalement::class, 'idmission', 'idmission');
    }

    public function dossiersControle(): HasMany
    {
        return $this->hasMany(DossierControle::class, 'idmission', 'idmission');
    }

    public function activites(): BelongsToMany
    {
        return $this->belongsToMany(TypeActivite::class, 'mobiliser_activite', 'idmission', 'codeactivite');
    }

    public function benevolesFavoris(): BelongsToMany
    {
        return $this->belongsToMany(Benevole::class, 'favoriser_mission', 'idmission', 'idbenevole');
    }

    public function rappelsAnnonce(): HasMany
    {
        return $this->hasMany(RappelAnnonce::class, 'idmission', 'idmission');
    }
}
