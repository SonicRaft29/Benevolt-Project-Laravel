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
                <article class="panel">
                    <h2>{{ $association->nom }}</h2>
                    @if ($association->numerornaousiren)
                        <p class="muted">RNA / SIREN : {{ $association->numerornaousiren }}</p>
                    @endif
                    <p class="muted">Votre rôle : {{ ucfirst(mb_strtolower($association->pivot->role ?? 'Membre')) }}</p>
                    <a class="btn btn-outline" href="{{ route('missions.index') }}">Consulter les missions</a>
                </article>
            @endforeach
        </div>
    </section>
@endsection
