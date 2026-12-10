@extends('layouts.app')

@section('title', 'Espace Asso — Benevolt')

@section('content')
    <section class="dashboard-page" aria-labelledby="dashboard-titre">
        <p class="auth-eyebrow">Espace Asso</p>
        <h1 id="dashboard-titre">Bonjour {{ $compte->prenom }} !</h1>
        <p class="muted">Retrouvez les associations auxquelles votre compte est rattaché.</p>

        @if (session('status'))
            <p class="auth-status" role="status">{{ session('status') }}</p>
        @endif

        <div class="dashboard-grid">
            @foreach ($associations as $association)
                @php
                    $role = strtoupper($association->pivot->role ?? 'MEMBRE');
                    $verifiee = $association->statutverification === 'VERIFIEE';
                    $peutCreerMission = $verifiee && in_array($role, ['PROPRIETAIRE', 'REFERENT', 'ADMINISTRATEUR'], true);
                @endphp

                <article class="panel">
                    <h2>{{ $association->nom }}</h2>
                    @if ($association->numerornaousiren)
                        <p class="muted">RNA / SIREN : {{ $association->numerornaousiren }}</p>
                    @endif
                    <p class="muted">Votre rôle : {{ ucfirst(mb_strtolower($role)) }}</p>

                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 1rem;">
                        @if ($peutCreerMission)
                            <a class="btn btn-primary"
                               href="{{ route('missions.create', ['association' => $association->idassociation]) }}">
                                Créer une mission
                            </a>
                        @endif
                        @if ($verifiee && $peutCreerMission)
                        <a class="btn btn-outline"
                           href="{{ route('missions.mes-missions', ['association' => $association->idassociation]) }}">
                            Gérer mes missions
                        </a>
                        @elseif (! $verifiee)
                            <a class="btn btn-outline" href="{{ route('association.attente') }}">Suivre la vérification</a>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endsection
