<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Candidature;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class MisesEnRelationController extends Controller
{
    /**
     * Messagerie de l’Espace Asso : candidatures reçues pour les missions de l’association.
     * Le référent ne voit que les annonces dont il est le référent.
     */
    public function index(Request $request, Association $association)
    {
        $adhesions = $this->adhesionsAutorisees($request, $association);
        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));

        $candidatures = Candidature::whereHas('engagement.offre.mission', fn ($m) => $m->where('idassociation', $association->idassociation))
            ->when(! $administrateur, fn ($q) => $q->whereHas('engagement.offre.mission',
                fn ($m) => $m->whereIn('idadhesionmembre', $adhesions->pluck('idadhesionmembre'))))
            ->with('conversation.benevole.compte', 'engagement.offre.mission', 'engagement.offre.lieu', 'engagement.offre.creneau', 'engagement.participation')
            ->get()
            ->filter(fn (Candidature $c) => $c->estTransmise())
            ->sortByDesc(fn (Candidature $c) => $c->conversation?->date_ouverture ?? $c->date_transmise)
            ->values();

        return view('associations.mises-en-relation', [
            'association' => $association,
            'candidatures' => $this->paginer($candidatures, $request),
        ]);
    }

    /** Lecture d’une conversation (les réponses sont un autre parcours). */
    public function show(Request $request, Association $association, Conversation $conversation)
    {
        $adhesions = $this->adhesionsAutorisees($request, $association);
        abort_unless((int) $conversation->idassociation === (int) $association->idassociation, 404);

        $candidature = $conversation->candidature()
            ->with('engagement.offre.mission', 'engagement.offre.lieu', 'engagement.offre.creneau', 'engagement.participation')
            ->first();
        abort_unless($candidature, 404);

        $mission = $candidature->engagement?->offre?->mission;
        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        if (! $administrateur) {
            abort_unless($mission && in_array((int) $mission->idadhesionmembre, $adhesions->pluck('idadhesionmembre')->map(fn ($v) => (int) $v)->all(), true), 404);
        }
        abort_unless($candidature->estTransmise(), 404);

        $messages = $conversation->messages()->with('auteur:idcompte,prenom,nom')
            ->orderBy('date_envoye')->orderBy('idmessage')->paginate(20);

        return view('associations.conversation', [
            'association' => $association,
            'conversation' => $conversation,
            'candidature' => $candidature,
            'messages' => $messages,
        ]);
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
