<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\EvenementEngagement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SuiviEngagementsAssociationController extends Controller
{
    public function __invoke(Request $request, Association $association)
    {
        abort_unless($association->statutverification === 'VERIFIEE', 403);
        $adhesions = AdhesionMembre::where('idcompte', $request->user()->idcompte)->where('idassociation', $association->idassociation)
            ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR', 'REFERENT'])->get();
        abort_if($adhesions->isEmpty(), 403);
        abort_unless(Schema::hasTable('evenement_engagement'), 503, 'Le suivi des engagements est en cours de mise à jour.');
        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        $evenements = EvenementEngagement::where('idassociation', $association->idassociation)->where('visible_association', true)
            ->when(! $administrateur, fn ($q) => $q->whereHas('engagement.offre.mission', fn ($m) => $m->whereIn('idadhesionmembre', $adhesions->pluck('idadhesionmembre'))))
            ->with('acteur:idcompte,prenom,nom', 'engagement.offre.mission', 'engagement.offre.lieu', 'engagement.offre.creneau')
            ->orderByDesc('creele')->orderByDesc('id')->paginate(12);

        return view('associations.suivi-engagements', compact('association', 'evenements'));
    }
}
