<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RappelEngagement extends Model
{
    protected $table = 'rappel_engagement';

    public $timestamps = false;

    protected $fillable = ['idengagement', 'type', 'creele', 'traitele', 'reprogrammee_le'];

    protected $casts = ['creele' => 'datetime', 'traitele' => 'datetime', 'reprogrammee_le' => 'datetime'];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }
}
