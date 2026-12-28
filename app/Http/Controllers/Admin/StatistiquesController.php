<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\StatistiquesBenevolt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class StatistiquesController extends Controller
{
    public function index(): Response
    {
        return response()->view('admin.statistiques')->header('Cache-Control', 'private, no-store');
    }

    public function donnees(StatistiquesBenevolt $statistiques): JsonResponse
    {
        $donnees = $statistiques->lire();
        $donnees['departements'] = json_decode(file_get_contents(base_path('PowerBI/departements.json')), true, flags: JSON_THROW_ON_ERROR);
        $donnees['prochaineLecture'] = max(1, $donnees['expiration'] - now()->getTimestamp());

        return response()->json($donnees)->header('Cache-Control', 'private, no-store');
    }
}
