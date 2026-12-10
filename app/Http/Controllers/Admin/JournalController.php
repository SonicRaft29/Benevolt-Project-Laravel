<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JournalAdministration;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class JournalController extends Controller
{
    public function __invoke(Request $request)
    {
        $request->validate(['objet' => ['nullable', Rule::in(['compte', 'association', 'mission', 'parametres', 'abonnement'])]]);
        $actions = JournalAdministration::with('auteur.compte')
            ->when($request->filled('objet'), fn ($q) => $q->where('objet', $request->query('objet')))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('admin.journal', compact('actions'));
    }
}
