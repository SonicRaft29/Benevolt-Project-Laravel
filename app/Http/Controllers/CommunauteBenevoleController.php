<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Benevole;
use App\Models\Disponibilite;
use App\Models\Domaine;
use App\Models\Mission;
use App\Models\TypeActivite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CommunauteBenevoleController extends Controller
{
    private function autoriser(Request $request, Association $association): void
    {
        abort_unless($request->user()->peutAcceder('association') && $association->statutverification === 'VERIFIEE'
            && AdhesionMembre::where('idassociation', $association->idassociation)->where('idcompte', $request->user()->idcompte)
                ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR', 'REFERENT'])->exists(), 403);
    }

    private function profils()
    {
        // Ne pas charger les coordonnées privées dans les vues de la communauté.
        return Benevole::visiblesAuxAssociations()->select(['idbenevole', 'idcompte', 'idlieu', 'photo', 'presentation', 'motivation'])
            ->with(['compte:idcompte,prenom,nom,creele', 'lieu:idlieu,ville,codepostal', 'domaines', 'activites', 'disponibilites']);
    }

    public function index(Request $request, Association $association)
    {
        $this->autoriser($request, $association);
        $filtres = $request->validate([
            'ville' => ['nullable', 'string', 'max:255'],
            'domaine' => ['nullable', 'string', Rule::exists('domaine', 'codedomaine')],
            'activite' => ['nullable', 'string', Rule::exists('type_activite', 'codeactivite')],
            'periode' => ['nullable', Rule::in(array_keys(Disponibilite::PERIODES))],
            'jours' => ['nullable', Rule::in(array_keys(Disponibilite::JOURS))],
            'mission' => ['nullable', 'integer'],
        ]);
        $query = $this->profils();
        $mission = null;
        if ($request->filled('mission')) {
            $mission = Mission::with('activites', 'offres.lieu', 'association.lieu')
                ->where('idassociation', $association->idassociation)->findOrFail($filtres['mission']);
            $codes = $mission->activites->pluck('codeactivite');
            $query->whereHas('activites', fn ($q) => $q->whereIn('type_activite.codeactivite', $codes));
            if ($mission->modalitepresence !== 'DISTANCE') {
                $villes = $mission->offres->pluck('lieu.ville')->filter()->map(fn ($v) => mb_strtolower(trim($v)))->unique()->all();
                if (! $villes && $association->lieu?->ville) {
                    $villes = [mb_strtolower(trim($association->lieu->ville))];
                }
                $query->whereHas('lieu', fn ($q) => $q->whereIn(DB::raw('LOWER(TRIM(ville))'), $villes));
            }
        }
        if ($request->filled('ville')) {
            $ville = trim($filtres['ville']);
            $query->whereHas('lieu', fn ($q) => $q->where(fn ($q) => $q->whereRaw('LOWER(ville) = ?', [mb_strtolower($ville)])->orWhere('codepostal', $ville)));
        }
        if ($request->filled('domaine')) {
            $query->whereHas('domaines', fn ($q) => $q->where('domaine.codedomaine', $filtres['domaine']));
        }
        if ($request->filled('activite')) {
            $query->whereHas('activites', fn ($q) => $q->where('type_activite.codeactivite', $filtres['activite']));
        }
        if ($request->filled('periode') || $request->filled('jours')) {
            $query->whereHas('disponibilites', function ($q) use ($request, $filtres) {
                if ($request->filled('periode')) {
                    $q->where('periode', $filtres['periode']);
                }
                if ($request->filled('jours')) {
                    $q->where('jours', $filtres['jours']);
                }
            });
        }

        return view('associations.communaute.index', [
            'association' => $association, 'mission' => $mission,
            'benevoles' => $query->orderByDesc('idbenevole')->paginate(12)->withQueryString(),
            'domaines' => Domaine::orderBy('libelle')->get(), 'activites' => TypeActivite::orderBy('libelle')->get(),
            'periodes' => Disponibilite::PERIODES, 'jours' => Disponibilite::JOURS,
        ]);
    }

    public function show(Request $request, Association $association, Benevole $benevole)
    {
        $this->autoriser($request, $association);
        $profil = $this->profils()->findOrFail($benevole->idbenevole);

        return view('associations.communaute.show', ['association' => $association, 'profil' => $profil,
            'periodes' => Disponibilite::PERIODES, 'jours' => Disponibilite::JOURS]);
    }
}
