<?php

namespace App\Http\Controllers;

use App\Models\AdhesionMembre;
use App\Models\Association;
use App\Models\Conversation;
use App\Models\Message;
use App\Notifications\NouveauMessage;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class MisesEnRelationController extends Controller
{
    /**
     * Messagerie de l’Espace Asso : candidatures reçues et conversations ouvertes par une inscription directe.
     * Le référent ne voit que les annonces dont il est le référent.
     */
    public function index(Request $request, Association $association)
    {
        abort_unless(Schema::hasColumn('conversation', 'idengagement'), 503, 'La messagerie est en cours de mise à jour. Réessayez après la migration.');
        $adhesions = $this->adhesionsAutorisees($request, $association);
        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        $idsAdhesions = $adhesions->pluck('idadhesionmembre')->map(fn ($v) => (int) $v)->all();

        $conversations = Conversation::where('idassociation', $association->idassociation)
            ->with('benevole.compte', 'candidature.engagement.offre.mission', 'engagement.offre.mission', 'engagement.offre.lieu', 'engagement.offre.creneau', 'engagement.inscription', 'engagement.participation')
            ->get()
            ->filter(function (Conversation $c) use ($administrateur, $idsAdhesions, $association) {
                $engagement = $c->candidature?->engagement ?? $c->engagement;
                $mission = $engagement?->offre?->mission;
                if (! $mission || (int) $mission->idassociation !== (int) $association->idassociation) {
                    return false;
                }
                if (! $administrateur && ! in_array((int) $mission->idadhesionmembre, $idsAdhesions, true)) {
                    return false;
                }
                // Une candidature sensible non transmise reste invisible.
                if ($c->candidature && ! $c->candidature->estTransmise()) {
                    return false;
                }

                return true;
            })
            ->sortByDesc(fn (Conversation $c) => $c->date_ouverture)
            ->values();

        return view('associations.mises-en-relation', [
            'association' => $association,
            'conversations' => $this->paginer($conversations, $request),
        ]);
    }

    /** Lecture d’une conversation (candidature ou inscription directe). */
    public function show(Request $request, Association $association, Conversation $conversation)
    {
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        $candidature = $conversation->candidature;
        $messages = $conversation->messages()->with('auteur:idcompte,prenom,nom')
            ->orderBy('date_envoye')->orderBy('idmessage')->paginate(20);

        return view('associations.conversation', [
            'association' => $association,
            'conversation' => $conversation,
            'engagement' => $engagement,
            'candidature' => $candidature,
            'messages' => $messages,
            'validationParticipation' => $this->validationParticipationEligible($candidature, $engagement),
            'confirmationRejointe' => $this->confirmationRejointeEligible($candidature, $engagement, $conversation),
            'accomplieEligible' => $this->accomplieEligible($engagement),
        ]);
    }

    /** III.2 : 15 jours après le premier échange, l’association indique si le bénévole a rejoint la structure. */
    public function participation(Request $request, Association $association, Conversation $conversation)
    {
        $donnees = $request->validate([
            'reponse' => ['required', \Illuminate\Validation\Rule::in(['REJOINT', 'DISCUSSION', 'NON'])],
        ]);
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        $candidature = $conversation->candidature()->with('engagement.offre.mission')->first();
        abort_unless($candidature && in_array($candidature->statut, ['EN_COURS', 'ACCEPTEE'], true), 404);
        abort_if($engagement->participation, 422, 'La participation est déjà enregistrée.');
        // US37 : le référent peut confirmer « oui » à tout moment. « Encore en discussion » et « non »
        // ne répondent qu’à la question automatique posée 15 jours après le premier échange (figure 13).
        abort_if($donnees['reponse'] !== 'REJOINT' && ! $this->validationParticipationEligible($candidature, $engagement), 422,
            'Cette réponse n’est proposée que 15 jours après le premier échange.');

        DB::transaction(function () use ($donnees, $engagement, $candidature, $conversation) {
            if ($donnees['reponse'] === 'REJOINT') {
                \App\Models\Participation::updateOrCreate(
                    ['idengagement' => $engagement->idengagement],
                    ['debuteffectif' => $candidature->date_premier_echange ?? now(), 'date_validation' => now()]
                );
                $candidature->update(['statut' => 'PARTICIPATION_VALIDEE']);
                $this->notifierBenevole($engagement, 'Participation validée — Benevolt',
                    'L’association a confirmé que vous avez rejoint la structure pour « '.$candidature->engagement->offre->mission->titre.' ». Merci pour votre engagement !');
            } elseif ($donnees['reponse'] === 'NON') {
                $motif = 'L’association indique que le bénévole n’a pas rejoint la structure.';
                $candidature->update(['statut' => 'ARCHIVEE', 'motif_archivage' => $motif]);
                $conversation->update(['archivee' => true, 'motifarchivage' => $motif,
                    'date_fermeture' => $conversation->date_fermeture ?? now(), 'motif_fermeture' => $conversation->motif_fermeture ?? $motif]);
                $this->notifierBenevole($engagement, 'Candidature archivée — Benevolt',
                    'L’association indique que vous n’avez pas rejoint la structure pour « '.$candidature->engagement->offre->mission->titre.' ». La candidature est archivée.');
            } else {
                // Encore en discussion : la question sera reposée 15 jours plus tard.
                \App\Models\RappelEngagement::updateOrCreate(
                    ['idengagement' => $engagement->idengagement, 'type' => 'RAPPEL_J15'],
                    ['creele' => now(), 'traitele' => null, 'reprogrammee_le' => now()->addDays(15)]
                );
            }
        });

        $message = match ($donnees['reponse']) {
            'REJOINT' => 'Participation validée : le bénévole a rejoint la structure.',
            'NON' => 'Candidature archivée : le bénévole n’a pas rejoint la structure.',
            default => 'La question sera reposée dans 15 jours.',
        };

        return redirect()->route('association.mises-en-relation.show', [$association, $conversation])->with('status', $message);
    }

    private function validationParticipationEligible($candidature, $engagement): bool
    {
        if (! $candidature || ! $engagement || $engagement->participation) {
            return false;
        }
        if (! in_array($candidature->statut, ['EN_COURS', 'ACCEPTEE'], true) || ! $candidature->date_premier_echange) {
            return false;
        }
        if (! $candidature->date_premier_echange->copy()->addDays(15)->isPast()) {
            return false;
        }
        $rappel = \App\Models\RappelEngagement::where('idengagement', $engagement->idengagement)->where('type', 'RAPPEL_J15')->first();

        return ! ($rappel && $rappel->reprogrammee_le && $rappel->reprogrammee_le->isFuture());
    }

    /** US37 : le référent de l’annonce peut confirmer à tout moment que le bénévole a rejoint la structure. */
    private function confirmationRejointeEligible($candidature, $engagement, $conversation): bool
    {
        return $candidature && $engagement && ! $conversation->archivee && ! $engagement->participation
            && in_array($candidature->statut, ['EN_COURS', 'ACCEPTEE'], true)
            && $candidature->estTransmise();
    }

    /** Mission déclarable accomplie : participation validée, ou créneau d’inscription terminé. */
    private function accomplieEligible($engagement): bool
    {
        if (! $engagement || $engagement->participation?->date_accomplie) {
            return false;
        }

        return $engagement->participation !== null
            || ($engagement->inscription?->statut === 'CONFIRMEE' && $engagement->offre?->creneau?->fin_creneau?->isPast());
    }

    private function notifierBenevole($engagement, string $sujet, string $texte, ?string $url = null, string $type = 'engagement'): void
    {
        try {
            $compte = \App\Models\Compte::whereHas('benevole', fn ($q) => $q->where('idbenevole', $engagement->idbenevole))
                ->where('statut', 'ACTIF')->first();
            $compte?->notify(new \App\Notifications\AlerteEngagement($sujet, $texte, $url ?? route('benevole.engagements'), $type));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notification de participation indisponible.', ['engagement' => $engagement->idengagement]);
        }
    }

    private function notifierPersonnel(string $service, string $sujet, string $texte): void
    {
        try {
            $comptes = \App\Models\Compte::where('statut', 'ACTIF')
                ->whereHas('administrateur', fn ($q) => $q->where('service', $service))->get();
            foreach ($comptes as $compte) {
                $compte->notify(new \App\Notifications\AlerteEngagement($sujet, $texte, route('admin.accueil'), 'decision'));
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Notification au service '.$service.' indisponible.');
        }
    }

    /** Sujet p. 23 : l’association archive la conversation en indiquant le motif ; le bénévole est informé. */
    public function archiver(Request $request, Association $association, Conversation $conversation)
    {
        $donnees = $request->validate([
            'motif' => ['required', 'string', 'max:500'],
        ], [
            'motif.required' => 'Indiquez le motif de l’archivage.',
            'motif.max' => 'Le motif ne doit pas dépasser 500 caractères.',
        ]);
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        if ($conversation->archivee) {
            return redirect()->route('association.mises-en-relation.show', [$association, $conversation])
                ->with('status', 'La conversation est déjà archivée.');
        }
        $candidature = $conversation->candidature()->with('engagement.offre.mission')->first();
        $mission = $engagement->offre?->mission;

        DB::transaction(function () use ($donnees, $conversation, $candidature) {
            $conversation->update(['archivee' => true, 'motifarchivage' => $donnees['motif'],
                'date_fermeture' => $conversation->date_fermeture ?? now(),
                'motif_fermeture' => $conversation->motif_fermeture ?? $donnees['motif']]);
            if ($candidature && in_array($candidature->statut, ['EN_COURS', 'ACCEPTEE'], true)) {
                $candidature->update(['statut' => 'ARCHIVEE', 'motif_archivage' => $donnees['motif']]);
            }
        });

        $this->notifierBenevole($engagement, 'Conversation archivée — Benevolt',
            'L’association a archivé la conversation pour « '.$mission?->titre.' » : '.$donnees['motif']);
        if ($mission?->sensible) {
            // Mission sensible : l’association prévient le service Engagement (sujet p. 23).
            $this->notifierPersonnel('Engagement', 'Candidature sensible archivée par l’association — Benevolt',
                'La conversation pour « '.$mission->titre.' » a été archivée par l’association : '.$donnees['motif']);
        }

        return redirect()->route('association.mises-en-relation.show', [$association, $conversation])
            ->with('status', 'Conversation archivée. Le bénévole a été informé.');
    }

    /** Sujet p. 24 : la mission terminée est déclarée accomplie par l’association ; attestation pour le bénévole. */
    public function accomplie(Request $request, Association $association, Conversation $conversation)
    {
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        $engagement->load('participation', 'inscription', 'offre.creneau', 'offre.mission');
        abort_if($engagement->participation?->date_accomplie, 422, 'La mission est déjà déclarée accomplie.');
        abort_unless($this->accomplieEligible($engagement), 422,
            'La mission ne peut être déclarée accomplie qu’après validation de la participation ou une fois le créneau terminé.');

        DB::transaction(function () use ($engagement) {
            if ($engagement->participation) {
                $engagement->participation->update(['date_accomplie' => now()]);
            } else {
                \App\Models\Participation::create([
                    'idengagement' => $engagement->idengagement,
                    'debuteffectif' => $engagement->offre?->creneau?->debut_creneau ?? now(),
                    'date_accomplie' => now(),
                ]);
            }
        });

        $mission = $engagement->offre?->mission;
        $this->notifierBenevole($engagement, 'Mission accomplie — Benevolt',
            'L’association a déclaré accomplie la mission « '.$mission?->titre.' ». Votre attestation de participation est disponible.',
            route('benevole.engagements.attestation', $engagement->idengagement), 'accomplie');

        return redirect()->route('association.mises-en-relation.show', [$association, $conversation])
            ->with('status', 'Mission déclarée accomplie. Le bénévole peut imprimer son attestation.');
    }

    /** Réponse de l’association dans la conversation. */
    public function envoyer(Request $request, Association $association, Conversation $conversation)
    {
        $donnees = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ], [
            'message.required' => 'Écrivez un message avant d’envoyer.',
            'message.max' => 'Votre message ne doit pas dépasser 2000 caractères.',
        ]);
        $engagement = $this->engagementAutorise($request, $association, $conversation);
        if ($conversation->archivee) {
            throw ValidationException::withMessages(['message' => 'Cette conversation est archivée : vous ne pouvez plus y écrire.']);
        }

        DB::transaction(function () use ($donnees, $request, $conversation) {
            Message::create([
                'idcompte' => $request->user()->idcompte,
                'idconversation' => $conversation->idconversation,
                'contenue' => $donnees['message'],
                'date_envoye' => now(),
            ]);
            $candidature = $conversation->candidature()->first();
            if ($candidature) {
                // III.2 : la réponse de l’association fait passer la candidature « en cours d’échange ».
                $candidature->update(array_filter([
                    'date_premier_echange' => $candidature->date_premier_echange ?? now(),
                    'statut' => $candidature->statut === 'EN_COURS' ? 'ACCEPTEE' : null,
                ], fn ($v) => $v !== null));
            }
        });

        $mission = $engagement?->offre?->mission;
        DB::afterCommit(function () use ($engagement, $mission, $request, $donnees, $conversation) {
            try {
                $benevole = $conversation->benevole()->with('compte')->first();
                $destinataire = $benevole?->compte;
                if ($destinataire && $destinataire->statut === 'ACTIF') {
                    $auteur = trim($request->user()->prenom.' '.$request->user()->nom);
                    try {
                        $destinataire->notify(new NouveauMessage($mission?->titre ?? 'Votre mission', $auteur, Str::limit($donnees['message'], 200),
                            route('benevole.engagements.conversation', $engagement->idengagement)));
                    } catch (Throwable $e) {
                        Log::warning('Notification de message non envoyée ; la messagerie reste disponible.', ['conversation' => $conversation->idconversation]);
                    }
                }
            } catch (Throwable $e) {
                Log::warning('Notification de message indisponible ; le message reste en messagerie.', ['conversation' => $conversation->idconversation]);
            }
        });

        return redirect()->route('association.mises-en-relation.show', [$association, $conversation])
            ->with('status', 'Votre réponse a été envoyée au bénévole.');
    }

    /** Conversation autorisée : adhésion active, conversation de l’association, périmètre référent, candidature transmise. */
    private function engagementAutorise(Request $request, Association $association, Conversation $conversation): ?\App\Models\Engagement
    {
        $adhesions = $this->adhesionsAutorisees($request, $association);
        abort_unless((int) $conversation->idassociation === (int) $association->idassociation, 404);

        $candidature = $conversation->candidature()->with('engagement.offre.mission')->first();
        $engagement = $candidature?->engagement ?? $conversation->engagement()->with('offre.mission', 'offre.lieu', 'offre.creneau', 'inscription', 'participation')->first();
        abort_unless($engagement, 404);

        $mission = $engagement->offre?->mission;
        abort_unless($mission && (int) $mission->idassociation === (int) $association->idassociation, 404);

        $administrateur = $adhesions->contains(fn ($a) => in_array($a->role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true));
        if (! $administrateur) {
            $ids = $adhesions->pluck('idadhesionmembre')->map(fn ($v) => (int) $v)->all();
            abort_unless(in_array((int) $mission->idadhesionmembre, $ids, true), 404);
        }
        if ($candidature) {
            abort_unless($candidature->estTransmise(), 404);
        }

        return $engagement;
    }

    private function adhesionsAutorisees(Request $request, Association $association): Collection
    {
        abort_unless($association->statutverification === 'VERIFIEE', 403);
        $adhesions = AdhesionMembre::where('idcompte', $request->user()->idcompte)
            ->where('idassociation', $association->idassociation)
            ->where('actif', true)
            ->whereIn('role', ['PROPRIETAIRE', 'ADMINISTRATEUR', 'REFERENT'])->get();
        abort_if($adhesions->isEmpty(), 403);

        return $adhesions;
    }

    private function paginer(Collection $items, Request $request): LengthAwarePaginator
    {
        $page = max(1, $request->integer('page', 1));

        return new LengthAwarePaginator($items->forPage($page, 12)->values(), $items->count(), 12, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }
}
