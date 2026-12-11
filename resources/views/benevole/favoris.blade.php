@extends('layouts.app')
@section('title', 'Mes favoris — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Mon espace bénévole</p>
    <h1>Mes favoris</h1>
    <p class="muted">Les annonces que vous avez ajoutées à vos favoris pour les retrouver facilement.</p>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    <div class="engagements-liste">
        @forelse ($missions as $mission)
            <article class="panel engagement-carte">
                <h2>{{ $mission->titre }}</h2>
                <p class="muted">{{ $mission->association?->nom }} · {{ $mission->nature === 'PONCTUELLE' ? 'Ponctuelle' : 'Régulière' }} · {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : 'En présentiel' }}</p>
                <p class="muted">Statut : {{ \App\Models\Mission::STATUTS[$mission->statut] ?? $mission->statut }}</p>
                <div class="engagement-liens">
                    @if ($mission->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE')
                        <a class="btn btn-outline" href="{{ route('missions.show', $mission->idmission) }}">Voir la mission</a>
                    @endif
                    <form method="POST" action="{{ route('missions.favori', $mission->idmission) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline">Retirer des favoris</button>
                    </form>
                </div>
            </article>
        @empty
            <p class="panel">Aucune mission en favori. Ajoutez-en depuis la page d’une mission (« Ajouter à mes favoris »).</p>
        @endforelse
    </div>
    {{ $missions->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('benevole.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
