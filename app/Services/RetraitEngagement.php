<?php

namespace App\Services;

use App\Models\AdhesionMembre;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\Engagement;
use App\Models\EvenementEngagement;
use App\Models\OffreMission;
use App\Notifications\EngagementRetire;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

class RetraitEngagement
{
    public function executer(Compte $acteur, int $idEngagement, string $type): string
    {
        abort_unless(in_array($type, ['DESINSCRIPTION', 'RETRAIT_CANDIDATURE'], true), 404);
        abort_unless(Schema::hasTable('evenement_engagement'), 503, 'Le suivi des engagements est en cours de mise à jour. Réessayez après la migration.');

        return DB::transaction(function () use ($acteur, $idEngagement, $type) {
            $compte = Compte::lockForUpdate()->findOrFail($acteur->idcompte);
            abort_unless($compte->peutAcceder('benevole'), 403);
            $source = Engagement::where('idbenevole', $compte->benevole->idbenevole)->findOrFail($idEngagement);
            // Même verrou d’offre que l’inscription, puis verrou de l’engagement.
            $offre = OffreMission::lockForUpdate()->findOrFail($source->idoffremission);
            $engagement = Engagement::where('idbenevole', $compte->benevole->idbenevole)->lockForUpdate()->findOrFail($idEngagement);
            abort_unless($engagement->idoffremission === $offre->idoffremission, 409);
            $engagement->setRelation('offre', $offre->load('mission', 'creneau'));
            $engagement->load('participation');
            $visible = true;
            if ($type === 'DESINSCRIPTION') {
                $inscription = $engagement->inscription()->lockForUpdate()->firstOrFail();
                $engagement->setRelation('inscription', $inscription);
                if ($inscription->statut === 'ANNULEE') {
                    return 'Cette inscription est déjà annulée.';
                }
                if (! $engagement->peutSeDesinscrire()) {
                    throw ValidationException::withMessages(['engagement' => 'La désinscription est possible uniquement jusqu’à la veille du créneau. Une participation accomplie reste dans votre historique.']);
                }
                $inscription->update(['statut' => 'ANNULEE', 'date_annulation' => now()]);
                $texte = 'Le bénévole s’est désinscrit du créneau du '.$offre->creneau->debut_creneau->format('d/m/Y à H:i').'. La place est libérée.';
                $message = 'Votre désinscription est enregistrée. La place a été libérée.';
            } else {
                $candidature = $engagement->candidature()->lockForUpdate()->firstOrFail();
                $engagement->setRelation('candidature', $candidature);
                if (in_array($candidature->statut, ['ARCHIVEE', 'REFUSEE', 'ANNULEE'], true)) {
                    return 'Cette candidature est déjà clôturée.';
                }
                if (! $engagement->peutRetirerCandidature()) {
                    throw ValidationException::withMessages(['engagement' => 'Cette candidature ne peut plus être retirée. Une mission accomplie reste dans votre historique.']);
                }
                $motif = 'Retrait de la candidature à l’initiative du bénévole.';
                if ($candidature->idconversation) {
                    $conversation = Conversation::lockForUpdate()->findOrFail($candidature->idconversation);
                    abort_unless((int) $conversation->idbenevole === (int) $engagement->idbenevole
                        && (int) $conversation->idassociation === (int) $offre->mission->idassociation, 409);
                    $conversation->update(['archivee' => true, 'motifarchivage' => $motif,
                        'date_fermeture' => $conversation->date_fermeture ?? now(),
                        'motif_fermeture' => $conversation->motif_fermeture ?? $motif]);
                }
                // Ne pas révéler à l’association une candidature sensible encore en instruction.
                $visible = $candidature->date_transmise !== null
                    && (! $offre->mission->sensible || $candidature->etat_instruction === 'TRAITEE');
                $candidature->update(['statut' => 'ARCHIVEE', 'motif_archivage' => $motif]);
                $texte = $candidature->idconversation ? 'Le bénévole a retiré sa candidature et archivé la conversation.' : 'Le bénévole a retiré sa candidature.';
                $message = $candidature->idconversation ? 'Votre candidature est retirée et la conversation est archivée. Les messages sont conservés.' : 'Votre candidature est retirée.';
            }
            $evenement = EvenementEngagement::create(['idengagement' => $engagement->idengagement,
                'idassociation' => $offre->mission->idassociation, 'idacteur' => $compte->idcompte,
                'type' => $type, 'creele' => now(), 'texte' => $texte, 'visible_association' => $visible]);
            if ($visible) {
                DB::afterCommit(fn () => $this->notifier($evenement->id));
            }

            return $message;
        });
    }

    private function notifier(int $idEvenement): void
    {
        try {
            $evenement = EvenementEngagement::with('engagement.offre.mission')->findOrFail($idEvenement);
            $mission = $evenement->engagement->offre->mission;
            $ids = AdhesionMembre::where('idassociation', $evenement->idassociation)->where('actif', true)
                ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                    ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                ->pluck('idcompte');
            foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                try {
                    $destinataire->notify(new EngagementRetire($evenement->idassociation, $mission->titre, $evenement->texte));
                } catch (Throwable $erreur) {
                    Log::warning('Notification de retrait non envoyée ; le suivi reste disponible.', ['evenement' => $idEvenement, 'compte' => $destinataire->idcompte]);
                }
            }
        } catch (Throwable $erreur) {
            Log::warning('Notification de retrait indisponible ; le suivi reste enregistré.', ['evenement' => $idEvenement]);
        }
    }
}
