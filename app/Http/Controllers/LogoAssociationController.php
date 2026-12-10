<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class LogoAssociationController extends Controller
{
    public function update(Request $request, Association $association)
    {
        $compte = $request->user();
        abort_unless(AdhesionMembre::where('idcompte', $compte->idcompte)->where('idassociation', $association->idassociation)
            ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])->exists(), 403);
        if ($association->statutverification !== 'VERIFIEE') {
            return redirect()->route('association.attente');
        }
        $request->validate(['logo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048']]);
        $chemin = $request->file('logo')->store('logos', 'public');
        abort_unless($chemin, 500, 'Le logo n’a pas pu être enregistré.');
        try {
            $ancien = DB::transaction(function () use ($association, $compte, $chemin) {
                $association = Association::lockForUpdate()->findOrFail($association->idassociation);
                abort_unless($compte->fresh()->peutAcceder('association') && $association->statutverification === 'VERIFIEE', 403);
                abort_unless(AdhesionMembre::where('idcompte', $compte->idcompte)->where('idassociation', $association->idassociation)
                    ->where('actif', true)->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])->lockForUpdate()->first(), 403);
                $logo = $association->logo()->first();
                $ancien = $logo?->ressource;
                if ($logo) {
                    $logo->update(['ressource' => $chemin]);
                } else {
                    $association->logo()->create(['type' => 'LOGO', 'ressource' => $chemin, 'accordgalerie' => false]);
                }

                return $ancien;
            });
        } catch (Throwable $erreur) {
            Storage::disk('public')->delete($chemin);
            throw $erreur;
        }
        if ($ancien && str_starts_with($ancien, 'logos/')) {
            try {
                if (! \App\Models\MediaAssociation::where('ressource', $ancien)->exists()) {
                    Storage::disk('public')->delete($ancien);
                }
            } catch (Throwable $erreur) {
                Log::warning('Ancien logo non nettoyé.', ['idassociation' => $association->idassociation]);
            }
        }

        return redirect()->route('association.dashboard')->with('status', 'Le logo de votre association a été mis à jour.');
    }
}
