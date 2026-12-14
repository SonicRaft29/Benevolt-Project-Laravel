@extends('layouts.app')

@section('title', 'Espace personnel Benevolt')

@section('content')
    <section class="dashboard-page" aria-labelledby="dashboard-titre">
        <p class="auth-eyebrow">Personnel Benevolt</p>
        <h1 id="dashboard-titre">Bonjour {{ $compte->prenom }} !</h1>
        <p class="muted">Bienvenue dans votre espace réservé à l’équipe Benevolt.</p>
        <p><a href="{{ route('admin.accueil') }}" class="btn btn-primary">Ouvrir l’administration</a></p>

        <div class="panel auth-panel">
            <h2>Mon compte professionnel</h2>
            <p>{{ $compte->prenom }} {{ $compte->nom }}</p>
            <p>{{ $compte->emailconnexion }}</p>
            <p>Service : {{ $administrateur->service ?: 'Non renseigné' }}</p>
        </div>

        @include('partials.preferences-notifications', ['compte' => $compte])
    </section>
@endsection
