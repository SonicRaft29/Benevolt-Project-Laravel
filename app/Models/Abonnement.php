<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Abonnement extends Model
{
    protected $table = 'abonnement';

    protected $primaryKey = 'idabonnement';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['debut' => 'date', 'fin' => 'date', 'reconduction_automatic' => 'boolean'];

    public function formule()
    {
        return $this->belongsTo(Formule::class, 'codeformule', 'codeformule');
    }

    public function association()
    {
        return $this->belongsTo(Association::class, 'idassociation', 'idassociation');
    }
}
