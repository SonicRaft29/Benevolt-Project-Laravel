<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inscription extends Model
{
    protected $table = 'inscription';
    protected $primaryKey = 'idengagement';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = [
        'idengagement',
        'statut',
        'date_confirmation',
        'date_annulation',
    ];

    protected $casts = [
        'date_confirmation' => 'datetime',
        'date_annulation' => 'datetime',
    ];

    public function engagement(): BelongsTo
    {
        return $this->belongsTo(Engagement::class, 'idengagement', 'idengagement');
    }
}