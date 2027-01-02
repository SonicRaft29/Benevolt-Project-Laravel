<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Benevole;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\Creneau;
use App\Models\Engagement;
use App\Models\Inscription;
use App\Models\Message;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Notifications\CandidatureRecue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class EngagementController extends Controller
{
    private const STATUT_INSCRIPTION_ACTIVE = 'CONFIRMEE';

    private const STATUTS_CANDIDATURE_CLOS = ['ARCHIVEE', 'REFUSEE', 'ANNULEE'];

    /**
     * US : s'inscrire sur un créneau d'une mission ponctuelle à inscription directe.
     * Crée un ENGAGEMENT et son sous-type INSCRIPTION (statut CONFIRMEE).
     */
    public function inscrire(Request $request, Mission $mission): RedirectResponse
    {
        $donnees = $request->validate([
            'offre' => ['required', 'integer'],
            'lieu' => ['nullable', 'integer', 'min:1'],
        ], [
            'offre.required' => 'Veuillez choisir un créneau.',
            'offre.integer' => 'Créneau invalide.',
        ]);

        $benevole = $this->benevoleActif($request);
        abort_unless($mission->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE', 404);
        abort_unless(Schema::hasColumn('conversation', 'idengagement'), 503, 'La messagerie des engagements est en cours de mise à jour. Réessayez après la migration.');

        if (! $mission->inscriptiondirecte) {
            return $this->retour($mission, $request)->withErrors([
                'engagement' => 'Cette mission ne propose pas d’inscription directe : écrivez à l’association pour proposer votre aide.',
            ]);
        }

        $creneau = null;
        $erreur = DB::transaction(function () use ($donnees, $mission, $benevole, $request, &$creneau) {
            // Verrou sur l'offre : deux inscriptions simultanées ne peuvent pas dépasser la capacité.
            $offre = OffreMission::with('creneau')
                ->where('idoffremission', $donnees['offre'])
                ->duCalendrier($mission)
                ->lockForUpdate()
                ->first();

            if (! $offre || ! $offre->creneau) {
                return 'Ce créneau n’existe pas pour cette mission.';
            }
            if ($mission->modalitepresence === 'PRESENTIEL' && isset($donnees['lieu']) && (int) $donnees['lieu'] !== (int) $offre->idlieu) {
                return 'Ce créneau ne correspond pas au lieu sélectionné.';
            }
            $request->merge(['lieu' => $mission->modalitepresence === 'PRESENTIEL' ? $offre->idlieu : null]);

            if ($offre->creneau->fin_creneau->isPast()) {
                return 'Ce créneau est terminé.';
            }
            if (! $offre->creneau->debut_creneau->isFuture()) {
                return 'Ce créneau a déjà commencé. Les inscriptions sont closes.';
            }

            $actifs = Engagement::where('idoffremission', $offre->idoffremission)
                ->whereHas('inscription', fn ($q) => $q->where('statut', self::STATUT_INSCRIPTION_ACTIVE));

            if ((clone $actifs)->where('idbenevole', $benevole->idbenevole)->exists()) {
                return 'Vous êtes déjà inscrit(e) sur ce créneau.';
            }
            if ($offre->capacite === null) {
                return 'Le nombre de places de ce créneau n’est pas encore précisé par l’association.';
            }

            if ($offre->capacite !== null && (clone $actifs)->count() >= $offre->capacite) {
                return 'Ce créneau est complet.';
            }

            $engagement = Engagement::create([
                'idbenevole' => $benevole->idbenevole,
                'idoffremission' => $offre->idoffremission,
                'date_creation' => now(),
            ]);

            Inscription::create([
                'idengagement' => $engagement->idengagement,
                'statut' => self::STATUT_INSCRIPTION_ACTIVE,
                'date_confirmation' => now(),
            ]);

            $creneau = $offre->creneau;

            // L’inscription directe ouvre aussi une conversation avec l’association.
            Conversation::create([
                'adh_idadhesionmembre' => $mission->idadhesionmembre,
                'idbenevole' => $benevole->idbenevole,
                'idassociation' => $mission->idassociation,
                'idengagement' => $engagement->idengagement,
                'date_ouverture' => now(),
                'archivee' => false,
            ]);

            return null;
        });

        if ($erreur) {
            return $this->retour($mission, $request)->withErrors(['engagement' => $erreur]);
        }

        $this->confirmerInscription($request->user(), $mission, $creneau);

        return $this->retour($mission, $request)->with('status', 'Votre inscription est confirmée. Merci pour votre engagement !');
    }

    /**
     * US : se porter volontaire pour une mission en écrivant à l'association.
     * Crée une CONVERSATION, son premier MESSAGE, un ENGAGEMENT et sa CANDIDATURE.
     */
    public function candidater(Request $request, Mission $mission): RedirectResponse
    {
        $donnees = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'lieu' => ['nullable', 'integer', 'min:1'],
            'offre' => ['nullable', 'integer', 'min:1'],
        ], [
            'message.required' => 'Écrivez un message à l’association pour proposer votre aide.',
            'message.max' => 'Votre message ne doit pas dépasser 2000 caractères.',
        ]);

        $benevole = $this->benevoleActif($request);
        abort_unless($mission->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE', 404);

        if ($mission->inscriptiondirecte) {
            return $this->retour($mission, $request)->withErrors([
                'engagement' => 'Cette mission fonctionne par inscription sur un créneau.',
            ]);
        }

        $compte = $request->user();

        $idConversation = null;
        $erreur = DB::transaction(function () use ($donnees, $mission, $benevole, $compte, $request, &$idConversation) {
            $offres = OffreMission::duCalendrier($mission)->with('creneau')
                ->when(isset($donnees['offre']), fn ($q) => $q->whereKey($donnees['offre']))
                ->when($mission->modalitepresence === 'PRESENTIEL' && isset($donnees['lieu']), fn ($q) => $q->where('idlieu', $donnees['lieu']))
                ->orderBy('idoffremission')->limit(2)->lockForUpdate()->get();

            if ($offres->isEmpty()) {
                return 'Aucune offre ne correspond à ce lieu et à ce créneau pour cette mission.';
            }
            if ($offres->count() !== 1) {
                return 'Choisissez un lieu et, pour une mission ponctuelle, un créneau avant de proposer votre aide.';
            }
            $offre = $offres->first();
            if ($offre->creneau?->fin_creneau->isPast()) {
                return 'Ce créneau est terminé.';
            }
            $request->merge(['lieu' => $mission->modalitepresence === 'PRESENTIEL' ? $offre->idlieu : null]);

            $dejaCandidat = Engagement::where('idbenevole', $benevole->idbenevole)
                ->where('idoffremission', $offre->idoffremission)
                ->whereHas('candidature', fn ($q) => $q->whereNotIn('statut', self::STATUTS_CANDIDATURE_CLOS))
                ->exists();

            if ($dejaCandidat) {
                return 'Vous avez déjà proposé votre aide pour cette offre.';
            }

            $conversation = Conversation::create([
                'adh_idadhesionmembre' => $mission->idadhesionmembre,
                'idbenevole' => $benevole->idbenevole,
                'idassociation' => $mission->idassociation,
                'date_ouverture' => now(),
                'archivee' => false,
            ]);

            $engagement = Engagement::create([
                'idbenevole' => $benevole->idbenevole,
                'idoffremission' => $offre->idoffremission,
                'date_creation' => now(),
            ]);

            Candidature::create([
                'idengagement' => $engagement->idengagement,
                'idconversation' => $conversation->idconversation,
                'statut' => 'EN_COURS',
                'etat_instruction' => 'A_VERIFIER',
                // Mission sensible : pas de transmission à l’association avant instruction (sujet III.2).
                'date_transmise' => $mission->sensible ? null : now(),
                'message_initial' => $donnees['message'],
            ]);

            Message::create([
                'idcompte' => $compte->idcompte,
                'idconversation' => $conversation->idconversation,
                'contenue' => $donnees['message'],
                'date_envoye' => now(),
            ]);

            $idConversation = $conversation->idconversation;

            return null;
        });

        if ($erreur) {
            return $this->retour($mission, $request)->withErrors(['engagement' => $erreur])->withInput();
        }

        // Mission non sensible : transmise directement à l’association (messagerie + mail).
        // Une candidature sensible en instruction ne notifie pas l’association.
        if (! $mission->sensible) {
            DB::afterCommit(fn () => $this->notifierCandidature($mission, $benevole, $idConversation, $donnees['message']));
        }

        return $this->retour($mission, $request)->with('status', $mission->sensible
            ? 'Votre candidature est enregistrée. Elle doit être examinée avant sa transmission à l’association.'
            : 'Votre message a été transmis à l’association. Elle vous répondra bientôt.');
    }

    private function notifierCandidature(Mission $mission, Benevole $benevole, ?int $idConversation, string $message): void
    {
        if (! $idConversation) {
            return;
        }
        try {
            $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                    ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                ->pluck('idcompte');
            $nomBenevole = trim(($benevole->compte?->prenom ?? '').' '.($benevole->compte?->nom ?? '')) ?: 'Un bénévole';
            $extrait = \Illuminate\Support\Str::limit($message, 200);
            foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                try {
                    $destinataire->notify(new CandidatureRecue($mission->idassociation, $idConversation, $mission->titre, $nomBenevole, $extrait));
                } catch (Throwable $e) {
                    Log::warning('Notification de candidature non envoyée ; la messagerie reste disponible.', ['conversation' => $idConversation, 'compte' => $destinataire->idcompte]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Notification de candidature indisponible ; la candidature reste en messagerie.', ['mission' => $mission->idmission]);
        }
    }

    /** Sujet p. 9 : le bénévole reçoit un mail de confirmation après son inscription à un créneau. */
    private function confirmerInscription(Compte $compte, Mission $mission, Creneau $creneau): void
    {
        try {
            $compte->notify(new \App\Notifications\AlerteEngagement('Votre inscription est confirmée — Benevolt',
                'Vous êtes inscrit(e) à la mission « '.$mission->titre.' » le '.$creneau->debut_creneau->format('d/m/Y')
                .' de '.$creneau->debut_creneau->format('H\hi').' à '.$creneau->fin_creneau->format('H\hi')
                .'. Vous pouvez vous désinscrire jusqu’à la veille.',
                route('benevole.engagements')));
        } catch (Throwable $e) {
            Log::warning('Confirmation d’inscription non envoyée ; l’inscription reste enregistrée.', ['mission' => $mission->idmission]);
        }
    }

    private function benevoleActif(Request $request): Benevole
    {
        $compte = $request->user();
        abort_unless($compte && $compte->peutAcceder('benevole'), 403, 'Seul un bénévole connecté peut s’engager sur une mission.');

        return $compte->benevole;
    }

    private function retour(Mission $mission, Request $request): RedirectResponse
    {
        $parametres = ['mission' => $mission->idmission];
        if ($request->filled('lieu')) {
            $lieu = $request->integer('lieu');
            if ($mission->modalitepresence === 'PRESENTIEL' && $mission->offres()->where('idlieu', $lieu)->exists()) {
                $parametres['lieu'] = $lieu;
            }
        }

        return redirect(route('missions.show', $parametres).'#engagement');
    }
}
