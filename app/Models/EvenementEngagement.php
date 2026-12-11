<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvenementEngagement extends Model
{
    protected $table = 'evenement_engagement';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['creele' => 'datetime', 'visible_association' => 'boolean'];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }

    public function acteur(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idacteur', 'idcompte');
    }
}
