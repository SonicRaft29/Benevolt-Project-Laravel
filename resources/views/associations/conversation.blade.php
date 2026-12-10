@extends('layouts.app')
@section('title', 'Conversation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Espace Asso — {{ $association->nom }}</p>
    <h1>Conversation</h1>
    <h2>{{ $candidature->engagement?->offre?->mission?->titre }}</h2>
    @php
        $compteB = $conversation->benevole?->compte;
        $nomBenevole = $compteB ? $compteB->prenom.' '.$compteB->nom : 'Bénévole';
    @endphp
    <p class="muted">Candidature de <strong>{{ $nomBenevole }}</strong> · {{ \App\Models\Candidature::LIBELLES_STATUTS[$candidature->statut] ?? $candidature->statut }}</p>
    @if ($conversation->archivee)
        @php
            $motifArchivage = $conversation->motifarchivage ? ' : '.$conversation->motifarchivage : '';
        @endphp
        <p class="profil-visibilite">Conversation archivée{{ $motifArchivage }}. Les messages sont conservés.</p>
    @endif
    <div class="engagements-liste">
        @forelse ($messages as $message)
            <article class="panel"><p><strong>{{ $message->auteur?->prenom }} {{ $message->auteur?->nom }}</strong> · {{ $message->date_envoye?->format('d/m/Y à H:i') }}</p><p class="profil-texte">{{ $message->contenue }}</p></article>
        @empty<p>Aucun message dans cette conversation.</p>@endforelse
    </div>
    {{ $messages->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('association.mises-en-relation', $association) }}">Retour aux mises en relation</a>
</section>
@endsection
