<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $table = 'conversation';

    protected $primaryKey = 'idconversation';

    public $timestamps = false;

    protected $fillable = [
        'idadhesionmembre',
        'adh_idadhesionmembre',
        'idbenevole',
        'idassociation',
        'idengagement',
        'date_ouverture',
        'date_fermeture',
        'motif_fermeture',
        'motifarchivage',
        'archivee',
        'archivee2',
    ];

    protected $casts = [
        'date_ouverture' => 'datetime',
        'date_fermeture' => 'datetime',
        'archivee' => 'boolean',
        'archivee2' => 'boolean',
    ];

    public function benevole(): BelongsTo
    {
        return $this->belongsTo(Benevole::class, 'idbenevole', 'idbenevole');
    }

    public function association(): BelongsTo
    {
        return $this->belongsTo(Association::class, 'idassociation', 'idassociation');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'idconversation', 'idconversation');
    }

    public function candidature(): HasOne
    {
        return $this->hasOne(Candidature::class, 'idconversation', 'idconversation');
    }

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }
}
