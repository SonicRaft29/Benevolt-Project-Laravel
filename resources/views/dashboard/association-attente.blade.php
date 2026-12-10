@extends('layouts.app')

@section('title', 'Vérification de votre association — Benevolt')

@section('content')
<section class="auth-page" aria-labelledby="attente-titre">
    <p class="auth-eyebrow">Espace Asso</p>
    <h1 id="attente-titre">Vérification de votre association</h1>
    <p class="muted">Bonjour {{ $compte->prenom }}, retrouvez ici le suivi de votre inscription.</p>
    @if(session('status'))
        <p class="auth-status" role="status">{{ session('status') }}</p>
    @endif
    @foreach($associations as $association)
        <article class="panel auth-panel">
            <div class="identite-ligne"><x-image-identite :src="$association->logo_url" :nom="$association->nom" :alt="'Logo de '.$association->nom" type="logo" /><h2>{{ $association->nom }}</h2></div>
            <p class="muted">RNA / SIREN : {{ $association->numerornaousiren }}</p>
            @if($association->statutverification === 'EN_ATTENTE')
                <h3>Votre association est en attente de vérification</h3>
                <p>Le service Diffusion de Benevolt doit vérifier l’identité de votre structure. Vous n’avez pas besoin de créer un nouveau compte.</p>
            @elseif($association->statutverification === 'REFUSEE')
                <h3>La vérification a été refusée</h3>
                <p>Consultez la décision reçue de Benevolt et rapprochez-vous du service Diffusion pour connaître la suite à donner.</p>
            @elseif($association->statutverification === 'SUSPENDUE')
                <h3>Votre association est suspendue</h3>
                <p>La gestion de ses missions est bloquée. Rapprochez-vous du service Diffusion pour faire le point sur sa situation.</p>
            @else
                <h3>La vérification de votre association est nécessaire</h3>
                <p>Votre structure doit être validée par le service Diffusion avant de pouvoir proposer des missions.</p>
            @endif
            <p><strong>La création, la modification et la soumission de missions sont indisponibles tant que votre association n’est pas vérifiée.</strong></p>
        </article>
    @endforeach
    <p>Après validation de votre inscription, vous pourrez accéder à votre espace associatif. Vos annonces resteront soumises à la modération avant leur publication.</p>
    <p><a class="btn btn-primary" href="{{ route('association.attente') }}">Actualiser mon statut</a></p>
    @if($compte->peutAcceder('association'))
        <p><a class="btn btn-outline" href="{{ route('association.dashboard') }}">Accéder à mes associations vérifiées</a></p>
    @endif
</section>
@endsection
