<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TypeActivite extends Model
{
    protected $table = 'type_activite';
    protected $primaryKey = 'codeactivite';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'codeactivite',
        'libelle',
    ];
}