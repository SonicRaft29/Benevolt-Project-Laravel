<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Benevole extends Model
{
    protected $table = 'benevole';
    protected $primaryKey = 'idbenevole';
    public $timestamps = false;

    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }
}
