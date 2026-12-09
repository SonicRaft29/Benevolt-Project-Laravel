<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Administrateur extends Model
{
    protected $table = 'administrateur';
    protected $primaryKey = 'idadministrateur';
    public $timestamps = false;
}
