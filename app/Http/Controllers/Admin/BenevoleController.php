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
            'statut' => ['nullable', Rule::in(array_keys(Compte::STATUTS))],
            'validation' => ['nullable', Rule::in(['EN_ATTENTE', 'APPROUVEE', 'REFUSEE', 'NON_REQUISE'])],
        ]);
        $comptes = Compte::nonSupprimes()->whereHas('benevole')->with('validation')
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
        abort_if($compte->estSupprime(), 404);
        abort_unless($compte->benevole()->exists(), 404);
        $compte->load('validation', 'benevole.lieu');

        return view('admin.benevoles.show', compact('compte'));
    }

    public function validation(Request $request, Compte $compte, ValidationInscriptions $service)
    {
        abort_if($compte->estSupprime(), 404);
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
        abort_if($compte->estSupprime(), 404);
        abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
        $data = $request->validate([
            'statut' => ['required', Rule::in(array_keys(Compte::STATUTS))],
            'motif' => ['required', 'string', 'max:1000'],
            'activer_sans_confirmation_email' => ['sometimes', 'accepted'],
        ]);
        DB::transaction(function () use ($request, $compte, $data) {
            abort_unless($request->user()->peutAdministrer('benevoles'), 403);
            $compte = Compte::lockForUpdate()->findOrFail($compte->idcompte);
            abort_if($compte->estSupprime(), 404);
            abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
            $validation = $compte->validation()->lockForUpdate()->first();
            abort_if($validation && $validation->espace !== 'benevole', 403);
            $activationSansEmail = $data['statut'] === 'ACTIF' && ! $compte->emailvalide;
            if ($activationSansEmail && ! $request->boolean('activer_sans_confirmation_email')) {
                throw ValidationException::withMessages(['activer_sans_confirmation_email' => 'Pour activer ce compte sans e-mail confirmé, cochez l’autorisation d’activation manuelle.']);
            }
            if ($compte->statut === $data['statut']) {
                return;
            }

            // Une remise en attente rouvre le contrôle ; une activation vaut approbation explicite.
            $decision = match ($data['statut']) {
                'ACTIF' => 'APPROUVEE', 'EN_ATTENTE' => 'EN_ATTENTE', 'REFUSE' => 'REFUSEE',
                default => null,
            };
            if ($decision && (! $validation || $validation->statut !== $decision)) {
                $compte->validation()->updateOrCreate(['idcompte' => $compte->idcompte], [
                    'espace' => 'benevole', 'statut' => $decision,
                    'demandele' => $decision === 'EN_ATTENTE' ? now() : ($validation?->demandele ?? now()),
                    'traiteele' => $decision === 'EN_ATTENTE' ? null : now(),
                    'idadministrateur' => $decision === 'EN_ATTENTE' ? null : $request->user()->administrateur->idadministrateur,
                    'motif' => $data['motif'],
                ]);
            }
            $compte->update(['statut' => $data['statut']]);
            JournalAdministration::noter($request->user(), 'COMPTE_'.$data['statut'], 'compte', $compte->idcompte, $data['motif']);
            if ($activationSansEmail) {
                JournalAdministration::noter($request->user(), 'ACTIVATION_MANUELLE_SANS_EMAIL', 'compte', $compte->idcompte, $data['motif']);
            }
            NotifierDecision::apresValidation($compte, 'Statut de votre compte Benevolt',
                'Votre compte est maintenant '.mb_strtolower(Compte::STATUTS[$data['statut']]).'. Motif : '.$data['motif']);
        });

        return back()->with('status', 'Statut du compte mis à jour.');
    }

    public function update(Request $request, Compte $compte)
    {
        abort_if($compte->estSupprime(), 404);
        abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'], 'prenom' => ['required', 'string', 'max:150'],
            'telephone' => ['nullable', 'regex:/^0[1-9][0-9]{8}$/'],
            'presentation' => ['nullable', 'string', 'max:3000'], 'motivation' => ['nullable', 'string', 'max:3000'],
            'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($compte, $data, $request) {
            $compte = Compte::lockForUpdate()->findOrFail($compte->idcompte);
            abort_if($compte->estSupprime(), 404);
            $compte->update(['nom' => trim($data['nom']), 'prenom' => trim($data['prenom'])]);
            $compte->benevole->update(collect($data)->only(['telephone', 'presentation', 'motivation'])->all());
            JournalAdministration::noter($request->user(), 'PROFIL_BENEVOLE_MODIFIE', 'compte', $compte->idcompte, $data['motif']);
        });

        return back()->with('status', 'Profil mis à jour.');
    }

    public function destroy(Request $request, Compte $compte)
    {
        $data = $request->validate([
            'motif_suppression' => ['required', 'string', 'max:1000'],
            'confirmer_suppression' => ['required', 'accepted'],
        ]);
        DB::transaction(function () use ($request, $compte, $data) {
            abort_unless($request->user()->peutAdministrer('benevoles'), 403);
            $compte = Compte::lockForUpdate()->findOrFail($compte->idcompte);
            abort_if($compte->estSupprime(), 404);
            abort_unless($compte->benevole()->exists() && ! $compte->administrateur()->exists(), 403);
            abort_if($request->user()->idcompte === $compte->idcompte, 403);
            if (DB::table('adhesion_membre')->where('idcompte', $compte->idcompte)->exists()
                || ($compte->validation && $compte->validation->espace !== 'benevole')) {
                throw ValidationException::withMessages(['confirmer_suppression' => 'Ce compte est aussi lié à une association. Sa suppression doit être traitée avec le service Diffusion pour préserver les accès de la structure.']);
            }

            $compte->update(['statut' => Compte::STATUT_SUPPRIME, 'motdepassehache' => null]);
            $compte->benevole->update(['diponible' => false]);
            JournalAdministration::noter($request->user(), 'COMPTE_SUPPRIME', 'compte', $compte->idcompte, $data['motif_suppression']);
        });

        return redirect()->route('admin.benevoles.index')->with('status', 'Compte supprimé de la liste et accès désactivé. L’historique métier est conservé.');
    }
}
