<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Abonnement;
use App\Models\Association;
use App\Models\JournalAdministration;
use App\Models\Mission;
use App\Services\DroitsPublication;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AbonnementController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q' => ['nullable', 'string', 'max:150']]);
        $associations = Association::when($request->filled('q'), fn ($q) => $q->whereRaw('LOWER(nom) LIKE ?', ['%'.mb_strtolower(trim($request->query('q'))).'%']))
            ->orderBy('nom')->paginate(20)->withQueryString();
        $situations = $associations->mapWithKeys(fn ($a) => [$a->idassociation => app(DroitsPublication::class)->situation($a)]);

        return view('admin.abonnements.index', compact('associations', 'situations'));
    }

    public function show(Association $association, DroitsPublication $droits)
    {
        $situation = $droits->situation($association);
        $abonnements = $association->abonnements()->orderByDesc('idabonnement')->paginate(15);

        return view('admin.abonnements.show', compact('association', 'situation', 'abonnements'));
    }

    public function store(Request $request, Association $association)
    {
        $data = $request->validate([
            'codeformule' => ['required', Rule::in(array_keys(DroitsPublication::FORMULES)), 'exists:formule,codeformule'],
            'debut' => ['required', 'date', 'before_or_equal:today', 'after:'.today()->subYear()->toDateString()],
            'reconduction_automatic' => ['required', 'boolean'],
            'reglement_verifie' => ['accepted'], 'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($data, $association, $request) {
            $association = Association::lockForUpdate()->findOrFail($association->idassociation);
            $actives = $association->missions()->whereIn('statut', Mission::STATUTS_ACTIFS)->count();
            if ($actives > DroitsPublication::FORMULES[$data['codeformule']]) {
                throw ValidationException::withMessages(['codeformule' => 'Archivez d’abord des annonces : leur nombre dépasse le quota de la nouvelle formule.']);
            }
            if ($data['codeformule'] === 'DECOUVERTE'
                && $association->missions()->whereIn('statut', Mission::STATUTS_ACTIFS)->where('modalitepresence', 'PRESENTIEL')
                    ->whereHas('offres', fn ($q) => $q->where('idlieu', '<>', $association->idlieu))->exists()) {
                throw ValidationException::withMessages(['codeformule' => 'Des annonces actives sont localisées hors du siège. Archivez-les avant le passage en Découverte.']);
            }
            $association->abonnements()->where('statut', 'ACTIF')->update(['statut' => 'REMPLACE']);
            $abonnement = Abonnement::create([
                'idassociation' => $association->idassociation, 'codeformule' => $data['codeformule'],
                'debut' => $data['debut'], 'fin' => Carbon::parse($data['debut'])->addYearNoOverflow()->subDay()->toDateString(),
                'statut' => 'ACTIF', 'reconduction_automatic' => $data['reconduction_automatic'],
            ]);
            JournalAdministration::noter($request->user(), 'ABONNEMENT_ENREGISTRE', 'abonnement', $abonnement->idabonnement,
                $data['codeformule'].' : '.$data['motif']);
        });

        return back()->with('status', 'Abonnement annuel enregistré après votre contrôle comptable. Aucun paiement n’a été déclenché.');
    }
}
