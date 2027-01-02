@extends('layouts.app')

@section('title', 'Benevolt - Missions')

@section('sidebar')
    @parent
@endsection

@section('content')
@php
    $hasAdvancedFilters = request()->anyFilled(['categorie', 'activite', 'modalite', 'disponibilite']);
    $selectedRayon = request()->has('rayon') ? request('rayon') : '25';
@endphp

<div class="missions-page section">
    <div class="missions-toolbar panel">
        <div>
            <h1 class="intro-title">Les missions bénévoles</h1>
            <p class="intro-text">Trouvez une mission qui vous correspond et engagez-vous près de chez vous.</p>
        </div>

        <button type="button"
                id="toggle-filters-btn"
                class="btn btn-outline mission-filter-btn"
                aria-controls="mission-filters"
                aria-expanded="{{ $hasAdvancedFilters ? 'true' : 'false' }}">
            Filtres avancés
        </button>
    </div>

    <form id="missions-search-form" method="GET" action="{{ route('missions.index') }}">
        {{-- Recherche par mots-clés et zone géographique toujours visible --}}
        <div class="mission-search-bar panel">
            <div class="field mission-keywords-field">
                <label for="recherche">Mots-clés</label>
                <input type="search"
                       id="recherche"
                       name="recherche"
                       maxlength="200"
                       placeholder="Ex. : lac Annecy"
                       value="{{ $recherche }}"
                       aria-describedby="recherche-aide{{ $errors->has('recherche') ? ' recherche-erreur' : '' }}"
                       @error('recherche') aria-invalid="true" @enderror>
                <small class="muted" id="recherche-aide">Chaque mot est recherché dans le titre ou la description.</small>
                @error('recherche')
                    <p class="field-error" id="recherche-erreur" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="field mission-search-field">
                <label for="ville">Autour de (ville ou code postal)</label>
                <input type="text"
                       id="ville"
                       name="ville"
                       list="villes-suggestions"
                       placeholder="Ex: Annecy, 74000..."
                       value="{{ request('ville') }}">
                <datalist id="villes-suggestions">
                    @foreach ($villes as $nomVille)
                        <option value="{{ $nomVille }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="field mission-rayon-field">
                <label for="rayon">Rayon</label>
                <select id="rayon" name="rayon">
                    <option value="" @selected($selectedRayon === '')>Ville exacte</option>
                    <option value="10" @selected((string) $selectedRayon === '10')>10 km</option>
                    <option value="25" @selected((string) $selectedRayon === '25')>25 km</option>
                    <option value="50" @selected((string) $selectedRayon === '50')>50 km</option>
                    <option value="100" @selected((string) $selectedRayon === '100')>100 km</option>
                </select>
            </div>

            <div class="mission-search-actions">
                <button type="submit" class="btn btn-primary">Rechercher</button>
                @if (request()->anyFilled(['recherche', 'ville', 'categorie', 'activite', 'modalite', 'disponibilite']))
                    <a href="{{ route('missions.index') }}" class="btn btn-outline">Réinitialiser</a>
                @endif
            </div>
        </div>

        {{-- Filtres avancés repliables --}}
        <div id="mission-filters"
             class="mission-filters panel"
             @if (! $hasAdvancedFilters) style="display: none;" @endif>
            <div class="mission-filters-grid">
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
                <button type="submit" class="btn btn-primary">Appliquer les filtres</button>
                <a href="{{ route('missions.index') }}" class="btn btn-outline">Réinitialiser</a>
            </div>
        </div>
    </form>

    @if (filled($recherche) || ($lieuReference && $rayon))
        @php
            $total = $missions->total();
        @endphp
        <p class="muted search-status" role="status" aria-live="polite">
            @if ($total === 0)
                Aucune mission trouvée
            @else
                <strong>{{ $total }}</strong> {{ $total > 1 ? 'missions trouvées' : 'mission trouvée' }}
            @endif

            @if (filled($recherche))
                pour «&nbsp;<strong>{{ $recherche }}</strong>&nbsp;»
            @endif

            @if ($lieuReference && $rayon)
                dans un rayon de <strong>{{ $rayon }}&nbsp;km</strong> autour de <strong>{{ $lieuReference->ville }}</strong>
            @endif
        </p>
    @endif

    <h2 class="visuellement-masque">Résultats</h2>
    <div class="missions-grid">
        @forelse ($missions as $mission)
            @php
                $lieuMission = $mission->offres->first()?->lieu;
                $distanceKm = ($lieuReference && $lieuMission)
                    ? $lieuMission->distanceVers((float) $lieuReference->latitude, (float) $lieuReference->longitude)
                    : null;
            @endphp

            <article class="mission-card panel">
                <div class="identite-ligne mission-association"><x-image-identite :src="$mission->association?->logo_url" :nom="$mission->association?->nom ?? 'Association'" :alt="'Logo de '.($mission->association?->nom ?? 'l’association')" type="logo" /><span>{{ $mission->association?->nom }}</span></div>
                <p class="mission-card-meta">
                    {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : ($lieuMission?->ville ?? 'Ville non précisée') }}
                    @if ($distanceKm !== null)
                        ({{ $distanceKm }} km)
                    @endif
                    - {{ $mission->nature === 'PONCTUELLE' ? 'Ponctuelle' : 'Régulière' }}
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
                <p class="muted">Essayez d’autres mots-clés, élargissez le rayon ou ajustez vos filtres.</p>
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
        const filters = document.getElementById('mission-filters');

        if (btn && filters) {
            btn.addEventListener('click', function () {
                const isOpen = btn.getAttribute('aria-expanded') === 'true';
                btn.setAttribute('aria-expanded', String(!isOpen));
                filters.style.display = isOpen ? 'none' : '';
            });
        }
    });
</script>
@endsection