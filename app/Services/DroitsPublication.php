<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Mission;
use Illuminate\Validation\ValidationException;

class DroitsPublication
{
    public const FORMULES = ['DECOUVERTE' => 3, 'BASIQUE' => 3, 'CONFORT' => 9];

    public function situation(Association $association): array
    {
        $abonnement = $association->abonnements()->where('statut', 'ACTIF')
            ->whereDate('debut', '<=', today())->whereDate('fin', '>=', today())
            ->orderByDesc('debut')->orderByDesc('idabonnement')->first();
        $code = $abonnement && isset(self::FORMULES[$abonnement->codeformule]) ? $abonnement->codeformule : 'DECOUVERTE';
        $utilisees = $association->missions()->whereIn('statut', Mission::STATUTS_ACTIFS)->count();

        return ['formule' => $code, 'limite' => self::FORMULES[$code], 'utilisees' => $utilisees,
            'restantes' => max(0, self::FORMULES[$code] - $utilisees)];
    }

    // Appeler sous verrou de la ligne association, commun à la création, à la publication et à l'abonnement.
    public function verifier(Association $association, ?int $missionIgnoree = null, ?int $lieu = null, string $modalite = 'DISTANCE'): void
    {
        if ($association->statutverification !== 'VERIFIEE') {
            throw ValidationException::withMessages(['mission' => 'Votre association doit être vérifiée par Benevolt avant de soumettre une annonce.']);
        }
        $situation = $this->situation($association);
        $occupees = $association->missions()->whereIn('statut', Mission::STATUTS_ACTIFS)
            ->when($missionIgnoree, fn ($q) => $q->where('idmission', '<>', $missionIgnoree))->count();
        if ($occupees >= $situation['limite']) {
            throw ValidationException::withMessages(['mission' => "Le quota de la formule {$situation['formule']} est atteint ({$situation['limite']} annonces). Archivez une annonce ou changez de formule."]);
        }
        if ($situation['formule'] === 'DECOUVERTE' && $modalite === 'PRESENTIEL' && $lieu !== (int) $association->idlieu) {
            throw ValidationException::withMessages(['idlieu' => 'La formule Découverte permet uniquement les missions en présentiel au siège de votre association.']);
        }
    }
}
