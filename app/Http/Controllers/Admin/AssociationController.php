<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Association;
use App\Models\Compte;
use App\Models\Domaine;
use App\Models\JournalAdministration;
use App\Models\ValidationCompte;
use App\Services\DroitsPublication;
use App\Services\ValidationInscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssociationController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:150'], 'statut' => ['nullable', Rule::in(['EN_ATTENTE', 'VERIFIEE', 'REFUSEE', 'SUSPENDUE'])]]);
        $associations = Association::with('domaine', 'lieu')
            ->when($request->filled('q'), function ($q) use ($data) {
                $mot = '%'.mb_strtolower(trim($data['q'])).'%';
                $q->where(fn ($q) => $q->whereRaw('LOWER(nom) LIKE ?', [$mot])->orWhereRaw('LOWER(numerornaousiren) LIKE ?', [$mot]));
            })
            ->when($request->filled('statut'), fn ($q) => $q->where('statutverification', $data['statut']))
            ->orderBy('nom')->paginate(20)->withQueryString();

        return view('admin.associations.index', compact('associations'));
    }

    public function show(Association $association, DroitsPublication $droits)
    {
        $association->load('lieu', 'domaine', 'membres.compte');
        $validations = ValidationCompte::where('idassociation', $association->idassociation)->where('statut', 'EN_ATTENTE')->get();
        $missions = $association->missions()->orderByDesc('idmission')->paginate(10);
        $domaines = Domaine::orderBy('libelle')->get();
        $situation = $droits->situation($association);

        return view('admin.associations.show', compact('association', 'validations', 'missions', 'domaines', 'situation'));
    }

    public function validation(Request $request, Association $association, Compte $compte, ValidationInscriptions $service)
    {
        abort_unless($compte->validation?->idassociation === $association->idassociation && $compte->validation->espace === 'association', 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['APPROUVEE', 'REFUSEE'])],
            'registre_verifie' => ['required_if:decision,APPROUVEE', 'accepted_if:decision,APPROUVEE'],
            'motif' => ['nullable', 'string', 'max:1000', 'required_if:decision,REFUSEE'],
        ]);
        $service->decider($request->user(), $compte, $data['decision'], $data['motif'] ?? null);

        return back()->with('status', 'Inscription de l’association traitée.');
    }

    public function verification(Request $request, Association $association)
    {
        $data = $request->validate([
            'statutverification' => ['required', Rule::in(['VERIFIEE', 'REFUSEE', 'SUSPENDUE'])],
            'registre_verifie' => ['required_if:statutverification,VERIFIEE', 'accepted_if:statutverification,VERIFIEE'],
            'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $association, $data) {
            $association = Association::lockForUpdate()->findOrFail($association->idassociation);
            if (ValidationCompte::where('idassociation', $association->idassociation)->where('statut', 'EN_ATTENTE')->exists()) {
                throw ValidationException::withMessages(['statutverification' => 'Traitez d’abord l’inscription en attente ci-dessus.']);
            }
            $association->update([
                'statutverification' => $data['statutverification'], 'dateverification' => now(),
                'idadministrateur' => $request->user()->administrateur->idadministrateur,
            ]);
            JournalAdministration::noter($request->user(), 'ASSOCIATION_'.$data['statutverification'], 'association', $association->idassociation, $data['motif']);
        });

        return back()->with('status', 'Vérification mise à jour. Les annonces d’une structure non vérifiée ne sont plus visibles publiquement.');
    }

    public function update(Request $request, Association $association)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'], 'codedomaine' => ['required', 'exists:domaine,codedomaine'],
            'telephone' => ['nullable', 'regex:/^0[1-9][0-9]{8}$/'],
            'emailcontact' => ['nullable', 'email', 'max:254'],
            'siteweb' => ['nullable', 'url:http,https', 'max:2000'],
            'presentation' => ['nullable', 'string', 'max:5000'], 'accueilformation' => ['nullable', 'string', 'max:3000'],
            'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($association, $request, $data) {
            $association->update(collect($data)->except('motif')->all());
            JournalAdministration::noter($request->user(), 'PROFIL_ASSOCIATION_MODIFIE', 'association', $association->idassociation, $data['motif']);
        });

        return back()->with('status', 'Profil de la structure mis à jour.');
    }
}
