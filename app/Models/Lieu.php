<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Lieu extends Model
{
    protected $table = 'lieu';

    protected $primaryKey = 'idlieu';

    public $timestamps = false;

    protected $fillable = [
        'ville',
        'codepostal',
        'rue',
        'departement',
        'latitude',
        'longitude',
        'adresse_benevole_privee',
    ];

    protected $casts = [
        'latitude' => 'decimal:6',
        'longitude' => 'decimal:6',
        'adresse_benevole_privee' => 'boolean',
    ];

    public function scopePublics(Builder $query): Builder
    {
        return $query->where('adresse_benevole_privee', false);
    }

    public function distanceVers(float $lat, float $lng): ?float
    {
        if ($this->latitude === null || $this->longitude === null) {
            return null;
        }

        $dLat = deg2rad((float) $this->latitude - $lat);
        $dLng = deg2rad((float) $this->longitude - $lng);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad((float) $this->latitude)) * sin($dLng / 2) ** 2;

        return round(6371 * 2 * asin(min(1, sqrt($a))), 1);
    }
}
