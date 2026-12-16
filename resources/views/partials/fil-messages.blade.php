<div class="fil-messages">
    @forelse ($messages as $message)
        @php($estAuteur = (int) $message->idcompte === (int) auth()->id())
        <article @class(['fil-message', 'fil-message--moi' => $estAuteur])>
            <header>
                <strong>{{ $message->auteur?->prenom }} {{ $message->auteur?->nom }}@if ($estAuteur) (vous)@endif</strong>
                <time datetime="{{ $message->date_envoye?->toAtomString() }}">{{ $message->date_envoye?->format('d/m/Y à H:i') }}</time>
            </header>
            <p class="profil-texte">{{ $message->contenue }}</p>
        </article>
    @empty
        <p class="muted">Aucun message dans cette conversation.</p>
    @endforelse
</div>
{{ $messages->onEachSide(1)->links('partials.pagination') }}
