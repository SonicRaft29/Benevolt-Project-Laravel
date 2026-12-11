<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DossierControle extends Model
{
    protected $table = 'dossier_controle';

    protected $primaryKey = 'iddossiercontrole';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['ouvertle' => 'datetime', 'datelimitetraitement' => 'datetime'];

    public function etapes()
    {
        return $this->hasMany(EtapeControle::class, 'iddossiercontrole', 'iddossiercontrole');
    }

    public function mission()
    {
        return $this->belongsTo(Mission::class, 'idmission', 'idmission');
    }
}
