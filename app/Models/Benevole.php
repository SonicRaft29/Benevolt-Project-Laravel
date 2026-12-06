<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Benevole extends Model
{
    protected $table = 'benevole';
    protected $primaryKey = 'idbenevole';
    public $timestamps = false;

    protected $casts = [
        'datenaissance' => 'date',
        'diponible' => 'boolean', // (sic) nom de la colonne dans le schéma
    ];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }
}
