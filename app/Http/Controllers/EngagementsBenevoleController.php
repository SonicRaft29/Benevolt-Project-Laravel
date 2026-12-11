<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Compte;
use App\Models\Conversation;
use App\Models\Engagement;
use App\Models\Message;
use App\Notifications\NouveauMessage;
use App\Services\RetraitEngagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class EngagementsBenevoleController extends Controller
{
    public function index(Request $request)
    {
        $avecConversation = Schema::hasColumn('conversation', 'idengagement');
        $engagements = Engagement::where('idbenevole', $request->user()->benevole->idbenevole)
            ->where(fn ($q) => $q->whereHas('inscription')->orWhereHas('candidature'))
            ->with('offre.mission.association', 'offre.lieu', 'offre.creneau', 'inscription', 'candidature.conversation', 'participation')
            ->when($avecConversation, fn ($q) => $q->with('conversation'))
            ->orderByDesc('date_creation')->orderByDesc('idengagement')->paginate(12);

        return view('benevole.engagements', compact('engagements'));
    }

    public function desinscrire(Request $request, Engagement $engagement, RetraitEngagement $service)
    {
        return $this->retirer($request, $engagement, $service, 'DESINSCRIPTION');
    }

    public function retirerCandidature(Request $request, Engagement $engagement, RetraitEngagement $service)
    {
        return $this->retirer($request, $engagement, $service, 'RETRAIT_CANDIDATURE');
    }

    private function retirer(Request $request, Engagement $engagement, RetraitEngagement $service, string $type)
    {
        abort_unless((int) $engagement->idbenevole === (int) $request->user()->benevole->idbenevole, 404);
        $donnees = $request->validate(['confirmation' => ['accepted'], 'retour' => ['nullable', Rule::in(['mission', 'engagements'])]],
            ['confirmation.accepted' => 'Confirmez votre demande de retrait.']);
        $message = $service->executer($request->user(), $engagement->idengagement, $type);
        $engagement->load('offre.mission.association');
        $mission = $engagement->offre?->mission;
        if (($donnees['retour'] ?? null) === 'mission' && $mission?->statut === 'PUBLIEE'
            && $mission->association?->statutverification === 'VERIFIEE') {
            return redirect()->route('missions.show', ['mission' => $mission,
                'lieu' => $mission->modalitepresence === 'PRESENTIEL' ? $engagement->offre->idlieu : null])
                ->withFragment('localites')->with('status', $message);
        }

        return redirect()->route('benevole.engagements')->with('status', $message);
    }

    public function conversation(Request $request, Engagement $engagement)
    {
        $conversation = $this->conversationDe($request, $engagement);
        $engagement->load('participation', 'offre.mission', 'candidature');
        $messages = $conversation->messages()->with('auteur:idcompte,prenom,nom')->orderBy('date_envoye')->orderBy('idmessage')->paginate(20);

        return view('benevole.conversation', compact('engagement', 'conversation', 'messages'));
    }

    /** Envoi d’un message dans la conversation de son engagement (candidature ou inscription). */
    public function envoyer(Request $request, Engagement $engagement)
    {
        $donnees = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'message.required' => 'Écrivez un message avant d’envoyer.',
            'message.max' => 'Votre message ne doit pas dépasser 2000 caractères.',
        ]);
        $conversation = $this->conversationDe($request, $engagement);
        if ($conversation->archivee) {
            throw ValidationException::withMessages(['message' => 'Cette conversation est archivée : vous ne pouvez plus y écrire.']);
        }

        DB::transaction(function () use ($donnees, $request, $conversation, $engagement) {
            Message::create([
                'idcompte' => $request->user()->idcompte,
                'idconversation' => $conversation->idconversation,
                'contenue' => $donnees['message'],
                'date_envoye' => now(),
            ]);
            $candidature = $engagement->candidature()->first();
            if ($candidature && $candidature->date_premier_echange === null) {
                $candidature->update(['date_premier_echange' => now()]);
            }
        });

        $mission = $engagement->offre?->mission;
        DB::afterCommit(function () use ($engagement, $mission, $request, $donnees, $conversation) {
            try {
                $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                    ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                        ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                    ->pluck('idcompte');
                $auteur = trim($request->user()->prenom.' '.$request->user()->nom);
                foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                    try {
                        $destinataire->notify(new NouveauMessage($mission->titre, $auteur, Str::limit($donnees['message'], 200),
                            route('association.mises-en-relation.show', [$mission->idassociation, $conversation->idconversation])));
                    } catch (Throwable $e) {
                        Log::warning('Notification de message non envoyée ; la messagerie reste disponible.', ['conversation' => $conversation->idconversation]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Notification de message indisponible ; le message reste en messagerie.', ['engagement' => $engagement->idengagement]);
            }
        });

        return redirect()->route('benevole.engagements.conversation', $engagement)->with('status', 'Votre message a été envoyé à l’association.');
    }

    /** Sujet p. 10 : le bénévole peut archiver une conversation (ex. plus disponible) ; l’association est informée. */
    public function archiver(Request $request, Engagement $engagement)
    {
        $conversation = $this->conversationDe($request, $engagement);
        $engagement->load('offre.mission');
        $mission = $engagement->offre?->mission;
        if ($conversation->archivee) {
            return redirect()->route('benevole.engagements.conversation', $engagement)
                ->with('status', 'La conversation est déjà archivée.');
        }
        $motif = 'Conversation archivée par le bénévole (par exemple s’il n’est plus disponible).';
        DB::transaction(function () use ($conversation, $motif) {
            $conversation->update(['archivee' => true, 'motifarchivage' => $motif,
                'date_fermeture' => $conversation->date_fermeture ?? now(), 'motif_fermeture' => $conversation->motif_fermeture ?? $motif]);
        });
        DB::afterCommit(function () use ($engagement, $mission, $motif) {
            try {
                $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                    ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                        ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                    ->pluck('idcompte');
                foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                    try {
                        $destinataire->notify(new \App\Notifications\EngagementRetire($mission->idassociation, $mission->titre, $motif));
                    } catch (Throwable $e) {
                        Log::warning('Notification d’archivage non envoyée.', ['conversation' => $engagement->idengagement]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Notification d’archivage indisponible.', ['engagement' => $engagement->idengagement]);
            }
        });

        return redirect()->route('benevole.engagements.conversation', $engagement)
            ->with('status', 'Conversation archivée : l’association en a été informée. Les messages sont conservés.');
    }

    /** Sujet p. 24 : attestation de participation, disponible une fois la mission déclarée accomplie. */
    public function attestation(Request $request, Engagement $engagement)
    {
        abort_unless((int) $engagement->idbenevole === (int) $request->user()->benevole->idbenevole, 404);
        $engagement->load('offre.mission.association', 'offre.lieu', 'offre.creneau', 'participation', 'inscription', 'candidature');
        abort_unless($engagement->participation?->date_accomplie, 404);

        return view('benevole.attestation', compact('engagement'));
    }

    private function conversationDe(Request $request, Engagement $engagement): Conversation
    {
        abort_unless((int) $engagement->idbenevole === (int) $request->user()->benevole->idbenevole, 404);
        $engagement->load('candidature.conversation', 'offre.mission');
        $conversation = null;
        if (Schema::hasColumn('conversation', 'idengagement')) {
            $conversation = $engagement->conversation()->first();
        }
        $conversation ??= $engagement->candidature?->conversation;
        abort_unless($conversation && (int) $conversation->idbenevole === (int) $engagement->idbenevole
            && (int) $conversation->idassociation === (int) $engagement->offre?->mission?->idassociation, 404);

        return $conversation;
    }
}
