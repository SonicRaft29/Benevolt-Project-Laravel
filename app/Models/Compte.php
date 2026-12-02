<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Compte extends Authenticatable
{
    protected $table = 'compte';
    protected $primaryKey = 'idcompte';
    public $timestamps = false;
    protected $rememberTokenName = null;

    protected $fillable = ['nom', 'prenom', 'emailconnexion', 'motdepassehache'];
    protected $hidden = ['motdepassehache'];

    protected $casts = [
        'motdepassehache' => 'hashed',
        'creele' => 'datetime',
        'emailvalide' => 'boolean',
    ];

    public function getAuthPassword()
    {
        return $this->motdepassehache;
    }

    public function benevole(): HasOne
    {
        return $this->hasOne(Benevole::class, 'idcompte', 'idcompte');
    }

    public function associations(): BelongsToMany
    {
        return $this->belongsToMany(Association::class, 'adhesion_membre', 'idcompte', 'idassociation')
            ->withPivot('role', 'actif')
            ->wherePivot('actif', true);
    }

    public function peutAcceder(string $espace): bool
    {
        if ($this->statut !== 'ACTIF') {
            return false;
        }

        return match ($espace) {
            'benevole' => $this->benevole()->exists(),
            'association' => $this->associations()->exists(),
            default => false,
        };
    }
}
