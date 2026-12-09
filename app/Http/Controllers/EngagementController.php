<?php

namespace App\Http\Controllers;

use App\Models\Benevole;
use App\Models\Candidature;
use App\Models\Conversation;
use App\Models\Engagement;
use App\Models\Inscription;
use App\Models\Message;
use App\Models\Mission;
use App\Models\OffreMission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        ], [
            'offre.required' => 'Veuillez choisir un créneau.',
            'offre.integer' => 'Créneau invalide.',
        ]);

        $benevole = $this->benevoleActif($request);
        abort_unless($mission->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE', 404);

        if (! $mission->inscriptiondirecte) {
            return $this->retour($mission, $request)->withErrors([
                'engagement' => 'Cette mission ne propose pas d’inscription directe : écrivez à l’association pour proposer votre aide.',
            ]);
        }

        $erreur = DB::transaction(function () use ($donnees, $mission, $benevole) {
            // Verrou sur l'offre : deux inscriptions simultanées ne peuvent pas dépasser la capacité.
            $offre = OffreMission::with('creneau')
                ->where('idoffremission', $donnees['offre'])
                ->where('idmission', $mission->idmission)
                ->lockForUpdate()
                ->first();

            if (! $offre || ! $offre->creneau) {
                return 'Ce créneau n’existe pas pour cette mission.';
            }

            if ($offre->creneau->fin_creneau->isPast()) {
                return 'Ce créneau est terminé.';
            }

            $actifs = Engagement::where('idoffremission', $offre->idoffremission)
                ->whereHas('inscription', fn ($q) => $q->where('statut', self::STATUT_INSCRIPTION_ACTIVE));

            if ((clone $actifs)->where('idbenevole', $benevole->idbenevole)->exists()) {
                return 'Vous êtes déjà inscrit(e) sur ce créneau.';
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

            return null;
        });

        if ($erreur) {
            return $this->retour($mission, $request)->withErrors(['engagement' => $erreur]);
        }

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

        $erreur = DB::transaction(function () use ($donnees, $mission, $benevole, $compte) {
            $offre = OffreMission::where('idmission', $mission->idmission)
                ->orderBy('idoffremission')
                ->lockForUpdate()
                ->first();

            if (! $offre) {
                return 'Cette mission n’accepte pas encore de candidatures.';
            }

            $dejaCandidat = Engagement::where('idbenevole', $benevole->idbenevole)
                ->whereHas('offre', fn ($q) => $q->where('idmission', $mission->idmission))
                ->whereHas('candidature', fn ($q) => $q->whereNotIn('statut', self::STATUTS_CANDIDATURE_CLOS))
                ->exists();

            if ($dejaCandidat) {
                return 'Vous avez déjà proposé votre aide pour cette mission.';
            }

            $conversation = Conversation::create([
                'adh_idadhesionmembre' => $mission->idadhesionmembre,
                'idbenevole' => $benevole->idbenevole,
                'idassociation' => $mission->idassociation,
                'date_ouverture' => now(),
                'archivee' => false,
                'archivee2' => false,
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
                'date_transmise' => now(),
                'message_initial' => $donnees['message'],
            ]);

            Message::create([
                'idcompte' => $compte->idcompte,
                'idconversation' => $conversation->idconversation,
                'contenue' => $donnees['message'],
                'date_envoye' => now(),
            ]);

            return null;
        });

        if ($erreur) {
            return $this->retour($mission, $request)->withErrors(['engagement' => $erreur])->withInput();
        }

        return $this->retour($mission, $request)->with('status', 'Votre message a été transmis à l’association. Elle vous répondra bientôt.');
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
            $parametres['lieu'] = $request->integer('lieu');
        }

        return redirect(route('missions.show', $parametres).'#engagement');
    }
}
