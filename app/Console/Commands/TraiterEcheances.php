<?php

namespace App\Console\Commands;

use App\Models\AdhesionMembre;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\Mission;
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

        return self::SUCCESS;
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
                            route('benevole.engagements'));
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
                        $candidature->idconversation ? route('association.mises-en-relation.show', [$mission->idassociation, $candidature->idconversation]) : route('association.mises-en-relation', $mission->idassociation)));
                } catch (Throwable $e) {
                    Log::warning('Rappel J+15 non notifié.', ['engagement' => $candidature->idengagement]);
                }
            }
        }
    }

    private function notifier(int $idBenevole, string $sujet, string $texte, ?string $url): void
    {
        try {
            $compte = Compte::whereHas('benevole', fn ($q) => $q->where('idbenevole', $idBenevole))->where('statut', 'ACTIF')->first();
            $compte?->notify(new AlerteEngagement($sujet, $texte, $url));
        } catch (Throwable $e) {
            Log::warning('Notification d’échéance indisponible.', ['benevole' => $idBenevole]);
        }
    }
}
