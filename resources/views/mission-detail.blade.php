@extends('layouts.app')

@section('title', 'Benevolt - ' . $mission->titre)

@section('content')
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
