<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Engagement extends Model
{
    protected $table = 'engagement';
    protected $primaryKey = 'idengagement';
    public $timestamps = false;

    protected $fillable = [
        'idbenevole',
        'idoffremission',
        'date_creation',
    ];

    protected $casts = [
        'date_creation' => 'datetime',
    ];

    public function offre(): BelongsTo
    {
        return $this->belongsTo(OffreMission::class, 'idoffremission', 'idoffremission');
    }

    public function inscription(): HasOne
    {
        return $this->hasOne(Inscription::class, 'idengagement', 'idengagement');
    }

    public function candidature(): HasOne
    {
        return $this->hasOne(Candidature::class, 'idengagement', 'idengagement');
    }
}
