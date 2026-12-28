@extends('admin.layout')
@section('title', 'Statistiques - Benevolt')
@section('styles')
    @parent
    <link rel="stylesheet" href="{{ asset('css/statistiques.css') }}">
@endsection
@section('admin-title', 'Statistiques')
@section('admin-description')
    <span id="etat-stats" role="status">Chargement des statistiques…</span>
@endsection
@section('admin-content')
<section id="statistiques" data-source="{{ route('admin.statistiques.donnees') }}" aria-label="Statistiques Benevolt">
    <nav aria-label="Indicateurs" class="stats-nav">
        <a href="#missions">Missions</a>
        <a href="#relations">Mises en relation</a>
        <a href="#participations">Participations</a>
        <a href="#abonnements">Abonnements et CA</a>
    </nav>
    <noscript>Activez JavaScript pour afficher les graphiques interactifs.</noscript>
    <div id="filtres-stats"></div>
    <div id="resultats-stats"></div>
</section>
<script type="module" src="{{ asset('js/statistiques.js') }}"></script>
@endsection
