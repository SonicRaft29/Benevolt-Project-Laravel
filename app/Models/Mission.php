<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Mission extends Model
{
    protected $table = 'mission';
    protected $primaryKey = 'idmission';
    public $timestamps = false;

    protected $fillable = [
        'idassociation',
        'idadhesionmembre',
        'titre',
        'description',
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
        $operateur = $query->getConnection()->getDriverName() === 'pgsql' ? '~*' : 'REGEXP';
        $grammaire = $query->getQuery()->getGrammar();
        $titre = $grammaire->wrap($this->qualifyColumn('titre'));
        $description = $grammaire->wrap($this->qualifyColumn('description'));

        foreach ($mots as $mot) {
            // Échapper la saisie puis encadrer ses lettres/chiffres par des
            // limites de mot : « lac » ne doit pas correspondre à « place ».
            $debut = preg_match('/\A[\p{L}\p{N}]/u', $mot) ? '(^|[^[:alnum:]_])' : '';
            $fin = preg_match('/[\p{L}\p{N}]\z/u', $mot) ? '($|[^[:alnum:]_])' : '';
            $motif = $debut.preg_quote($mot, '~').$fin;

            $query->where(function (Builder $champs) use ($motif, $operateur, $titre, $description) {
                $champs->whereRaw("{$titre} {$operateur} ?", [$motif])
                    ->orWhereRaw("{$description} {$operateur} ?", [$motif]);
            });
        }

        return $query;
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
}
