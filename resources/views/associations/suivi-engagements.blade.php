@extends('layouts.app')
@section('title', 'Suivi des engagements — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">{{ $association->nom }}</p><h1>Suivi des engagements</h1>
    <p class="muted">Consultez les désinscriptions et retraits de candidature concernant vos missions.</p>
    <div class="engagements-liste">
        @forelse ($evenements as $evenement)
            <article class="panel">
                <p class="auth-eyebrow">{{ $evenement->type === 'DESINSCRIPTION' ? 'Désinscription' : 'Retrait de candidature' }}</p>
                <h2>{{ $evenement->engagement?->offre?->mission?->titre ?? 'Mission indisponible' }}</h2>
                <p><strong>{{ $evenement->acteur?->prenom }} {{ $evenement->acteur?->nom }}</strong> · {{ $evenement->creele->format('d/m/Y à H:i') }}</p>
                <p>{{ $evenement->texte }}</p>
                @if ($evenement->engagement?->offre?->lieu)<p class="muted">{{ $evenement->engagement->offre->lieu->ville }} · {{ $evenement->engagement->offre->lieu->rue }}</p>@endif
            </article>
        @empty<p class="panel">Aucun retrait à afficher pour vos missions.</p>@endforelse
    </div>
    {{ $evenements->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('association.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
