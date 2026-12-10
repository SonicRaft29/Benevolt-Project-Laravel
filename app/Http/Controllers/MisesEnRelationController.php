<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Conversation;
use App\Models\Message;
use App\Notifications\NouveauMessage;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MisesEnRelationController extends Controller
{
    /**
     * Messagerie de l’Espace Asso : candidatures reçues et conversations ouvertes par une inscription directe.
     * Le référent ne voit que les annonces dont il est le référent.
     */
    public function index(Request $request, Association $association)
    {
        abort_unless(Schema::hasColumn('conversation', 'idengagement'), 503, 'La messagerie est en cours de mise à jour. Réessayez après la migration.');
        $adhesions = $this->adhesionsAutorisees($request, $association);
        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        $idsAdhesions = $adhesions->pluck('idadhesionmembre')->map(fn ($v) => (int) $v)->all();

        $conversations = Conversation::where('idassociation', $association->idassociation)
            ->with('benevole.compte', 'candidature.engagement.offre.mission', 'engagement.offre.mission', 'engagement.offre.lieu', 'engagement.offre.creneau', 'engagement.inscription', 'engagement.participation')
            ->get()
            ->filter(function (Conversation $c) use ($administrateur, $idsAdhesions, $association) {
                $engagement = $c->candidature?->engagement ?? $c->engagement;
                $mission = $engagement?->offre?->mission;
                if (! $mission || (int) $mission->idassociation !== (int) $association->idassociation) {
                    return false;
                }
                if (! $administrateur && ! in_array((int) $mission->idadhesionmembre, $idsAdhesions, true)) {
                    return false;
                }
                // Une candidature sensible non transmise reste invisible.
                if ($c->candidature && ! $c->candidature->estTransmise()) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(fn (Conversation $c) => $c->date_ouverture)
            ->values();

        return view('associations.mises-en-relation', [
            'association' => $association,
            'conversations' => $this->paginer($conversations, $request),
        ]);
    }

    /** Lecture d’une conversation (candidature ou inscription directe). */
    public function show(Request $request, Association $association, Conversation $conversation)
    {
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        $messages = $conversation->messages()->with('auteur:idcompte,prenom,nom')
            ->orderBy('date_envoye')->orderBy('idmessage')->paginate(20);

        return view('associations.conversation', [
            'association' => $association,
            'conversation' => $conversation,
            'engagement' => $engagement,
            'candidature' => $conversation->candidature,
            'messages' => $messages,
        ]);
    }

    /** Réponse de l’association dans la conversation. */
    public function envoyer(Request $request, Association $association, Conversation $conversation)
    {
        $donnees = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'message.required' => 'Écrivez un message avant d’envoyer.',
            'message.max' => 'Votre message ne doit pas dépasser 2000 caractères.',
        ]);
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        if ($conversation->archivee) {
            throw ValidationException::withMessages(['message' => 'Cette conversation est archivée : vous ne pouvez plus y écrire.']);
        }

        DB::transaction(function () use ($donnees, $request, $conversation) {
            Message::create([
                'idcompte' => $request->user()->idcompte,
                'idconversation' => $conversation->idconversation,
                'contenue' => $donnees['message'],
                'date_envoye' => now(),
            ]);
            $candidature = $conversation->candidature()->first();
            if ($candidature) {
                // III.2 : la réponse de l’association fait passer la candidature « en cours d’échange ».
                $candidature->update(array_filter([
                    'date_premier_echange' => $candidature->date_premier_echange ?? now(),
                    'statut' => $candidature->statut === 'EN_COURS' ? 'ACCEPTEE' : null,
                ], fn ($v) => $v !== null));
            }
        });

        $mission = $engagement?->offre?->mission;
        DB::afterCommit(function () use ($engagement, $mission, $request, $donnees, $conversation) {
            try {
                $benevole = $conversation->benevole()->with('compte')->first();
                $destinataire = $benevole?->compte;
                if ($destinataire && $destinataire->statut === 'ACTIF') {
                    $auteur = trim($request->user()->prenom.' '.$request->user()->nom);
                    try {
                        $destinataire->notify(new NouveauMessage($mission?->titre ?? 'Votre mission', $auteur, Str::limit($donnees['message'], 200),
                            route('benevole.engagements.conversation', $engagement->idengagement)));
                    } catch (Throwable $e) {
                        Log::warning('Notification de message non envoyée ; la messagerie reste disponible.', ['conversation' => $conversation->idconversation]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Notification de message indisponible ; le message reste en messagerie.', ['conversation' => $conversation->idconversation]);
            }
        });

        return redirect()->route('association.mises-en-relation.show', [$association, $conversation])
            ->with('status', 'Votre réponse a été envoyée au bénévole.');
    }

    /** Conversation autorisée : adhésion active, conversation de l’association, périmètre référent, candidature transmise. */
    private function engagementAutorise(Request $request, Association $association, Conversation $conversation): ?\App\Models\Engagement
    {
        $adhesions = $this->adhesionsAutorisees($request, $association);
        abort_unless((int) $conversation->idassociation === (int) $association->idassociation, 404);

        $candidature = $conversation->candidature()->with('engagement.offre.mission')->first();
        $engagement = $candidature?->engagement ?? $conversation->engagement()->with('offre.mission', 'offre.lieu', 'offre.creneau', 'inscription', 'participation')->first();
        abort_unless($engagement, 404);

        $mission = $engagement->offre?->mission;
        abort_unless($mission && (int) $mission->idassociation === (int) $association->idassociation, 404);

        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        if (! $administrateur) {
            $ids = $adhesions->pluck('idadhesionmembre')->map(fn ($v) => (int) $v)->all();
            abort_unless(in_array((int) $mission->idadhesionmembre, $ids, true), 404);
        }
        if ($candidature) {
            abort_unless($candidature->estTransmise(), 404);
        }

        return $engagement;
    }

    private function adhesionsAutorisees(Request $request, Association $association): Collection
    {
        abort_unless($association->statutverification === 'VERIFIEE', 403);
        $adhesions = AdhesionMembre::where('idcompte', $request->user()->idcompte)
            ->where('idassociation', $association->idassociation)
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR', 'REFERENT'])->get();
        abort_if($adhesions->isEmpty(), 403);

        return $adhesions;
    }

    private function paginer(Collection $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator($items->forPage($page, 12)->values(), $items->count(), 12, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }
}
