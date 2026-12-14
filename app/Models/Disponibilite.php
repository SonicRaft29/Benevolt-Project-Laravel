<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Disponibilite extends Model
{
    public const PERIODES = ['JOURNEE' => 'En journée', 'SOIREE' => 'En soirée'];

    public const JOURS = ['SEMAINE' => 'En semaine', 'WEEKEND' => 'Le week-end', 'VACANCES' => 'Pendant les vacances'];

    protected $table = 'disponibilite';

    protected $primaryKey = 'iddisponibilite';

    public $timestamps = false;
}
