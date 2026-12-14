@extends('layouts.app')
@section('title', 'Conversation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Espace Asso — {{ $association->nom }}</p>
    <h1>Conversation</h1>
    <h2>{{ $engagement?->offre?->mission?->titre }}</h2>
    @php
        $compteB = $conversation->benevole?->compte;
        $nomBenevole = $compteB ? $compteB->prenom.' '.$compteB->nom : 'Bénévole';
        $statut = $candidature
            ? (\App\Models\Candidature::LIBELLES_STATUTS[$candidature->statut] ?? $candidature->statut)
            : 'Inscription directe';
    @endphp
    <p class="muted"><strong>{{ $nomBenevole }}</strong> · {{ $statut }}</p>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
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
    @if ($confirmationRejointe && ! $validationParticipation)
        <form method="POST" action="{{ route('association.mises-en-relation.participation', [$association, $conversation]) }}" class="panel">
            @csrf
            <h3>Valider la participation</h3>
            <p class="muted">Vous pouvez confirmer à tout moment que <strong>{{ $nomBenevole }}</strong> a rejoint l’association : sa participation est alors validée.</p>
            <button type="submit" name="reponse" value="REJOINT" class="btn btn-primary">Confirmer que le bénévole a rejoint l’association</button>
        </form>
    @endif
    @if ($validationParticipation)
        <form method="POST" action="{{ route('association.mises-en-relation.participation', [$association, $conversation]) }}" class="panel">
            @csrf
            <h3>Le bénévole a-t-il rejoint la structure ?</h3>
            <p class="muted">Premier échange il y a plus de 15 jours : merci de confirmer la participation (sujet, figure 13).</p>
            <div style="display:flex; gap:0.5rem; flex-wrap:wrap;">
                <button type="submit" name="reponse" value="REJOINT" class="btn btn-primary">Oui, participation validée</button>
                <button type="submit" name="reponse" value="DISCUSSION" class="btn btn-outline">Encore en discussion</button>
                <button type="submit" name="reponse" value="NON" class="btn btn-outline">Non, archiver la candidature</button>
            </div>
        </form>
    @endif
    @if ($accomplieEligible)
        <form method="POST" action="{{ route('association.mises-en-relation.accomplie', [$association, $conversation]) }}" class="panel">
            @csrf
            <h3>Mission accomplie</h3>
            <p class="muted">Déclarez la mission accomplie : le bénévole pourra alors imprimer son attestation de participation.</p>
            <button type="submit" class="btn btn-primary">Déclarer la mission accomplie</button>
        </form>
    @endif
    @if (! $conversation->archivee)
        <form method="POST" action="{{ route('association.mises-en-relation.messages', [$association, $conversation]) }}" class="panel">
            @csrf
            <div class="field">
                <label for="message">Répondre au bénévole</label>
                <textarea id="message" name="message" rows="4" maxlength="2000" required>{{ old('message') }}</textarea>
                @error('message')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary">Envoyer ma réponse</button>
        </form>
        <form method="POST" action="{{ route('association.mises-en-relation.archiver', [$association, $conversation]) }}" class="panel">
            @csrf
            <h3>Archiver la conversation</h3>
            <div class="field">
                <label for="motif">Motif (transmis au bénévole)</label>
                <input type="text" id="motif" name="motif" maxlength="500" required value="{{ old('motif') }}">
                @error('motif')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-outline">Archiver avec ce motif</button>
        </form>
    @endif
    <a class="btn btn-outline" href="{{ route('association.mises-en-relation', $association) }}">Retour aux mises en relation</a>
</section>
@endsection
