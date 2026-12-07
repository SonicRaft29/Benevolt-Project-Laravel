<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Disponibilite extends Model
{
    public const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];

    public const PERIODES = ['Matin' => 'Matin', 'Apres-midi' => 'Après-midi', 'Journee' => 'Journée', 'Soiree' => 'Soirée'];

    protected $table = 'disponibilite';
    protected $primaryKey = 'iddisponibilite';
    public $timestamps = false;
    protected $fillable = ['jours', 'periode'];

    public static function creneaux(): array
    {
        $creneaux = [];
        foreach (self::JOURS as $jour) {
            foreach (array_keys(self::PERIODES) as $periode) {
                $creneaux[] = $jour.'|'.$periode;
            }
        }

        return $creneaux;
    }

    public function benevole(): BelongsTo
    {
        return $this->belongsTo(Benevole::class, 'idbenevole', 'idbenevole');
    }
}
