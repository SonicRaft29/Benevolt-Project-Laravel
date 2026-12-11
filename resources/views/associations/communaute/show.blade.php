@extends('layouts.app')
@section('title', 'Profil bénévole — Benevolt')
@section('content')
<section class="communaute-page">
    <p class="auth-eyebrow">Communauté bénévole · {{ $association->nom }}</p>
    <h1>Profil bénévole</h1>
    <article class="panel">
        @include('associations.communaute.identite')
        <h2>Quelques mots sur moi</h2><p class="profil-texte">{{ $profil->presentation ?: 'Présentation non renseignée.' }}</p>
        <h2>Mes motivations</h2><p class="profil-texte">{{ $profil->motivation ?: 'Motivations non renseignées.' }}</p>
        <h2>Mes envies de bénévolat</h2>
        <p><strong>Domaines :</strong> {{ $profil->domaines->pluck('libelle')->join(', ') ?: 'Non précisés' }}</p>
        <p><strong>Activités :</strong> {{ $profil->activites->pluck('libelle')->join(', ') ?: 'Non précisées' }}</p>
        <h2>Mes disponibilités</h2>
        <ul>@forelse ($profil->disponibilites as $disponibilite)
            <li>{{ $periodes[$disponibilite->periode] ?? 'Moment non précisé' }}, {{ mb_strtolower($jours[$disponibilite->jours] ?? 'jours non précisés') }}</li>
        @empty<li>Disponibilités non précisées.</li>@endforelse</ul>
    </article>
    <a class="btn btn-outline" href="{{ route('association.benevoles.index', $association) }}">Retour à la communauté</a>
</section>
@endsection
