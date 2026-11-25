<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Creneau extends Model
{
    protected $table = 'creneau';
    protected $primaryKey = 'idcreneau';
    public $timestamps = false;

    protected $fillable = [
        'idmission',
        'debut_creneau',
        'fin_creneau',
    ];

    protected $casts = [
        'debut_creneau' => 'datetime',
        'fin_creneau' => 'datetime',
    ];

    public function mission(): BelongsTo
    {
        return $this->belongsTo(Mission::class, 'idmission', 'idmission');
    }
}