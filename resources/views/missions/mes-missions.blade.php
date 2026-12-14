@extends('layouts.app')

@section('title', 'Mes missions — Espace Asso')

@section('content')
    @if($errors->any())
        <div class="panel" role="alert"><ul>@foreach($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach</ul></div>
    @endif
<section class="missions-page section">
    <div class="missions-toolbar panel">
        <div>
            <p class="auth-eyebrow">Espace Asso</p>
            <h1 class="intro-title">Missions de mes associations</h1>
            <p class="intro-text">Consultez et gérez les missions que vous avez créées.</p>
        </div>

        @if ($missions->isNotEmpty())
            <a href="{{ route('missions.create', $filtreAssociation ? ['association' => $filtreAssociation] : []) }}"
               class="btn btn-primary">
                + Créer une mission
            </a>
        @endif
    </div>

    @if (session('status'))
        <div class="panel" role="status" style="border-left: 4px solid #16a34a; margin-bottom: 1rem;">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="panel" role="alert" style="border-left: 4px solid #dc2626; margin-bottom: 1rem;">
            {{ session('error') }}
        </div>
    @endif

    {{-- Filtre par association si le compte en gère plusieurs --}}
    @if ($adhesions->count() > 1)
        <form method="GET" action="{{ route('missions.mes-missions') }}" class="panel" style="margin-bottom: 1rem; display: flex; gap: 0.75rem; align-items: flex-end; flex-wrap: wrap;">
            <div class="field">
                <label for="association">Association</label>
                <select id="association" name="association">
                    <option value="">Toutes mes associations</option>
                    @foreach ($adhesions as $adhesion)
                        <option value="{{ $adhesion->idassociation }}" @selected($filtreAssociation === (int) $adhesion->idassociation)>
                            {{ $adhesion->association->nom }}
                        </option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn btn-outline">Filtrer</button>
        </form>
    @endif

    <div class="missions-grid">
        @forelse ($missions as $mission)
            @php
                $nbCreneaux = $mission->offres->whereNotNull('idcreneau')->count();
            @endphp

            <article class="mission-card panel">
                <p class="mission-card-meta">
                    {{ $mission->association?->nom }}
                    • {{ $mission->nature === 'PONCTUELLE' ? 'Ponctuelle' : 'Régulière' }}
                    • {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : ($mission->offres->first()?->lieu?->ville ?? 'Présentiel') }}
                </p>

                <h3>{{ $mission->titre }}</h3>

                <p class="muted">{{ \Illuminate\Support\Str::limit($mission->description, 120) }}</p>

                <p class="muted" style="font-size: 0.9rem; margin-top: 0.5rem;">
                    Statut : <strong>{{ \App\Models\Mission::STATUTS[$mission->statut] ?? $mission->statut }}</strong>
                    @if ($mission->inscriptiondirecte)
                        • {{ $nbCreneaux }} créneau(x)
                    @endif
                </p>

                <div class="mission-card-footer" style="display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center;">
                    @php
                        $dossier = $mission->dossiersControle->sortByDesc('iddossiercontrole')->first();
                        $decision = $dossier?->etapes->sortByDesc('idetapecontrole')->first();
                    @endphp
                    @if($decision?->motif)<p style="width:100%"><strong>Retour de Benevolt :</strong> {{ $decision->motif }}</p>@endif
                    @if($mission->statut === 'MODIFICATIONS_DEMANDEES' && $dossier?->datelimitetraitement)<p style="width:100%" class="muted">À corriger avant le {{ $dossier->datelimitetraitement->format('d/m/Y') }}.</p>@endif
                    @php($rappelConfirmation = $mission->relationLoaded('rappelsAnnonce') ? $mission->rappelsAnnonce->firstWhere('type', 'CONFIRMATION_TRIMESTRIELLE') : null)
                    @if($mission->statut === 'PUBLIEE' && $rappelConfirmation)
                        <form method="POST" action="{{ route('missions.confirmer', $mission) }}">@csrf<button class="btn btn-primary">Confirmer que l’annonce est toujours d’actualité</button></form>
                        <p style="width:100%" class="muted">Sans confirmation sous 15 jours, l’annonce sera archivée (sujet, p. 23).</p>
                    @endif
                    @if($nbCreneaux > 0)
                        <a href="{{ route('missions.creneaux', $mission) }}" class="btn btn-outline">Créneaux ({{ $nbCreneaux }})</a>
                    @endif
                    @if($mission->statut === 'PUBLIEE')
                    <a href="{{ route('missions.show', $mission->idmission) }}" class="btn btn-outline">
                        Voir
                    </a>
                    @endif
                    <a href="{{ route('missions.edit', $mission) }}" class="btn btn-outline">Modifier</a>
                    <a href="{{ route('association.benevoles.index', ['association' => $mission->idassociation, 'mission' => $mission->idmission]) }}" class="btn btn-outline">Bénévoles suggérés</a>
                    @if(in_array($mission->statut,['BROUILLON','ARCHIVEE']))
                        <form method="POST" action="{{ route('missions.soumettre',$mission) }}">@csrf<button class="btn btn-outline">{{ $mission->statut === 'ARCHIVEE' ? 'Réactiver et soumettre' : 'Soumettre' }}</button></form>
                    @elseif(in_array($mission->statut,\App\Models\Mission::STATUTS_ACTIFS))
                        <form method="POST" action="{{ route('missions.archiver',$mission) }}">@csrf<button class="btn btn-outline">Archiver</button></form>
                    @endif

                    <form method="POST"
                          action="{{ route('missions.destroy', $mission->idmission) }}"
                          onsubmit="return confirm('Voulez-vous vraiment supprimer cette mission ? Cette action est définitive.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline" style="color: #dc2626; border-color: #dc2626;">
                            Supprimer
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="mission-empty panel">
                <h3>Aucune mission créée pour le moment</h3>
                <p class="muted">Créez votre première mission pour commencer à recruter des bénévoles.</p>
                <a href="{{ route('missions.create') }}" class="btn btn-primary" style="margin-top: 0.75rem;">
                    Créer une mission
                </a>
            </div>
        @endforelse
    </div>

    <div class="missions-pagination">
        {{ $missions->links() }}
    </div>
</section>
@endsection
