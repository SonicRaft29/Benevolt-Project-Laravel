@extends('layouts.app')

@section('title', 'Benevolt - ' . $mission->titre)

@section('content')
<<<<<<< HEAD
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

        <h4>Localités</h4>
        @if($mission->modalitepresence === 'DISTANCE')
            <p class="muted">Mission réalisable à distance</p>
        @else
            <ul>
                @foreach($localites as $lieu)
                    <li>{{ $lieu->ville }} ({{ $lieu->departement }})</li>
                @endforeach
            </ul>
        @endif
    </article>

</div>
@endsection
=======
    <div class="section">
        <a href="{{ route('missions.index') }}" class="btn btn-outline">Toutes les missions</a>

        <article class="panel">
            <h1>{{ $mission->titre }}</h1>

            @if ($mission->association)
                <p>{{ $mission->association->nom }}</p>
            @endif

            <p>{{ $mission->description }}</p>

            <dl>
                <dt>Disponibilité</dt>
                <dd>{{ $mission->nature === 'PONCTUELLE' ? 'Ponctuelle' : 'Régulière' }}</dd>

                <dt>Modalité</dt>
                <dd>{{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : 'En présentiel' }}</dd>

                <dt>Lieu</dt>
                @forelse ($mission->offres->pluck('lieu')->filter()->unique('idlieu') as $lieu)
                    <dd>{{ $lieu->ville }}</dd>
                @empty
                    <dd>Ville non précisée</dd>
                @endforelse
            </dl>

            @if ($mission->activites->isNotEmpty())
                <h2>Activités</h2>
                <ul>
                    @foreach ($mission->activites as $activite)
                        <li>{{ $activite->libelle }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($mission->informationspratiques)
                <h2>Informations pratiques</h2>
                <p>{{ $mission->informationspratiques }}</p>
            @endif
        </article>
    </div>
@endsection
>>>>>>> 3cf36a93c5dd7b204191758a26898a4ad94be763
