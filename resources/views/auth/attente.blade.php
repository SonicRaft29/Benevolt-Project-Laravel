@extends('layouts.app')

@php
    $titre = match ($etat) {
        'email' => 'Confirmez votre adresse e-mail',
        'validation' => 'Inscription en attente de validation',
        'actif' => 'Votre compte est actif',
        default => 'Activation à vérifier',
    };
@endphp
@section('title', $titre . ' — Benevolt')

@section('content')
<section class="auth-page" aria-labelledby="titre-suivi">
    <p class="auth-eyebrow">Suivi de mon inscription bénévole</p>
    <h1 id="titre-suivi">{{ $titre }}</h1>
    <div class="panel auth-panel">
        <p class="auth-status">Compte créé pour <strong>{{ $compte->emailconnexion }}</strong></p>
        @if ($etat === 'email')
            <p>Ouvrez le dernier e-mail de Benevolt et cliquez sur « Confirmer mon adresse ». Le lien est valable une heure.</p>
            <p class="muted">Si vous ne le trouvez pas, vérifiez vos courriers indésirables ou demandez un nouveau lien.</p>
            <form method="POST" action="{{ route('inscription.renvoyer') }}">
                @csrf
                <input type="hidden" name="email" value="{{ $compte->emailconnexion }}">
                <button class="btn btn-primary auth-submit" type="submit">Renvoyer le lien de confirmation</button>
            </form>
        @elseif ($etat === 'validation')
            <p><strong>Adresse e-mail confirmée.</strong> Le service Engagement doit maintenant approuver votre inscription avant que vous puissiez accéder à votre espace.</p>
            <p class="muted">Vous n’avez rien à refaire. Vous pouvez fermer cette page et revenir plus tard en vous connectant.</p>
        @elseif ($etat === 'actif')
            <p>Votre inscription est validée. Vous pouvez maintenant accéder à votre espace bénévole.</p>
        @else
            <p>Votre adresse est confirmée, mais votre compte n’est pas encore accessible. Contactez l’équipe Benevolt pour vérifier votre dossier.</p>
        @endif
        <div class="auth-registration-links">
            @if ($etat === 'actif')
                <a class="btn btn-primary" href="{{ route('login') }}">Me connecter</a>
            @else
                <a class="btn {{ $etat === 'email' ? 'btn-outline' : 'btn-primary' }}" href="{{ route('inscription.attente') }}">Actualiser mon statut</a>
                <a class="btn btn-outline" href="{{ route('missions.index') }}">Découvrir les missions</a>
            @endif
        </div>
    </div>
    @if ($etat !== 'actif')
        <a class="auth-back" href="{{ route('login') }}">← Retour à la connexion</a>
    @endif
</section>
@endsection
