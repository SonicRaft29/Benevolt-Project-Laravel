@extends('layouts.app')

@section('title', 'Benevolt - Missions')

@section('sidebar')
    @parent
@endsection

@section('content')
@php
    $hasFilters = request()->anyFilled(['ville', 'categorie', 'activite', 'modalite', 'disponibilite']);
@endphp

<div class="missions-page section">
    <div class="missions-toolbar panel">
        <div>
            <h2 class="intro-title">Les missions bénévoles</h2>
            <p class="intro-text">Trouvez une mission qui vous correspond et engagez-vous près de chez vous.</p>
        </div>

        <button type="button"
                id="toggle-filters-btn"
                class="btn btn-outline mission-filter-btn"
                aria-controls="mission-filters"
                aria-expanded="{{ $hasFilters ? 'true' : 'false' }}">
            Filtrer les missions
        </button>
    </div>

    <form id="mission-filters"
          class="mission-filters panel"
          method="GET"
          action="{{ route('missions.index') }}"
          @if(!$hasFilters) style="display: none;" @endif>
        <div class="mission-filters-grid">
            <div class="field">
                <label for="ville">Ville</label>
                <input type="text" id="ville" name="ville" placeholder="Ex: Annecy, Nantes" value="{{ request('ville') }}">
            </div>

            <div class="field">
                <label for="categorie">Catégorie</label>
                <select id="categorie" name="categorie">
                    <option value="">Toutes les catégories</option>
                    @foreach ($domaines as $domaine)
                        <option value="{{ $domaine->codedomaine }}" @selected(request('categorie') === $domaine->codedomaine)>
                            {{ $domaine->libelle }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="activite">Type d’activité</label>
                <select id="activite" name="activite">
                    <option value="">Tous les types d’activité</option>
                    @foreach ($typesActivite as $typeActivite)
                        <option value="{{ $typeActivite->codeactivite }}" @selected(request('activite') === $typeActivite->codeactivite)>
                            {{ $typeActivite->libelle }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="modalite">Lieu de réalisation</label>
                <select id="modalite" name="modalite">
                    <option value="">Tous</option>
                    <option value="PRESENTIEL" @selected(request('modalite') === 'PRESENTIEL')>En présentiel</option>
                    <option value="DISTANCE" @selected(request('modalite') === 'DISTANCE')>À distance</option>
                </select>
            </div>

            <div class="field">
                <label for="disponibilite">Disponibilité</label>
                <select id="disponibilite" name="disponibilite">
                    <option value="">Toutes</option>
                    <option value="PONCTUELLE" @selected(request('disponibilite') === 'PONCTUELLE')>Ponctuelle</option>
                    <option value="REGULIERE" @selected(request('disponibilite') === 'REGULIERE')>Régulière</option>
                </select>
            </div>
        </div>

        <div class="mission-filters-actions">
            <button type="submit" class="btn btn-primary">Appliquer</button>
            <a href="{{ route('missions.index') }}" class="btn btn-outline">Réinitialiser</a>
        </div>
    </form>

    <div class="missions-grid">
        @forelse ($missions as $mission)
            <article class="mission-card panel">
                <p class="mission-card-meta">
                    {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : ($mission->offres->first()?->lieu?->ville ?? 'Ville non précisée') }} -
                    {{ $mission->nature === 'PONCTUELLE' ? 'Ponctuelle' : 'Régulière' }}
                </p>
            
                <h3>{{ $mission->titre }}</h3>
                <p class="muted">{{ \Illuminate\Support\Str::limit($mission->description, 120) }}</p>
            
                <div class="mission-card-footer">
                    <span class="mission-tag">
                        {{ $mission->association?->domaine?->libelle ?? 'Catégorie' }}
                    </span>
                    <a href="{{ route('missions.show', $mission->idmission) }}" class="btn btn-primary">
                        Voir la mission
                    </a>
                </div>
            </article>
        @empty
            <div class="mission-empty panel">
                <h3>Aucune mission trouvée</h3>
                <p class="muted">Ajustez vos filtres pour afficher davantage de résultats.</p>
            </div>
        @endforelse
    </div>

    <div class="missions-pagination">
        {{ $missions->links() }}
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const btn = document.getElementById('toggle-filters-btn');
        const form = document.getElementById('mission-filters');

        if (btn && form) {
            btn.addEventListener('click', function () {
                const isOpen = btn.getAttribute('aria-expanded') === 'true';
                btn.setAttribute('aria-expanded', String(!isOpen));
                form.style.display = isOpen ? 'none' : '';
            });
        }
    });
</script>
@endsection