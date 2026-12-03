@extends('layouts.app')

@section('title', 'Benevolt - ' . $mission->titre)

@section('content')
<div class="missions-page section">

    <a href="{{ route('missions.index') }}" class="btn btn-outline">‹ Retour à la recherche</a>

    <article class="panel">
        <p class="mission-card-meta">
            {{ $mission->nature === 'PONCTUELLE' ? 'Mission ponctuelle' : 'Mission régulière' }}
            - {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : 'En présentiel' }}
        </p>

        <h2 class="intro-title">{{ $mission->titre }}</h2>

        <p class="intro-text">
            {{ $mission->association->nom }}
            @if($mission->association->domaine)
                <span class="mission-tag">{{ $mission->association->domaine->libelle }}</span>
            @endif
        </p>

        <p>
            @foreach($mission->activites as $activite)
                <span class="mission-tag">{{ $activite->libelle }}</span>
            @endforeach
        </p>
    </article>

    <article class="panel">
        <h3>Description de la mission</h3>
        <p>{!! nl2br(e($mission->description)) !!}</p>
    </article>

    <article class="panel">
        <h3>Informations pratiques</h3>

        @if($mission->competencessouhaitees)
            <h4>Savoir-être &amp; savoir-faire</h4>
            <p class="muted">{{ $mission->competencessouhaitees }}</p>
        @endif

        @if($mission->informationspratiques)
            <h4>Sur place</h4>
            <p class="muted">{{ $mission->informationspratiques }}</p>
        @endif

        @if($mission->formationproposee)
            <h4>Formation</h4>
            <p class="muted">{{ $mission->formationproposee }}</p>
        @endif
    </article>

    <article class="panel">
        <h3>En pratique</h3>
        <p><strong>Début :</strong>
            {{ $mission->debutsouhaite ? $mission->debutsouhaite->format('d/m/Y') : 'Dès que possible' }}</p>
        <p><strong>Durée :</strong> {{ $mission->duree ?? 'Non précisée' }}</p>
        <p><strong>Fréquence :</strong> {{ $mission->frequence ?? 'Non précisée' }}</p>
    </article>

    {{-- HISTOIRE 8 : choix de la localité, créneaux et places restantes --}}
    <article class="panel" id="localites">

        @if($mission->modalitepresence === 'DISTANCE')
            <h3>Mission à distance</h3>
            <p class="muted">Cette mission se réalise depuis chez vous.</p>
        @else
            <h3>Choisir une localité</h3>
            <p>
                @foreach($localites as $lieu)
                    @php
                        $dept = $lieu->departement ?: ($lieu->codepostal ? substr(trim($lieu->codepostal), 0, 2) : null);
                    @endphp
                    <a href="{{ route('missions.show', ['mission' => $mission->idmission, 'lieu' => $lieu->idlieu]) }}#localites"
                       class="btn {{ (int) $lieuChoisi === (int) $lieu->idlieu ? 'btn-primary' : 'btn-outline' }}">
                        {{ $lieu->ville }}@if($dept) ({{ $dept }})@endif
                    </a>
                @endforeach
            </p>
        @endif

        @if($mission->modalitepresence === 'DISTANCE' || $lieuChoisi)

            @if($mission->nature === 'PONCTUELLE')
                <h4>Créneaux</h4>
                <ul>
                    @forelse($offresChoisies as $offre)
                        @if($offre->creneau)
                            @php $places = $offre->placesRestantes(); @endphp
                            <li>
                                Le {{ $offre->creneau->debut_creneau->format('d/m/Y') }}
                                de {{ $offre->creneau->debut_creneau->format('H\hi') }}
                                à {{ $offre->creneau->fin_creneau->format('H\hi') }}
                                —
                                @if($offre->creneau->fin_creneau->isPast())
                                    <span class="muted">Créneau terminé</span>
                                @elseif($places === null)
                                    <strong>Places illimitées</strong>
                                @elseif($places === 0)
                                    <strong>Complet</strong>
                                @else
                                    <strong>{{ $places }} {{ $places > 1 ? 'places restantes' : 'place restante' }}</strong>
                                @endif
                            </li>
                        @endif
                    @empty
                        <li class="muted">Aucun créneau pour cette localité.</li>
                    @endforelse
                </ul>
            @else
                <h4>Mission régulière</h4>
                <p class="muted">
                    Pas de créneau précis : cette mission se déroule
                    {{ $mission->frequence ? 'selon la fréquence suivante : ' . $mission->frequence : 'sur la durée indiquée' }}.
                </p>
                @php $places = $offresChoisies->first()?->placesRestantes(); @endphp
                @if($places !== null)
                    <p><strong>{{ $places }} {{ $places > 1 ? 'places restantes' : 'place restante' }}</strong></p>
                @endif
            @endif

        @else
            <p class="muted">Sélectionnez une localité pour afficher les créneaux disponibles.</p>
        @endif

    </article>

</div>
@endsection