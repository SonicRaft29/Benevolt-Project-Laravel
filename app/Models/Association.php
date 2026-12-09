<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Association extends Model
{
    protected $table = 'association';

    protected $primaryKey = 'idassociation';

    public $timestamps = false;

    protected $fillable = [
        'codedomaine',
        'idadministrateur',
        'ass_idassociation',
        'idlieu',
        'nom',
        'numerornaousiren',
        'telephone',
        'emailcontact',
        'siteweb',
        'presentation',
        'horairespermanence',
        'statutverification',
        'dateverification',
        'accueilformation',
    ];

    protected $casts = [
        'dateverification' => 'datetime',
    ];

    public function domaine(): BelongsTo
    {
        return $this->belongsTo(Domaine::class, 'codedomaine', 'codedomaine');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }

    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class, 'idassociation', 'idassociation');
    }

    public function abonnements(): HasMany
    {
        return $this->hasMany(Abonnement::class, 'idassociation', 'idassociation');
    }

    public function membres(): HasMany
    {
        return $this->hasMany(AdhesionMembre::class, 'idassociation', 'idassociation');
    }
}
