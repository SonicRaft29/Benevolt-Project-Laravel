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
                    <div class="identite-ligne"><x-image-identite :src="$association->logo_url" :nom="$association->nom" :alt="'Logo de '.$association->nom" type="logo" taille="grande" /><h2>{{ $association->nom }}</h2></div>
                    @if ($association->numerornaousiren)
                        <p class="muted">RNA / SIREN : {{ $association->numerornaousiren }}</p>
                    @endif
                    <p class="muted">Votre rôle : {{ ucfirst(mb_strtolower($role)) }}</p>

                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; margin-top: 1rem;">
                        @if ($peutCreerMission)
                            <a class="btn btn-outline" href="{{ route('association.engagements', $association) }}">Suivi des engagements</a>
                            <a class="btn btn-outline" href="{{ route('association.mises-en-relation', $association) }}">Mises en relation</a>
                            <a class="btn btn-outline" href="{{ route('association.benevoles.index', $association) }}">Trouver des bénévoles</a>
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
                    @if($verifiee && in_array($role, ['PROPRIETAIRE', 'ADMINISTRATEUR'], true))
                        <details class="logo-edition">
                            <summary>Modifier le logo</summary>
                            <form method="POST" action="{{ route('association.logo.update', $association) }}" enctype="multipart/form-data">
                                @csrf @method('PUT')
                                <label for="logo-{{ $association->idassociation }}">Logo (JPEG, PNG ou WebP, 5 Mo maximum)</label>
                                <input id="logo-{{ $association->idassociation }}" name="logo" type="file" accept="image/jpeg,image/png,image/webp" required>
                                @error('logo')<p class="field-error">{{ $message }}</p>@enderror
                                <button class="btn btn-outline">Enregistrer le logo</button>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
        </div>

        @include('partials.preferences-notifications', ['compte' => $compte])
    </section>
@endsection
