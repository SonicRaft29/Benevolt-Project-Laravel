@extends('layouts.app')
@section('title', 'Ma conversation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <h1>Ma conversation</h1><h2>{{ $engagement->offre?->mission?->titre }}</h2>
    @if ($conversation->archivee)<p class="profil-visibilite">Conversation archivée. Les messages sont conservés dans votre historique.</p>@endif
    @include('partials.actions-engagement')
    <div class="engagements-liste">
        @forelse ($messages as $message)
            <article class="panel"><p><strong>{{ $message->auteur?->prenom }} {{ $message->auteur?->nom }}</strong> · {{ $message->date_envoye?->format('d/m/Y à H:i') }}</p><p class="profil-texte">{{ $message->contenue }}</p></article>
        @empty<p>Aucun message dans cette conversation.</p>@endforelse
    </div>
    {{ $messages->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('benevole.engagements') }}">Retour à mes engagements</a>
</section>
@endsection
