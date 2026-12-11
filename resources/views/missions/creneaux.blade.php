@extends('layouts.app')

@section('title', 'Créneaux — ' . $mission->titre . ' — Benevolt')

@section('content')
<section class="missions-page section">
    <p class="auth-eyebrow">Espace Asso — {{ $mission->association?->nom }}</p>
    <h1>Créneaux de l’annonce</h1>
    <h2>{{ $mission->titre }}</h2>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif

    @forelse ($offres as $offre)
        @php
            $inscrits = $offre->engagements->filter(fn ($e) => $e->inscription?->statut === 'CONFIRMEE');
            $restantes = $offre->placesRestantes();
        @endphp
        <article class="panel" style="margin-bottom: 1rem;">
            <h3>
                @if ($offre->creneau)
                    {{ $offre->creneau->debut_creneau->format('d/m/Y') }} de {{ $offre->creneau->debut_creneau->format('H:i') }} à {{ $offre->creneau->fin_creneau->format('H:i') }}
                @else
                    Créneau non précisé
                @endif
                @if ($offre->lieu) · {{ $offre->lieu->ville }} @endif
            </h3>
            <p>
                <strong>{{ $inscrits->count() }} inscrit(s)</strong>
                @if ($offre->capacite !== null)
                    sur {{ $offre->capacite }} place(s) —
                    <strong>{{ $restantes === 0 ? 'Complet' : $restantes.' place(s) restante(s)' }}</strong>
                @else
                    — nombre de places non précisé
                @endif
            </p>
            @if ($inscrits->isNotEmpty())
                <ul>
                    @foreach ($inscrits as $engagement)
                        <li>{{ $engagement->benevole?->compte?->prenom }} {{ $engagement->benevole?->compte?->nom }}</li>
                    @endforeach
                </ul>
            @else
                <p class="muted">Aucun inscrit pour le moment.</p>
            @endif
        </article>
    @empty
        <p class="panel">Cette annonce n’a pas de créneau (mission régulière ou à distance).</p>
    @endforelse

    <a class="btn btn-outline" href="{{ route('missions.mes-missions') }}">Retour à mes missions</a>
</section>
@endsection
