<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Association;
use App\Models\Compte;
use App\Models\Mission;
use Illuminate\Http\Request;

class AccueilController extends Controller
{
    public function __invoke(Request $request)
    {
        $compte = $request->user();
        $chiffres = [];
        if ($compte->peutAdministrer('benevoles')) {
            $chiffres[] = ['titre' => 'Bénévoles inscrits', 'nombre' => Compte::nonSupprimes()->whereHas('benevole')->count(), 'route' => 'admin.benevoles.index'];
            $chiffres[] = ['titre' => 'Inscriptions bénévoles à valider', 'nombre' => Compte::nonSupprimes()->whereHas('benevole')
                ->whereHas('validation', fn ($q) => $q->where('espace', 'benevole')->where('statut', 'EN_ATTENTE'))->count(), 'route' => 'admin.benevoles.index', 'parametres' => ['validation' => 'EN_ATTENTE']];
        }
        if ($compte->peutAdministrer('associations')) {
            $chiffres[] = ['titre' => 'Associations à vérifier', 'nombre' => Association::where('statutverification', 'EN_ATTENTE')->count(), 'route' => 'admin.associations.index', 'parametres' => ['statut' => 'EN_ATTENTE']];
        }
        if ($compte->peutAdministrer('missions')) {
            $chiffres[] = ['titre' => 'Annonces à modérer', 'nombre' => Mission::where('statut', 'EN_ATTENTE_MODERATION')->count(), 'route' => 'admin.missions.index', 'parametres' => ['statut' => 'EN_ATTENTE_MODERATION']];
        }
        if ($compte->peutAdministrer('juridique')) {
            $chiffres[] = ['titre' => 'Avis juridiques attendus', 'nombre' => Mission::where('statut', 'EN_ATTENTE_JURIDIQUE')->count(), 'route' => 'admin.juridique.index'];
        }
        if ($compte->peutAdministrer('abonnements')) {
            $chiffres[] = ['titre' => 'Associations suivies', 'nombre' => Association::count(), 'route' => 'admin.abonnements.index'];
        }

        return view('admin.accueil', compact('chiffres'));
    }
}
