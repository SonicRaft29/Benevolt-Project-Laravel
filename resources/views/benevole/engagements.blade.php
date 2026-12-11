@extends('layouts.app')
@section('title', 'Mes engagements — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Mon espace bénévole</p><h1>Mes engagements</h1>
    <p class="muted">Retrouvez vos inscriptions et candidatures. Vous pouvez libérer votre place jusqu’à la veille d’un créneau ou retirer une candidature en cours.</p>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    @if ($errors->any())<div class="panel" role="alert"><ul>@foreach ($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach</ul></div>@endif
    <div class="engagements-liste">
        @forelse ($engagements as $engagement)
            @php
                $offre = $engagement->offre;
                $mission = $offre?->mission;
                $estInscription = $engagement->inscription !== null;
                $statut = $estInscription ? $engagement->inscription->statut : $engagement->candidature?->statut;
                $libelles = $estInscription
                    ? ['CONFIRMEE' => 'Inscription confirmée', 'ANNULEE' => 'Inscription annulée']
                    : \App\Models\Candidature::LIBELLES_STATUTS;
            @endphp
            <article class="panel engagement-carte">
                <h2>{{ $mission?->titre ?? 'Mission indisponible' }}</h2>
                <p class="muted">{{ $mission?->association?->nom }}</p>
                <p><strong>{{ $engagement->participation?->date_accomplie ? 'Mission accomplie' : ($libelles[$statut] ?? 'Engagement enregistré') }}</strong></p>
                @if ($offre?->lieu)<p>{{ $offre->lieu->ville }} · {{ $offre->lieu->rue }}</p>@elseif ($mission?->modalitepresence === 'DISTANCE')<p>À distance</p>@endif
                @if ($offre?->creneau)<p>@include('partials.date-creneau', ['creneau' => $offre->creneau])</p>@endif
                @if ($engagement->inscription?->date_annulation)<p class="muted">Annulée le {{ $engagement->inscription->date_annulation->format('d/m/Y à H:i') }}.</p>@endif
                @if ($estInscription && $statut === 'CONFIRMEE' && ! $engagement->participation?->date_accomplie && ! $engagement->peutSeDesinscrire())<p class="muted">La désinscription n’est plus disponible : la veille du créneau est passée.</p>@endif
                @include('partials.actions-engagement')
                <div class="engagement-liens">
                    @php
                        $conversation = $engagement->relationLoaded('conversation') ? $engagement->conversation : null;
                        $conversation = $conversation ?? $engagement->candidature?->conversation;
                    @endphp
                    @if ($conversation)<a class="btn btn-outline" href="{{ route('benevole.engagements.conversation', $engagement) }}">Voir la conversation</a>@endif
                    @if ($engagement->participation?->date_accomplie)<a class="btn btn-outline" href="{{ route('benevole.engagements.attestation', $engagement) }}">Attestation de participation</a>@endif
                    @if ($mission?->statut === 'PUBLIEE' && $mission->association?->statutverification === 'VERIFIEE')
                        <a class="btn btn-outline" href="{{ route('missions.show', ['mission' => $mission, 'lieu' => $mission->modalitepresence === 'PRESENTIEL' ? $offre->idlieu : null]) }}#localites">Voir la mission</a>
                    @else<p class="muted">Cette annonce n’est plus publique. Votre historique reste accessible ici.</p>@endif
                </div>
            </article>
        @empty<p class="panel">Vous n’avez pas encore d’inscription ou de candidature.</p>@endforelse
    </div>
    {{ $engagements->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('benevole.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
