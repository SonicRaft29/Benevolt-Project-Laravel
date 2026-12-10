<?php

namespace App\Services;

use App\Models\Association;
use App\Models\Compte;
use App\Models\DossierControle;
use App\Models\EtapeControle;
use App\Models\JournalAdministration;
use App\Models\Mission;
use App\Models\ParametrePlateforme;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModerationMissions
{
    public function ouvrir(Mission $mission): void
    {
        DossierControle::create([
            'idmission' => $mission->idmission, 'type' => 'MODERATION_ANNONCE',
            'statut' => 'EN_COURS', 'ouvertle' => now(),
            'datelimitetraitement' => $mission->sensible ? now()->addDays(5) : $this->delaiDiffusion(),
        ]);
    }

    public function dossier(Mission $mission): ?DossierControle
    {
        return DossierControle::where('idmission', $mission->idmission)->where('type', 'MODERATION_ANNONCE')
            ->orderByDesc('iddossiercontrole')->first();
    }

    /**
     * Applique le statut de soumission : en attente de vérification si la modération
     * est active (toujours le cas pour une mission sensible), publié directement sinon.
     */
    public function appliquerSoumission(Mission $mission): void
    {
        $mission->soumisele = now();
        if ($mission->sensible || ParametrePlateforme::exigeModerationAnnonces()) {
            $mission->statut = $mission->sensible ? 'EN_ATTENTE_JURIDIQUE' : 'EN_ATTENTE_MODERATION';
            $mission->publieele = null;
            $mission->save();
            $this->ouvrir($mission);
        } else {
            $mission->statut = 'PUBLIEE';
            $mission->publieele = now();
            $mission->derniereconfirmation = now();
            $mission->save();
        }
    }

    public function decider(Compte $acteur, Mission $cible, string $decision, ?string $motif, ?string $justificatifs = null): void
    {
        DB::transaction(function () use ($acteur, $cible, $decision, $motif, $justificatifs) {
            $association = Association::lockForUpdate()->findOrFail($cible->idassociation);
            $mission = Mission::lockForUpdate()->findOrFail($cible->idmission);
            $juridique = in_array($decision, ['AVIS_FAVORABLE', 'AVIS_DEFAVORABLE'], true);
            abort_unless($acteur->peutAdministrer($juridique ? 'juridique' : 'missions'), 403);
            $attendu = $juridique ? 'EN_ATTENTE_JURIDIQUE' : 'EN_ATTENTE_MODERATION';
            if ($mission->statut !== $attendu || ($juridique && ! $mission->sensible)) {
                throw ValidationException::withMessages(['decision' => 'Cette annonce n’attend pas cette décision. Rechargez la page.']);
            }
            $dossier = $this->dossier($mission);
            if (! $dossier) {
                throw ValidationException::withMessages(['decision' => 'Le dossier de modération est absent. Soumettez de nouveau cette annonce.']);
            }
            if ($decision === 'PUBLIEE') {
                if ($mission->sensible && ! $dossier->etapes()->where('decision', 'AVIS_FAVORABLE')->exists()) {
                    throw ValidationException::withMessages(['decision' => 'L’avis juridique favorable est obligatoire pour cette mission sensible.']);
                }
                $lieu = $mission->offres()->whereNotNull('idlieu')->value('idlieu');
                app(DroitsPublication::class)->verifier($association, $mission->idmission, $lieu ? (int) $lieu : null, $mission->modalitepresence);
                // Toutes les offres sont contrôlées, pas seulement la première.
                if (app(DroitsPublication::class)->situation($association)['formule'] === 'DECOUVERTE'
                    && $mission->modalitepresence === 'PRESENTIEL'
                    && $mission->offres()->where('idlieu', '<>', $association->idlieu)->exists()) {
                    throw ValidationException::withMessages(['decision' => 'Une offre se situe hors du siège autorisé par la formule Découverte.']);
                }
                $mission->publieele = now();
                $mission->derniereconfirmation = now();
                $dossier->statut = 'ACCEPTE';
            } elseif ($decision === 'MODIFICATIONS_DEMANDEES') {
                $ids = DossierControle::where('idmission', $mission->idmission)->pluck('iddossiercontrole');
                if (EtapeControle::whereIn('iddossiercontrole', $ids)->where('decision', 'MODIFICATIONS_DEMANDEES')->exists()) {
                    throw ValidationException::withMessages(['decision' => 'Une demande de modification a déjà été faite. Publiez ou refusez cette annonce.']);
                }
                $dossier->datelimitetraitement = now()->addDays(7);
                $dossier->statut = 'MODIFICATIONS_DEMANDEES';
            } elseif ($decision === 'AVIS_FAVORABLE') {
                $mission->justificatifsexiges = $justificatifs;
                $dossier->datelimitetraitement = $this->delaiDiffusion();
            } elseif (in_array($decision, ['REFUSEE', 'AVIS_DEFAVORABLE'], true)) {
                $dossier->statut = 'REFUSE';
            } else {
                throw ValidationException::withMessages(['decision' => 'Décision inconnue.']);
            }
            $mission->statut = match ($decision) {
                'AVIS_FAVORABLE' => 'EN_ATTENTE_MODERATION',
                'AVIS_DEFAVORABLE' => 'REFUSEE', default => $decision,
            };
            $mission->save();
            $dossier->save();
            EtapeControle::create([
                'iddossiercontrole' => $dossier->iddossiercontrole,
                'idadministrateur' => $acteur->administrateur->idadministrateur,
                'date' => now(), 'decision' => $decision, 'motif' => $motif,
            ]);
            JournalAdministration::noter($acteur, 'MISSION_'.$decision, 'mission', $mission->idmission, $motif);
            NotifierDecision::apresValidation($mission->referent?->compte, 'Suivi de votre annonce Benevolt',
                $mission->titre.' : '.Mission::STATUTS[$mission->statut].($motif ? '. '.$motif : ''));
        });
    }

    private function delaiDiffusion()
    {
        $date = now();
        for ($jours = 0; $jours < 2;) {
            $date->addDay();
            if ($date->isWeekday()) {
                $jours++;
            }
        }

        return $date;
    }
}
