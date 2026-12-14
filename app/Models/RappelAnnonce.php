<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RappelAnnonce extends Model
{
    protected $table = 'rappel_annonce';

    public $timestamps = false;

    protected $fillable = ['idmission', 'type', 'creele', 'traitele'];

    protected $casts = ['creele' => 'datetime', 'traitele' => 'datetime'];

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'idmission', 'idmission');
    }
}
