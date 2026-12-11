<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalAdministration;
use App\Models\ParametrePlateforme;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ParametreController extends Controller
{
    public function edit()
    {
        return view('admin.parametres', ['parametres' => ParametrePlateforme::findOrFail(1)]);
    }

    public function update(Request $request)
    {
        abort_unless(Schema::hasColumn('parametre_plateforme', 'moderation_annonces'), 503, 'Les réglages sont en cours de mise à jour. Réessayez après la migration.');
        $data = $request->validate([
            'validation_benevoles' => ['required', 'boolean'], 'validation_associations' => ['required', 'boolean'],
            'moderation_annonces' => ['required', 'boolean'],
            'motif' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($request, $data) {
            $parametres = ParametrePlateforme::lockForUpdate()->findOrFail(1);
            $parametres->update([
                'validation_benevoles' => $data['validation_benevoles'],
                'validation_associations' => $data['validation_associations'],
                'moderation_annonces' => $data['moderation_annonces'], 'modifiele' => now(),
            ]);
            JournalAdministration::noter($request->user(), 'VALIDATION_INSCRIPTIONS_MODIFIEE', 'parametres', 1,
                'Bénévoles : '.($request->boolean('validation_benevoles') ? 'activée' : 'désactivée')
                .', associations : '.($request->boolean('validation_associations') ? 'activée' : 'désactivée')
                .', modération des annonces : '.($request->boolean('moderation_annonces') ? 'activée' : 'désactivée').'. '.$data['motif']);
        });

        return back()->with('status', 'Réglages enregistrés pour les prochaines inscriptions et annonces. Les demandes déjà en attente restent à traiter.');
    }
}
