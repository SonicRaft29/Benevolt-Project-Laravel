<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Administrateur;
use App\Models\Compte;
use App\Models\JournalAdministration;
use App\Models\ParametrePlateforme;
use App\Services\CreerPersonnel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class PersonnelController extends Controller
{
    public function index()
    {
        $personnels = Administrateur::with('compte')->orderBy('service')->paginate(20);

        return view('admin.personnel', compact('personnels'));
    }

    public function store(Request $request, CreerPersonnel $service)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:150'], 'prenom' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254'],
            'service' => ['required', Rule::in(array_keys(Administrateur::SERVICES))],
            'password' => ['required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols(),
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('Le mot de passe ne doit pas dépasser 72 octets.');
                    }
                }],
        ]);
        $service->handle($data, $request->user());

        return back()->with('status', 'Accès personnel créé. Transmettez le mot de passe au collaborateur par un canal privé.');
    }

    public function statut(Request $request, Compte $compte)
    {
        abort_unless($compte->administrateur()->exists(), 404);
        abort_if($request->user()->idcompte === $compte->idcompte, 422, 'Vous ne pouvez pas désactiver votre propre accès.');
        $data = $request->validate(['statut' => ['required', Rule::in(['ACTIF', 'SUSPENDU'])], 'motif' => ['required', 'string', 'max:1000']]);
        DB::transaction(function () use ($compte, $request, $data) {
            ParametrePlateforme::lockForUpdate()->findOrFail(1);
            $compte = Compte::lockForUpdate()->findOrFail($compte->idcompte);
            if ($data['statut'] === 'SUSPENDU' && $compte->administrateur->autorise('personnel')) {
                $autres = Compte::where('statut', 'ACTIF')->where('idcompte', '<>', $compte->idcompte)
                    ->whereHas('administrateur', fn ($q) => $q->whereRaw('UPPER(TRIM(service)) = ?', ['ADMINISTRATION']))->exists();
                if (! $autres) {
                    throw ValidationException::withMessages(['statut' => 'Le dernier administrateur général actif doit être conservé.']);
                }
            }
            $compte->update(['statut' => $data['statut']]);
            JournalAdministration::noter($request->user(), 'PERSONNEL_'.$data['statut'], 'compte', $compte->idcompte, $data['motif']);
        });

        return back()->with('status', 'Accès personnel mis à jour.');
    }
}
