@extends('admin.layout')
@section('admin-title', 'Bonjour '.auth()->user()->prenom)
@section('admin-description', 'Retrouvez les dossiers et les outils accessibles à votre service.')
@section('admin-content')
<div class="admin-grid">
    @forelse($chiffres as $chiffre)
        <a class="admin-card admin-stat" href="{{ route($chiffre['route'], $chiffre['parametres'] ?? []) }}"><strong>{{ $chiffre['nombre'] }}</strong><span>{{ $chiffre['titre'] }}</span></a>
    @empty
        <div class="admin-card"><h2>Aucune rubrique attribuée</h2><p>Votre service n’est pas reconnu. Contactez un administrateur général pour faire vérifier votre accès.</p></div>
    @endforelse
</div>
<section class="admin-card" style="margin-top:20px"><h2>Un dossier, le bon interlocuteur</h2><p>Engagement accompagne les bénévoles. Diffusion vérifie les structures et modère leurs annonces. Le service juridique rend les avis nécessaires sur les missions sensibles. La Comptabilité suit les abonnements.</p><p class="admin-muted">Les rubriques disponibles dans votre menu correspondent à vos autorisations. Une décision doit rester explicable et être associée à un motif lorsqu’il est demandé.</p></section>
@endsection
