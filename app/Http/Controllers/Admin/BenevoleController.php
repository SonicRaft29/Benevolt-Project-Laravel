<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\JournalAdministration;
use App\Services\NotifierDecision;
use App\Services\ValidationInscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BenevoleController extends Controller
{
    public function index(Request $request)
    {
        $filtres = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'statut' => ['nullable', Rule::in(['ACTIF', 'EN_ATTENTE', 'SUSPENDU', 'REFUSE'])],
            'validation' => ['nullable', Rule::in(['EN_ATTENTE', 'APPROUVEE', 'REFUSEE', 'NON_REQUISE'])],
        ]);
        $comptes = Compte::whereHas('benevole')->with('validation')
            ->when($request->filled('q'), function ($q) use ($filtres) {
                $mot = '%'.mb_strtolower(trim($filtres['q'])).'%';
                $q->where(fn ($q) => $q->whereRaw('LOWER(nom) LIKE ?', [$mot])->orWhereRaw('LOWER(prenom) LIKE ?', [$mot])->orWhereRaw('LOWER(emailconnexion) LIKE ?', [$mot]));
            })
            ->when($request->filled('statut'), fn ($q) => $q->where('statut', $filtres['statut']))
            ->when($request->filled('validation'), fn ($q) => $q->whereHas('validation', fn ($v) => $v->where('statut', $filtres['validation'])))
            ->orderByDesc('idcompte')->paginate(20)->withQueryString();

        return view('admin.benevoles.index', compact('comptes'));
    }

    public function show(Compte $compte)
    {
        abort_unless($compte->benevole()->exists(), 404);
        $compte->load('validation', 'benevole.lieu');

        return view('admin.benevoles.show', compact('compte'));
    }

    public function validation(Request $request, Compte $compte, ValidationInscriptions $service)
    {
        abort_unless($compte->benevole()->exists(), 404);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['APPROUVEE', 'REFUSEE'])],
            'motif' => ['nullable', 'string', 'max:1000', 'required_if:decision,REFUSEE'],
        ]);
        abort_unless($compte->validation?->espace === 'benevole', 404);
        $service->decider($request->user(), $compte, $data['decision'], $data['motif'] ?? null);

        return back()->with('status', 'Décision enregistrée. La confirmation de l’e-mail reste nécessaire pour activer le compte bénévole.');
    }

    public function statut(Request $request, Compte $compte)
    {
        abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
        $data = $request->validate(['statut' => ['required', Rule::in(['ACTIF', 'SUSPENDU'])], 'motif' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($request, $compte, $data) {
            $compte = Compte::lockForUpdate()->findOrFail($compte->idcompte);
            if (! in_array($compte->statut, ['ACTIF', 'SUSPENDU'], true)
                || ($data['statut'] === 'ACTIF' && $compte->validation && (! in_array($compte->validation->statut, ['APPROUVEE', 'NON_REQUISE'], true) || ! $compte->emailvalide))) {
                throw ValidationException::withMessages(['statut' => 'Ce compte doit d’abord terminer sa procédure de validation.']);
            }
            $compte->update(['statut' => $data['statut']]);
            JournalAdministration::noter($request->user(), 'COMPTE_'.$data['statut'], 'compte', $compte->idcompte, $data['motif']);
            NotifierDecision::apresValidation($compte, 'Statut de votre compte Benevolt', $data['motif']);
        });

        return back()->with('status', 'Statut du compte mis à jour.');
    }

    public function update(Request $request, Compte $compte)
    {
        abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'], 'prenom' => ['required', 'string', 'max:150'],
            'telephone' => ['nullable', 'regex:/^0[1-9][0-9]{8}$/'],
            'presentation' => ['nullable', 'string', 'max:3000'], 'motivation' => ['nullable', 'string', 'max:3000'],
            'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($compte, $data, $request) {
            $compte->update(['nom' => trim($data['nom']), 'prenom' => trim($data['prenom'])]);
            $compte->benevole->update(collect($data)->only(['telephone', 'presentation', 'motivation'])->all());
            JournalAdministration::noter($request->user(), 'PROFIL_BENEVOLE_MODIFIE', 'compte', $compte->idcompte, $data['motif']);
        });

        return back()->with('status', 'Profil mis à jour.');
    }
}
