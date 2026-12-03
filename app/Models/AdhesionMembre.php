<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdhesionMembre extends Model
{
    protected $table = 'adhesion_membre';
    protected $primaryKey = 'idadhesionmembre';
    public $timestamps = false;

    protected $fillable = [
        'idcompte',
        'idassociation',
        'role',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class, 'idassociation', 'idassociation');
    }
}