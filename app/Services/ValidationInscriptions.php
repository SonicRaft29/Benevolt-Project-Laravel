<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Compte;
use App\Models\JournalAdministration;
use App\Models\ParametrePlateforme;
use App\Models\ValidationCompte;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ValidationInscriptions
{
    public function enregistrer(Compte $compte, string $espace, ?Association $association = null): ValidationCompte
    {
        $requise = ParametrePlateforme::exigeValidation($espace);
        $validation = ValidationCompte::create([
            'idcompte' => $compte->idcompte, 'espace' => $espace,
            'idassociation' => $association?->idassociation,
            'statut' => $requise ? 'EN_ATTENTE' : 'NON_REQUISE', 'demandele' => now(),
        ]);
        if ($requise) {
            $compte->forceFill(['statut' => 'EN_ATTENTE'])->save();
        } elseif ($association) {
            $association->forceFill(['statutverification' => 'VERIFIEE', 'dateverification' => now()])->save();
        }

        return $validation;
    }

    public function decider(Compte $acteur, Compte $cible, string $decision, ?string $motif): void
    {
        DB::transaction(function () use ($acteur, $cible, $decision, $motif) {
            $compte = Compte::lockForUpdate()->findOrFail($cible->idcompte);
            abort_if($compte->estSupprime(), 404);
            $validation = $compte->validation()->lockForUpdate()->firstOrFail();
            abort_unless($acteur->peutAdministrer($validation->espace === 'association' ? 'associations' : 'benevoles'), 403);
            if ($validation->statut !== 'EN_ATTENTE') {
                throw ValidationException::withMessages(['decision' => 'Cette inscription a déjà été traitée.']);
            }
            if (! in_array($decision, ['APPROUVEE', 'REFUSEE'], true)) {
                throw ValidationException::withMessages(['decision' => 'Décision inconnue.']);
            }
            $validation->update([
                'statut' => $decision, 'motif' => $motif, 'traiteele' => now(),
                'idadministrateur' => $acteur->administrateur->idadministrateur,
            ]);
            if ($validation->idassociation) {
                Association::whereKey($validation->idassociation)->update([
                    'statutverification' => $decision === 'APPROUVEE' ? 'VERIFIEE' : 'REFUSEE',
                    'dateverification' => now(), 'idadministrateur' => $acteur->administrateur->idadministrateur,
                ]);
            }
            if ($decision === 'REFUSEE') {
                $compte->statut = 'REFUSE';
            } elseif ($compte->statut === 'EN_ATTENTE' && ($validation->espace === 'association' || $compte->emailvalide)) {
                $compte->statut = 'ACTIF';
            }
            $compte->save();
            JournalAdministration::noter($acteur, 'INSCRIPTION_'.$decision, 'compte', $compte->idcompte, $motif);
            NotifierDecision::apresValidation($compte, 'Décision concernant votre inscription',
                $decision === 'APPROUVEE'
                    ? 'Votre inscription a été approuvée. Si votre adresse e-mail reste à confirmer, utilisez le lien reçu lors de votre inscription.'
                    : 'Votre inscription a été refusée. Motif : '.$motif);
        });
    }
}
