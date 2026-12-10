<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Benevole extends Model
{
    protected $table = 'benevole';

    protected $primaryKey = 'idbenevole';

    public $timestamps = false;

    protected $fillable = [
        'idcompte', 'idlieu', 'telephone', 'photo',
        'presentation', 'motivation', 'diponible',
    ];

    protected $casts = ['diponible' => 'boolean', 'datenaissance' => 'date'];

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function lieu(): BelongsTo
    {
        return $this->belongsTo(Lieu::class, 'idlieu', 'idlieu');
    }

    public function getPhotoUrlAttribute(): ?string
    {
        return \App\Support\ImagePublique::url($this->photo);
    }
}
