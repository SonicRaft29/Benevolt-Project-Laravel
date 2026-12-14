@extends('layouts.app')

@section('title', 'Mon compte — Benevolt')

@section('content')
    @php($vide = '<span class="muted">Non renseigné</span>')
    <section class="dashboard-page" aria-labelledby="compte-titre">
        <p class="auth-eyebrow">Mon espace bénévole</p>
        <h1 id="compte-titre">Les informations de mon compte</h1>
        <p class="muted">Vérifiez que ces informations sont toujours à jour.</p>

        <div class="dashboard-grid">
            <article class="panel">
                <h2>Identité et connexion</h2>
                <p><strong>Prénom :</strong> {{ $compte->prenom }}</p>
                <p><strong>Nom :</strong> {{ $compte->nom }}</p>
                <p><strong>E-mail de connexion :</strong> {{ $compte->emailconnexion }}
                    @if($compte->emailvalide)
                        <span class="mission-tag">Adresse vérifiée</span>
                    @else
                        <span class="mission-tag">Adresse non vérifiée</span>
                    @endif
                </p>
                <p><strong>Compte créé le :</strong> {{ $compte->creele?->format('d/m/Y') ?? 'Non renseigné' }}</p>
            </article>

            <article class="panel">
                <h2>Mon profil bénévole</h2><p><x-image-identite :src="$benevole->photo_url" :nom="$compte->prenom.' '.$compte->nom" alt="Votre photo de profil" taille="grande" /></p>
                <p><strong>Téléphone :</strong> {!! $benevole->telephone ? e($benevole->telephone) : $vide !!}</p>
                <p><strong>Date de naissance :</strong>
                    {!! $benevole->datenaissance ? e($benevole->datenaissance->format('d/m/Y')) : $vide !!}</p>
                <p><strong>Localité :</strong>
                    @if($benevole->lieu)
                        {{ $benevole->lieu->ville }}@if($benevole->lieu->codepostal) ({{ trim($benevole->lieu->codepostal) }})@endif
                    @else
                        {!! $vide !!}
                    @endif
                </p>
                <p><strong>Disponibilité :</strong>
                    @if($benevole->diponible === null)
                        {!! $vide !!}
                    @else
                        {{ $benevole->diponible ? 'Disponible pour de nouvelles missions' : 'Indisponible pour le moment' }}
                    @endif
                </p>
            </article>

            <article class="panel">
                <h2>Présentation</h2>
                <p>{!! $benevole->presentation ? nl2br(e($benevole->presentation)) : $vide !!}</p>
                <h2>Motivation</h2>
                <p>{!! $benevole->motivation ? nl2br(e($benevole->motivation)) : $vide !!}</p>
            </article>
        </div>

        @include('partials.preferences-notifications', ['compte' => $compte])

        <a class="btn btn-outline" href="{{ route('benevole.dashboard') }}">← Retour à mon espace</a>
    </section>
@endsection
