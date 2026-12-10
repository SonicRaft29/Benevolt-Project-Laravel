@extends('layouts.app')
@section('title', 'Mises en relation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Espace Asso — {{ $association->nom }}</p>
    <h1>Mises en relation</h1>
    <p class="muted">Les candidatures reçues pour vos annonces. Chaque candidature ouvre une conversation avec le bénévole ; les coordonnées personnelles ne sont jamais affichées en dehors de cette messagerie.</p>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    <div class="engagements-liste">
        @forelse ($candidatures as $candidature)
            @php
                $conversation = $candidature->conversation;
                $offre = $candidature->engagement?->offre;
                $mission = $offre?->mission;
                $compteB = $conversation?->benevole?->compte;
                $nomBenevole = $compteB ? $compteB->prenom.' '.mb_strtoupper(mb_substr($compteB->nom, 0, 1)).'.' : 'Bénévole';
            @endphp
            <article class="panel engagement-carte">
                <h2>{{ $mission?->titre ?? 'Mission indisponible' }}</h2>
                <p><strong>{{ $nomBenevole }}</strong> · <strong>{{ \App\Models\Candidature::LIBELLES_STATUTS[$candidature->statut] ?? $candidature->statut }}</strong></p>
                @php
                    $adresseLieu = $offre?->lieu ? $offre->lieu->ville.($offre->lieu->rue ? ' · '.$offre->lieu->rue : '') : null;
                @endphp
                @if ($adresseLieu)<p>{{ $adresseLieu }}</p>@elseif ($mission?->modalitepresence === 'DISTANCE')<p>À distance</p>@endif
                @if ($offre?->creneau)<p>@include('partials.date-creneau', ['creneau' => $offre->creneau])</p>@endif
                <p class="muted">Reçue le {{ $conversation?->date_ouverture?->format('d/m/Y à H:i') ?? $candidature->date_transmise?->format('d/m/Y à H:i') }}
                    @if ($conversation?->archivee) · <span class="mission-tag">Archivée</span>@endif</p>
                @if ($candidature->message_initial)<p class="profil-texte">« {{ \Illuminate\Support\Str::limit($candidature->message_initial, 200) }} »</p>@endif
                <div class="engagement-liens">
                    <a class="btn btn-outline" href="{{ route('association.mises-en-relation.show', [$association, $conversation]) }}">Lire la conversation</a>
                </div>
            </article>
        @empty<p class="panel">Aucune candidature reçue pour le moment.</p>
        @endforelse
    </div>
    {{ $candidatures->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('association.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
