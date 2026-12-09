<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JournalAdministration extends Model
{
    protected $table = 'journal_administration';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['date' => 'datetime'];

    public function auteur()
    {
        return $this->belongsTo(Administrateur::class, 'idadministrateur', 'idadministrateur');
    }

    public static function noter(?Compte $acteur, string $action, string $objet, ?int $id, ?string $motif = null): void
    {
        static::create([
            'idadministrateur' => $acteur?->administrateur?->idadministrateur,
            'action' => $action, 'objet' => $objet, 'idobjet' => $id,
            'motif' => $motif, 'date' => now(),
        ]);
    }
}
