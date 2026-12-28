<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Administrateur extends Model
{
    protected $table = 'administrateur';

    protected $primaryKey = 'idadministrateur';

    public $timestamps = false;

    public const SERVICES = [
        'Administration' => 'Administration générale',
        'Engagement' => 'Service Engagement',
        'Diffusion' => 'Service diffusion',
        'Juridique' => 'Service juridique',
        'Comptabilite' => 'Service comptable',
    ];

    public function compte()
    {
        return $this->belongsTo(Compte::class, 'idcompte', 'idcompte');
    }

    public function autorise(string $fonction): bool
    {
        $service = Str::upper(Str::ascii(trim((string) $this->service)));

        return match ($service) {
            'ADMINISTRATION' => in_array($fonction, ['statistiques', 'benevoles', 'associations', 'missions', 'juridique', 'abonnements', 'parametres', 'personnel', 'journal'], true),
            'ENGAGEMENT' => in_array($fonction, ['benevoles', 'candidatures'], true),
            'DIFFUSION' => in_array($fonction, ['associations', 'missions'], true),
            'JURIDIQUE' => $fonction === 'juridique',
            'COMPTABILITE' => $fonction === 'abonnements',
            default => false,
        };
    }
}
