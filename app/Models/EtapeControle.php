<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EtapeControle extends Model
{
    protected $table = 'etape_controle';

    protected $primaryKey = 'idetapecontrole';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['date' => 'datetime'];

    public function auteur()
    {
        return $this->belongsTo(Administrateur::class, 'idadministrateur', 'idadministrateur');
    }
}
