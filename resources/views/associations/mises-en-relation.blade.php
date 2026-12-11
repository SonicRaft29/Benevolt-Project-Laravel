@extends('layouts.app')
@section('title', 'Mises en relation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Espace Asso — {{ $association->nom }}</p>
    <h1>Mises en relation</h1>
    <p class="muted">Les candidatures reçues et les conversations ouvertes par une inscription directe. Les coordonnées personnelles ne sont jamais affichées en dehors de cette messagerie.</p>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    <div class="engagements-liste">
        @forelse ($conversations as $conversation)
            @php
                $candidature = $conversation->candidature;
                $engagement = $candidature?->engagement ?? $conversation->engagement;
                $offre = $engagement?->offre;
                $mission = $offre?->mission;
                $compteB = $conversation->benevole?->compte;
                $nomBenevole = $compteB ? $compteB->prenom.' '.mb_strtoupper(mb_substr($compteB->nom, 0, 1)).'.' : 'Bénévole';
                $adresseLieu = $offre?->lieu ? $offre->lieu->ville.($offre->lieu->rue ? ' · '.$offre->lieu->rue : '') : null;
                $statut = $candidature
                    ? (\App\Models\Candidature::LIBELLES_STATUTS[$candidature->statut] ?? $candidature->statut)
                    : ($engagement?->inscription?->statut === 'ANNULEE' ? 'Inscription annulée' : 'Inscription confirmée');
            @endphp
            <article class="panel engagement-carte">
                <h2>{{ $mission?->titre ?? 'Mission indisponible' }}</h2>
                <p><strong>{{ $nomBenevole }}</strong> · <strong>{{ $statut }}</strong> · <span class="mission-tag">{{ $candidature ? 'Candidature' : 'Inscription directe' }}</span></p>
                @if ($adresseLieu)<p>{{ $adresseLieu }}</p>@elseif ($mission?->modalitepresence === 'DISTANCE')<p>À distance</p>@endif
                @if ($offre?->creneau)<p>@include('partials.date-creneau', ['creneau' => $offre->creneau])</p>@endif
                <p class="muted">Ouverte le {{ $conversation->date_ouverture?->format('d/m/Y à H:i') }}
                    @if ($conversation->archivee) · <span class="mission-tag">Archivée</span>@endif</p>
                @if ($candidature?->message_initial)<p class="profil-texte">« {{ \Illuminate\Support\Str::limit($candidature->message_initial, 200) }} »</p>@endif
                <div class="engagement-liens">
                    <a class="btn btn-outline" href="{{ route('association.mises-en-relation.show', [$association, $conversation]) }}">Lire la conversation</a>
                </div>
            </article>
        @empty<p class="panel">Aucune candidature ni inscription pour le moment.</p>
        @endforelse
    </div>
    {{ $conversations->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('association.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
