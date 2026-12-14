<?php

namespace App\Http\Controllers;

use App\Models\PreferenceNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PreferenceNotificationController extends Controller
{
    // Enregistre les préférences d'e-mails informatifs : une case cochée = e-mails activés.
    // Les cases non cochées ne sont pas soumises, donc absentes du tableau.
    public function update(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'preferences' => ['nullable', 'array'],
            'preferences.*' => ['string', Rule::in(array_keys(PreferenceNotification::TYPES))],
        ], [
            'preferences.*.in' => 'Un des types de notification proposés n’est pas valide.',
        ]);

        $actifs = array_flip($donnees['preferences'] ?? []);
        $compte = $request->user();

        foreach (array_keys(PreferenceNotification::TYPES) as $type) {
            PreferenceNotification::updateOrCreate(
                ['idcompte' => $compte->idcompte, 'type' => $type],
                ['actif' => isset($actifs[$type])],
            );
        }
        $compte->reinitialiserCachePreferences();

        return back()->with('status', 'Vos préférences de notification ont été enregistrées.');
    }
}
