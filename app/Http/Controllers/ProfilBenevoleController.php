<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfilBenevoleRequest;
use App\Models\Benevole;
use App\Models\Disponibilite;
use App\Models\Domaine;
use App\Models\TypeActivite;
use App\Services\EnregistrerProfilBenevole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilBenevoleController extends Controller
{
    public function edit(Request $request): View
    {
        $benevole = $request->user()->benevole()->with(['lieu', 'domainesPreferes', 'activitesPreferees', 'disponibilites'])->firstOrFail();

        return view('benevole.profil', [
            'compte' => $request->user(),
            'benevole' => $benevole,
            'domaines' => Domaine::orderBy('libelle')->get(),
            'activites' => TypeActivite::orderBy('libelle')->get(),
            'jours' => Disponibilite::JOURS,
            'periodes' => Disponibilite::PERIODES,
            'photoDisponible' => $benevole->cheminPhoto() && Storage::disk('local')->exists($benevole->cheminPhoto()),
        ]);
    }

    public function update(ProfilBenevoleRequest $request, EnregistrerProfilBenevole $enregistrer): RedirectResponse
    {
        $enregistrer->handle($request->user()->benevole()->firstOrFail(), $request->validated(), $request->file('photo'));

        return redirect()->route('benevole.profile.edit')->with('status', 'Votre profil a bien été enregistré.');
    }

    public function photo(Request $request, Benevole $benevole): StreamedResponse
    {
        $compte = $request->user();
        $proprietaire = (int) $benevole->idcompte === (int) $compte->idcompte && $compte->peutAcceder('benevole');
        abort_unless($proprietaire || $compte->peutAcceder('association'), 403);
        $chemin = $benevole->cheminPhoto();
        abort_unless($chemin && Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->response($chemin, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
