<?php

namespace App\Console\Commands;

use App\Models\AdhesionMembre;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\DossierControle;
use App\Models\Mission;
use App\Models\RappelAnnonce;
use App\Models\RappelEngagement;
use App\Notifications\AlerteEngagement;
use App\Services\DroitsPublication;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class TraiterEcheances extends Command
{
    protected $signature = 'benevolt:echeances';

    protected $description = 'Échéances automatiques : fermeture des conversations sans réponse, rappels J-3/J-1, archivage des missions ponctuelles terminées, rappel J+15 de validation de participation.';

    public function handle(): int
    {
        if (! Schema::hasTable('rappel_engagement')) {
            $this->warn('Table rappel_engagement absente : exécutez la migration 2026_12_10_000008.');

            return self::SUCCESS;
        }
        $maintenant = now();
        $this->fermerSansReponse($maintenant);
        $this->rappelsCreneaux($maintenant);
        $this->archiverMissionsTerminees($maintenant);
        $this->rappelsParticipation($maintenant);
        if (Schema::hasTable('rappel_annonce')) {
            $this->relancesModeration($maintenant);
        } else {
            $this->warn('Table rappel_annonce absente : exécutez la migration 2026_12_10_000009.');
        }

        return self::SUCCESS;
    }

    /**
     * Sujet p. 22-23 : relance du service juridique après 5 jours sans avis sur une annonce
     * sensible, retour en brouillon après 7 jours sans correction, et confirmation trimestrielle
     * des annonces régulières (archivage sans réponse sous 15 jours).
     */
    private function relancesModeration($maintenant): void
    {
        // 1. Relance juridique : 5 jours sans avis sur une annonce sensible.
        $dossiers = DossierControle::where('type', 'ANNONCE')->where('statut', 'EN_COURS')
            ->whereNull('datederniererelance')
            ->where('ouvertle', '<=', $maintenant->copy()->subDays(5))
            ->whereHas('mission', fn ($q) => $q->where('statut', 'EN_ATTENTE_JURIDIQUE'))
            ->with('mission')->get();
        foreach ($dossiers as $dossier) {
            $dossier->update(['datederniererelance' => $maintenant]);
            $mission = $dossier->mission;
            foreach (['Juridique', 'Diffusion'] as $service) {
                $this->notifierService($service, 'Relance d’avis juridique — Benevolt',
                    'L’annonce sensible « '.$mission->titre.' » attend un avis depuis plus de 5 jours (relance par le service diffusion).',
                    route('admin.juridique.show', $mission->idmission));
            }
            $this->info('Relance juridique envoyée pour l’annonce '.$mission->idmission);
        }

        // 2. Retour en brouillon : 7 jours sans correction après une demande de modification.
        $modifications = Mission::where('statut', 'MODIFICATIONS_DEMANDEES')
            ->whereHas('dossiersControle', fn ($q) => $q->where('type', 'ANNONCE')
                ->where('statut', 'MODIFICATIONS_DEMANDEES')->whereNotNull('datelimitetraitement')
                ->where('datelimitetraitement', '<=', $maintenant))
            ->whereDoesntHave('rappelsAnnonce', fn ($q) => $q->where('type', 'RETOUR_BROUILLON'))
            ->with('association', 'referent.compte')->get();
        foreach ($modifications as $mission) {
            DB::transaction(function () use ($mission, $maintenant) {
                $mission->update(['statut' => 'BROUILLON', 'publieele' => null]);
                RappelAnnonce::create(['idmission' => $mission->idmission, 'type' => 'RETOUR_BROUILLON', 'creele' => $maintenant, 'traitele' => $maintenant]);
            });
            $this->notifierAssociation($mission, 'Annonce remise en brouillon — Benevolt',
                'Sans modification sous 7 jours, l’annonce « '.$mission->titre.' » repasse en brouillon (sujet, p. 22).');
            $this->info('Annonce '.$mission->idmission.' remise en brouillon après 7 jours sans correction');
        }

        // 3. Confirmation trimestrielle des annonces régulières publiées.
        $aConfirmer = Mission::where('statut', 'PUBLIEE')->where('nature', 'REGULIERE')
            ->where(fn ($q) => $q->whereNull('derniereconfirmation')
                ->orWhere('derniereconfirmation', '<=', $maintenant->copy()->subMonths(3)))
            ->with('association', 'referent.compte')->get();
        foreach ($aConfirmer as $mission) {
            $rappel = RappelAnnonce::where('idmission', $mission->idmission)->where('type', 'CONFIRMATION_TRIMESTRIELLE')->first();
            if (! $rappel) {
                RappelAnnonce::create(['idmission' => $mission->idmission, 'type' => 'CONFIRMATION_TRIMESTRIELLE', 'creele' => $maintenant]);
                $this->notifierAssociation($mission, 'Confirmez l’actualité de votre annonce — Benevolt',
                    'Cela fait 3 mois que l’annonce « '.$mission->titre.' » est en ligne : confirmez-la dans « Mes missions » sous 15 jours, sinon elle sera archivée.',
                    route('missions.mes-missions'));
            } elseif ($rappel->creele->copy()->addDays(15)->lessThanOrEqualTo($maintenant)) {
                DB::transaction(function () use ($mission, $rappel) {
                    $mission->update(['statut' => 'ARCHIVEE']);
                    $rappel->delete();
                });
                $this->notifierAssociation($mission, 'Annonce archivée — Benevolt',
                    'Sans confirmation sous 15 jours, l’annonce « '.$mission->titre.' » est archivée (sujet, p. 23).');
                $this->info('Annonce '.$mission->idmission.' archivée faute de confirmation trimestrielle');
            }
        }
    }

    private function notifierService(string $service, string $sujet, string $texte, ?string $url): void
    {
        try {
            $comptes = Compte::where('statut', 'ACTIF')
                ->whereHas('administrateur', fn ($q) => $q->where('service', $service))->get();
            foreach ($comptes as $compte) {
                $compte->notify(new AlerteEngagement($sujet, $texte, $url, 'decision'));
            }
        } catch (Throwable $e) {
            Log::warning('Notification au service '.$service.' indisponible.');
        }
    }

    private function notifierAssociation(Mission $mission, string $sujet, string $texte, ?string $url = null): void
    {
        try {
            $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                    ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                ->pluck('idcompte');
            foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                $destinataire->notify(new AlerteEngagement($sujet, $texte, $url ?? route('missions.mes-missions'), 'rappel'));
            }
        } catch (Throwable $e) {
            Log::warning('Notification à l’association indisponible.', ['mission' => $mission->idmission]);
        }
    }

    /** III.2 : sans réponse de l’association (24 h formule Découverte, 14 jours sinon), la conversation est fermée et la candidature archivée. */
    private function fermerSansReponse($maintenant): void
    {
        $candidatures = Candidature::whereIn('statut', ['EN_COURS', 'ACCEPTEE'])
            ->whereNotNull('date_transmise')
            ->with('engagement.offre.mission.association', 'conversation.messages')
            ->get()
            ->filter(fn (Candidature $c) => $c->estTransmise());

        foreach ($candidatures as $candidature) {
            $conversation = $candidature->conversation;
            if (! $conversation || $conversation->archivee) {
                continue;
            }
            $mission = $candidature->engagement?->offre?->mission;
            if (! $mission) {
                continue;
            }
            // "Sans réponse" = aucun message d’un membre actif de l’association dans la conversation.
            $idsMembres = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)->pluck('idcompte');
            $repondu = $conversation->messages->contains(fn ($m) => in_array((int) $m->idcompte, $idsMembres->map(fn ($v) => (int) $v)->all(), true));
            if ($repondu) {
                continue;
            }
            $formule = app(DroitsPublication::class)->situation($mission->association)['formule'];
            $delai = $formule === 'DECOUVERTE' ? now()->subHours(24) : $maintenant->copy()->subDays(14);
            if ($candidature->date_transmise->greaterThan($delai)) {
                continue;
            }
            DB::transaction(function () use ($candidature, $conversation, $formule) {
                $motif = 'Sans réponse de l’association dans le délai imparti ('.($formule === 'DECOUVERTE' ? '24 h, formule Découverte' : '14 jours').').';
                $candidature->update(['statut' => 'ARCHIVEE', 'motif_archivage' => $motif]);
                $conversation->update([
                    'archivee' => true, 'motifarchivage' => $motif,
                    'date_fermeture' => $conversation->date_fermeture ?? now(),
                    'motif_fermeture' => $conversation->motif_fermeture ?? $motif,
                ]);
                $this->notifier($candidature->engagement->idbenevole, 'Candidature archivée — Benevolt',
                    'L’association n’a pas répondu dans le délai imparti : la conversation est fermée et la candidature archivée. Vous pouvez postuler à une autre annonce.',
                    route('benevole.engagements'));
            });
            $this->info('Conversation fermée sans réponse : candidature '.$candidature->idengagement);
        }
    }

    /** Rappels J-3 et J-1 avant un créneau réservé (inscription confirmée). */
    private function rappelsCreneaux($maintenant): void
    {
        $inscriptions = DB::table('inscription')->where('statut', 'CONFIRMEE')
            ->join('engagement', 'engagement.idengagement', '=', 'inscription.idengagement')
            ->join('offre_mission', 'offre_mission.idoffremission', '=', 'engagement.idoffremission')
            ->join('creneau', 'creneau.idcreneau', '=', 'offre_mission.idcreneau')
            ->where('creneau.debut_creneau', '>', $maintenant)
            ->select('inscription.idengagement', 'engagement.idbenevole', 'creneau.debut_creneau', 'creneau.fin_creneau')
            ->get();

        foreach ($inscriptions as $inscription) {
            $debut = \Carbon\Carbon::parse($inscription->debut_creneau);
            foreach ([3 => 'RAPPEL_J3', 1 => 'RAPPEL_J1'] as $jours => $type) {
                if ($debut->copy()->subDays($jours)->lessThanOrEqualTo($maintenant) && $debut->greaterThan($maintenant)) {
                    $existe = RappelEngagement::where('idengagement', $inscription->idengagement)->where('type', $type)->exists();
                    if (! $existe) {
                        RappelEngagement::create(['idengagement' => $inscription->idengagement, 'type' => $type, 'creele' => $maintenant]);
                        $this->notifier($inscription->idbenevole, 'Rappel de mission — Benevolt',
                            'Votre créneau du '.$debut->format('d/m/Y à H:i').' ('.$debut->format('H:i').'–'.\Carbon\Carbon::parse($inscription->fin_creneau)->format('H:i').') approche '.($jours === 3 ? 'dans 3 jours' : 'demain').'.',
                            route('benevole.engagements'), 'rappel');
                    }
                }
            }
        }
    }

    /** III.1 : une mission ponctuelle est archivée automatiquement le lendemain de son dernier créneau. */
    private function archiverMissionsTerminees($maintenant): void
    {
        $aArchiver = Mission::where('nature', 'PONCTUELLE')->where('statut', 'PUBLIEE')
            ->whereDoesntHave('creneaux', fn ($q) => $q->where('fin_creneau', '>=', $maintenant->copy()->startOfDay()))
            ->get();
        foreach ($aArchiver as $mission) {
            $mission->update(['statut' => 'ARCHIVEE']);
            $this->info('Mission ponctuelle archivée automatiquement : '.$mission->idmission);
        }
    }

    /** III.2 : 15 jours après le premier échange, il faut demander à l’association si le bénévole a rejoint la structure. */
    private function rappelsParticipation($maintenant): void
    {
        $candidatures = Candidature::whereIn('statut', ['EN_COURS', 'ACCEPTEE'])
            ->whereNotNull('date_premier_echange')
            ->with('engagement.offre.mission', 'engagement.participation')
            ->get()
            ->filter(fn (Candidature $c) => $c->engagement && ! $c->engagement->participation
                && $c->date_premier_echange->copy()->addDays(15)->lessThanOrEqualTo($maintenant));

        foreach ($candidatures as $candidature) {
            $rappel = RappelEngagement::where('idengagement', $candidature->idengagement)->where('type', 'RAPPEL_J15')->first();
            if ($rappel) {
                if ($rappel->reprogrammee_le && $rappel->reprogrammee_le->lessThanOrEqualTo($maintenant)) {
                    $rappel->update(['creele' => $maintenant, 'reprogrammee_le' => null]);
                } else {
                    continue;
                }
            } else {
                RappelEngagement::create(['idengagement' => $candidature->idengagement, 'type' => 'RAPPEL_J15', 'creele' => $maintenant]);
            }
            $mission = $candidature->engagement->offre->mission;
            $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                    ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                ->pluck('idcompte');
            foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                try {
                    $destinataire->notify(new AlerteEngagement('Validation de participation — Benevolt',
                        'Cela fait 15 jours depuis le premier échange pour « '.$mission->titre.' ». Le bénévole a-t-il rejoint la structure ?',
                        $candidature->idconversation ? route('association.mises-en-relation.show', [$mission->idassociation, $candidature->idconversation]) : route('association.mises-en-relation', $mission->idassociation),
                        'rappel'));
                } catch (Throwable $e) {
                    Log::warning('Rappel J+15 non notifié.', ['engagement' => $candidature->idengagement]);
                }
            }
        }
    }

    private function notifier(int $idBenevole, string $sujet, string $texte, ?string $url, string $type = 'engagement'): void
    {
        try {
            $compte = Compte::whereHas('benevole', fn ($q) => $q->where('idbenevole', $idBenevole))->where('statut', 'ACTIF')->first();
            $compte?->notify(new AlerteEngagement($sujet, $texte, $url, $type));
        } catch (Throwable $e) {
            Log::warning('Notification d’échéance indisponible.', ['benevole' => $idBenevole]);
        }
    }
}
