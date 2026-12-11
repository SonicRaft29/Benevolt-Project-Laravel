<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdhesionMembre;
use App\Models\Candidature;
use App\Models\Compte;
use App\Models\JournalAdministration;
use App\Notifications\AlerteEngagement;
use App\Notifications\CandidatureRecue;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CandidatureController extends Controller
{
    /** Instruction des candidatures aux missions sensibles (sujet III.2). */
    public function index(Request $request)
    {
        abort_unless($request->user()->peutAdministrer('candidatures') || $request->user()->peutAdministrer('juridique'), 403);
        abort_unless(Schema::hasColumn('candidature', 'avis_juridique'), 503, 'L’instruction des candidatures est en cours de mise à jour. Réessayez après la migration.');
        $candidatures = Candidature::whereHas('engagement.offre.mission', fn ($m) => $m->where('sensible', true))
            ->with('engagement.offre.mission.association', 'engagement.benevole.compte', 'conversation')
            ->orderByDesc('date_transmise')->orderByDesc('idengagement')
            ->paginate(15);

        return view('admin.candidatures.index', compact('candidatures'));
    }

    public function instruction(Request $request, Candidature $candidature)
    {
        abort_unless(Schema::hasColumn('candidature', 'avis_juridique'), 503, 'L’instruction des candidatures est en cours de mise à jour. Réessayez après la migration.');
        $donnees = $request->validate([
            'decision' => ['required', Rule::in(['AVIS_FAVORABLE', 'AVIS_DEFAVORABLE', 'RETENIR_TRANSMETTRE', 'REFUSER'])],
            'motif' => ['nullable', 'string', 'max:1000'],
        ]);
        $decision = $donnees['decision'];
        $motif = $donnees['motif'] ?? null;
        $juridique = in_array($decision, ['AVIS_FAVORABLE', 'AVIS_DEFAVORABLE'], true);
        abort_unless($request->user()->peutAdministrer($juridique ? 'juridique' : 'candidatures'), 403);

        DB::transaction(function () use ($request, $candidature, $decision, $motif, $juridique) {
            $candidature = Candidature::lockForUpdate()->with('engagement.offre.mission.association', 'engagement.benevole.compte')->findOrFail($candidature->idengagement);
            $mission = $candidature->engagement->offre->mission;
            abort_unless($mission->sensible, 404);

            if ($juridique) {
                // Seules la décision et sa date sont conservées (sujet III.2).
                $candidature->update([
                    'avis_juridique' => $decision === 'AVIS_FAVORABLE' ? 'FAVORABLE' : 'DEFAVORABLE',
                    'date_avis_juridique' => now(),
                ]);
                JournalAdministration::noter($request->user(), 'AVIS_JURIDIQUE_CANDIDATURE', 'candidature', $candidature->idengagement,
                    $decision.' pour la candidature à « '.$mission->titre.' ».'.($motif ? ' '.$motif : ''));

                return;
            }

            if ($decision === 'RETENIR_TRANSMETTRE') {
                if ($candidature->etat_instruction === 'TRAITEE' && $candidature->date_transmise !== null) {
                    throw ValidationException::withMessages(['decision' => 'Cette candidature est déjà transmise.']);
                }
                if ($candidature->avis_juridique !== 'FAVORABLE') {
                    throw ValidationException::withMessages(['decision' => 'L’avis juridique favorable est obligatoire avant transmission (mission sensible).']);
                }
                $candidature->update([
                    'etat_instruction' => 'TRAITEE',
                    'date_transmise' => now(),
                    // ck_candidature_dates : le premier échange ne peut pas précéder la transmission
                    // (un message du bénévole avant instruction est antérieur à date_transmise).
                    'date_premier_echange' => $candidature->date_premier_echange !== null && $candidature->date_premier_echange->lt(now())
                        ? null
                        : $candidature->date_premier_echange,
                ]);
                JournalAdministration::noter($request->user(), 'CANDIDATURE_TRANSMISE', 'candidature', $candidature->idengagement,
                    'Candidature retenue et transmise à « '.$mission->association->nom.' » pour « '.$mission->titre.' ».'.($motif ? ' '.$motif : ''));
                // Transmission à l’association : visible en messagerie + notification (canal log hors SMTP).
                $this->notifierAssociation($candidature, $mission);
            } else {
                if (in_array($candidature->statut, ['ARCHIVEE', 'REFUSEE'], true)) {
                    throw ValidationException::withMessages(['decision' => 'Cette candidature est déjà clôturée.']);
                }
                $candidature->update(['statut' => 'REFUSEE', 'etat_instruction' => 'TRAITEE']);
                JournalAdministration::noter($request->user(), 'CANDIDATURE_REFUSEE', 'candidature', $candidature->idengagement,
                    'Candidature refusée pour « '.$mission->titre.' ».'.($motif ? ' '.$motif : ''));
                $this->notifierBenevole($candidature, $mission);
            }
        });

        return back()->with('status', 'Décision enregistrée.');
    }

    private function notifierAssociation(Candidature $candidature, $mission): void
    {
        try {
            $ids = AdhesionMembre::where('idassociation', $mission->idassociation)->where('actif', true)
                ->where(fn ($q) => $q->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR'])
                    ->orWhere(fn ($q) => $q->where('role', 'REFERENT')->where('idadhesionmembre', $mission->idadhesionmembre)))
                ->pluck('idcompte');
            $compteB = $candidature->engagement->benevole?->compte;
            $nom = $compteB ? trim($compteB->prenom.' '.$compteB->nom) : 'Un bénévole';
            foreach (Compte::whereIn('idcompte', $ids)->where('statut', 'ACTIF')->get() as $destinataire) {
                try {
                    $destinataire->notify(new CandidatureRecue($mission->idassociation, $candidature->idconversation, $mission->titre, $nom, Str::limit((string) $candidature->message_initial, 200)));
                } catch (Throwable $e) {
                    Log::warning('Notification de candidature transmise non envoyée.', ['candidature' => $candidature->idengagement]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Notification de candidature transmise indisponible.', ['candidature' => $candidature->idengagement]);
        }
    }

    private function notifierBenevole(Candidature $candidature, $mission): void
    {
        try {
            $compte = $candidature->engagement->benevole?->compte;
            if ($compte && $compte->statut === 'ACTIF') {
                $compte->notify(new AlerteEngagement('Candidature — Benevolt',
                    'Après instruction, votre candidature à « '.$mission->titre.' » n’a pas été retenue.', route('benevole.engagements')));
            }
        } catch (Throwable $e) {
            Log::warning('Notification de refus indisponible.', ['candidature' => $candidature->idengagement]);
        }
    }
}
