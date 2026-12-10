<?php

namespace App\Http\Controllers;

use App\Models\Engagement;
use App\Services\RetraitEngagement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EngagementsBenevoleController extends Controller
{
    public function index(Request $request)
    {
        $engagements = Engagement::where('idbenevole', $request->user()->benevole->idbenevole)
            ->where(fn ($q) => $q->whereHas('inscription')->orWhereHas('candidature'))
            ->with('offre.mission.association', 'offre.lieu', 'offre.creneau', 'inscription', 'candidature.conversation', 'participation')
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
        abort_unless((int) $engagement->idbenevole === (int) $request->user()->benevole->idbenevole, 404);
        $engagement->load('candidature.conversation', 'participation', 'offre.mission');
        $conversation = $engagement->candidature?->conversation;
        abort_unless($conversation && (int) $conversation->idbenevole === (int) $engagement->idbenevole
            && (int) $conversation->idassociation === (int) $engagement->offre?->mission?->idassociation, 404);
        $messages = $conversation->messages()->with('auteur:idcompte,prenom,nom')->orderBy('date_envoye')->orderBy('idmessage')->paginate(20);

        return view('benevole.conversation', compact('engagement', 'conversation', 'messages'));
    }
}
