@extends('layouts.app')

@section('title', 'Mon espace bénévole — Benevolt')

@section('content')
    <section class="dashboard-page" aria-labelledby="dashboard-titre">
        <p class="auth-eyebrow">Mon espace bénévole</p>
        <h1 id="dashboard-titre">Bonjour {{ $compte->prenom }} !</h1>
        <p class="muted">Bienvenue sur votre tableau de bord.</p>
        @include('partials.completion-profil')
        <p class="profil-visibilite">{{ $compte->benevole->diponible ? 'Votre profil est visible des associations vérifiées.' : 'Votre profil est masqué : vous êtes actuellement indisponible.' }}</p>
        <div class="dashboard-grid">
            <article class="panel"><h2>Mes engagements</h2><p>Consultez vos inscriptions et candidatures, libérez une place ou retirez votre candidature.</p><a class="btn btn-primary" href="{{ route('benevole.engagements') }}">Voir mes engagements</a></article>
            <article class="panel">
                <h2>Mon compte</h2><p><x-image-identite :src="$compte->benevole?->photo_url" :nom="$compte->prenom.' '.$compte->nom" alt="Votre photo de profil" taille="grande" /></p>
                <p>{{ $compte->prenom }} {{ $compte->nom }}</p>
                <p class="muted">{{ $compte->emailconnexion }}</p>
                <a class="btn btn-outline" href="{{ route('benevole.compte') }}">Voir mes informations</a>
            </article>
            <article class="panel">
                <h2>Une mission qui me ressemble</h2>
                <p>Découvrez les missions proposées par les associations et trouvez votre prochain engagement.</p>
                <a class="btn btn-primary" href="{{ route('missions.index') }}">Explorer les missions</a>
            </article>
                        <article class="panel">
                <h2>Mon profil</h2>
                <p>Ajoutez une photo, vos envies et vos disponibilités pour que les associations vous trouvent.</p>
                <a class="btn btn-primary" href="{{ route('benevole.profil') }}">Compléter mon profil</a>
            </article>
            <article class="panel">
                <h2>Mes dernières mises en relation</h2>
                @forelse ($misesEnRelation as $engagement)
                    @php
                        $m = $engagement->offre?->mission;
                        $statut = $engagement->inscription?->statut ?? $engagement->candidature?->statut;
                        $libelles = $engagement->inscription
                            ? ['CONFIRMEE' => 'Inscription confirmée', 'ANNULEE' => 'Inscription annulée']
                            : \App\Models\Candidature::LIBELLES_STATUTS;
                    @endphp
                    <p><strong>{{ $m?->titre }}</strong> — {{ $engagement->participation?->date_accomplie ? 'Mission accomplie' : ($libelles[$statut] ?? $statut) }} <span class="muted">({{ $engagement->date_creation?->format('d/m/Y') }})</span></p>
                @empty
                    <p class="muted">Aucune candidature ni inscription pour le moment.</p>
                @endforelse
                <a class="btn btn-outline" href="{{ route('benevole.engagements') }}">Voir mes engagements</a>
            </article>
            <article class="panel">
                <h2>Missions suggérées</h2>
                @forelse ($suggestions as $mission)
                    <p><a href="{{ route('missions.show', $mission->idmission) }}">{{ $mission->titre }}</a> <span class="muted">— {{ $mission->association?->nom }}</span></p>
                @empty
                    <p class="muted">Aucune suggestion pour le moment.</p>
                @endforelse
            </article>
            <article class="panel">
                <h2>Mes favoris</h2>
                <p>Retrouvez les annonces enregistrées dans vos favoris.</p>
                <a class="btn btn-outline" href="{{ route('benevole.favoris') }}">Voir mes favoris</a>
            </article>
        </div>
    </section>
@endsection
