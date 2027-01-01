@extends('layouts.app')

@section('title', 'Benevolt - ' . $mission->titre)

@section('styles')
    <link rel="stylesheet" href="{{ asset('css/mission-detail.css') }}">
@endsection

@section('content')
<div class="missions-page section">

    <a href="{{ route('missions.index') }}" class="btn btn-outline">‹ Retour à la recherche</a>

    @if (session('status'))
        <p class="auth-status" role="status">{{ session('status') }}</p>
    @endif
    @error('engagement')
        <p class="field-error" role="alert">{{ $message }}</p>
    @enderror

    <article class="panel">
        <p class="mission-card-meta">
            {{ $mission->nature === 'PONCTUELLE' ? 'Mission ponctuelle' : 'Mission régulière' }}
            - {{ $mission->modalitepresence === 'DISTANCE' ? 'À distance' : 'En présentiel' }}
        </p>

        <h2 class="intro-title">{{ $mission->titre }}</h2>

<div class="identite-ligne">
            <x-image-identite :src="$mission->association->logo_url" :nom="$mission->association->nom" :alt="'Logo de '.$mission->association->nom" type="logo" taille="grande" />
            <div><p class="intro-text">{{ $mission->association->nom }}</p>
                @if($mission->association->domaine)<span class="mission-tag">{{ $mission->association->domaine->libelle }}</span>@endif
            </div>
        </div>

        <p>
            @foreach($mission->activites as $activite)
                <span class="mission-tag">{{ $activite->libelle }}</span>
            @endforeach
        </p>
        @if ($benevole)
            <form method="POST" action="{{ route('missions.favori', $mission->idmission) }}" style="margin-top: 0.75rem; display: flex; gap: 0.5rem; flex-wrap: wrap;">
                @csrf
                <button type="submit" class="btn btn-outline">{{ $estFavori ? 'Retirer de mes favoris' : 'Ajouter à mes favoris' }}</button>
                <a class="btn btn-outline" href="{{ route('benevole.favoris') }}">Mes favoris</a>
            </form>
        @endif
    </article>

    <article class="panel">
        <h3>Description de la mission</h3>
        <p>{!! nl2br(e($mission->description)) !!}</p>
    </article>
    @php
        $videoMission = \App\Support\Youtube::identifiant($mission->videopresentation);
        $videoYoutube = $videoMission ?? \App\Support\Youtube::identifiant($mission->association->videoPresentation?->ressource);
    @endphp
    @if($videoYoutube)
        <article class="panel video-presentation">
            <h3>{{ $videoMission ? 'Vidéo de présentation de la mission' : 'Vidéo de présentation de l’association' }}</h3>
            <div class="video-cadre"><div class="video-attente">
                <p>Le lecteur YouTube sera chargé uniquement après votre clic. Votre navigateur se connectera alors à YouTube.</p>
                <button class="btn btn-primary" type="button" data-charger-youtube="{{ $videoYoutube }}" data-titre-video="Présentation : {{ $mission->titre }}">Charger la vidéo YouTube</button>
                <noscript><p><a href="https://www.youtube.com/watch?v={{ $videoYoutube }}" target="_blank" rel="noopener noreferrer">Voir la vidéo sur YouTube</a></p></noscript>
            </div></div>
        </article>
    @endif

    <article class="panel">
        <h3>Informations pratiques</h3>

        @if($mission->competencessouhaitees)
            <h4>Savoir-être &amp; savoir-faire</h4>
            <p class="muted">{{ $mission->competencessouhaitees }}</p>
        @endif

        @if($mission->informationspratiques)
            <h4>Sur place</h4>
            <p class="muted">{{ $mission->informationspratiques }}</p>
        @endif

        @if($mission->formationproposee)
            <h4>Formation</h4>
            <p class="muted">{{ $mission->formationproposee }}</p>
        @endif
    </article>

    <article class="panel">
        <h3>En pratique</h3>
        <p><strong>Début :</strong>
            {{ $mission->debutsouhaite ? $mission->debutsouhaite->format('d/m/Y') : 'Dès que possible' }}</p>
        <p><strong>Durée :</strong> {{ $mission->duree ?? 'Non précisée' }}</p>
        <p><strong>Fréquence :</strong> {{ $mission->frequence ?? 'Non précisée' }}</p>
    </article>

    @include('partials.mission-lieux')

    @unless($mission->inscriptiondirecte)
        <article class="panel" id="engagement">
            <h3>Proposer mon aide</h3>
            @foreach ($engagementsCandidats as $engagement)
                @if ($offresChoisies->contains('idoffremission', $engagement->idoffremission))
                    @if ($engagement->offre?->creneau)<p>@include('partials.date-creneau', ['creneau' => $engagement->offre->creneau])</p>@endif
                    @include('partials.actions-engagement', ['retour' => 'mission'])
                    @if ($engagement->candidature?->idconversation)<p><a class="btn btn-outline" href="{{ route('benevole.engagements.conversation', $engagement) }}">Voir la conversation</a></p>@endif
                @endif
            @endforeach
            @if($dejaCandidat)
                @if ($mission->sensible && $engagementsCandidats->whereIn('idoffremission', $offresChoisies->pluck('idoffremission'))->contains(fn ($e) => $e->candidature && ! $e->candidature->date_transmise))
                    <p class="muted">Vous avez déjà proposé votre aide pour cette mission. Votre candidature doit être examinée par Benevolt avant sa transmission à l’association.</p>
                @else
                    <p class="muted">Vous avez déjà proposé votre aide pour cette mission. L’association vous répondra par message.</p>
                @endif
            @elseif ($mission->modalitepresence === 'PRESENTIEL' && ! $lieuChoisi)
                <p class="muted">Choisissez d’abord un lieu pour proposer votre aide.</p>
                <a class="btn btn-outline" href="#localites">Choisir un lieu</a>
            @elseif ($offresChoisies->isEmpty())
                <p class="muted">Aucune offre n’est encore disponible pour proposer votre aide.</p>
            @elseif($benevole)
                <p class="muted">Présentez-vous en quelques mots : votre message sera transmis à {{ $mission->association->nom }}{{ $mission->sensible ? ' après examen de votre candidature par Benevolt' : '' }}.</p>
                @php
                    $compteFormulaire = auth()->user();
                @endphp
                <p class="muted">Envoyé au nom de {{ $compteFormulaire->prenom }} {{ $compteFormulaire->nom }} ({{ $compteFormulaire->emailconnexion }}) — ces informations proviennent de votre compte bénévole.</p>
                <form method="POST" action="{{ route('missions.candidater', $mission->idmission) }}">
                    @csrf
                    @if($lieuChoisi)<input type="hidden" name="lieu" value="{{ $lieuChoisi }}">@endif
                    @php
                        $offresCandidatables = $offresChoisies->filter(fn ($o) => ! in_array($o->idoffremission, $offresCandidate) && ! $o->creneau?->fin_creneau->isPast());
                    @endphp
                    @if ($offresCandidatables->count() === 1)
                        <input type="hidden" name="offre" value="{{ $offresCandidatables->first()->idoffremission }}">
                    @elseif ($offresCandidatables->isNotEmpty())
                        <div class="field mission-candidature-choix">
                            <label for="offre-candidature">Créneau souhaité</label>
                            <select name="offre" id="offre-candidature" required>
                                <option value="">Choisir un créneau</option>
                                @foreach ($offresCandidatables as $offre)
                                    <option value="{{ $offre->idoffremission }}" @selected((int) old('offre') === (int) $offre->idoffremission)>
                                        @if ($offre->creneau) @include('partials.date-creneau', ['creneau' => $offre->creneau]) @else {{ $offre->lieu?->ville }} @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field">
                        <label for="message">Votre message</label>
                        <textarea id="message" name="message" rows="5" maxlength="2000" required
                            @error('message') aria-invalid="true" aria-describedby="message-erreur" @enderror>{{ old('message') }}</textarea>
                        @error('message')<p id="message-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    @if ($offresCandidatables->isNotEmpty())
                        <button type="submit" class="btn btn-primary">Envoyer mon message</button>
                    @else
                        <p class="muted">Aucun créneau ouvert ne permet actuellement de proposer votre aide.</p>
                    @endif
                </form>
            @else
                <p class="muted">Connectez-vous avec votre compte bénévole pour écrire à l’association.</p>
                <a class="btn btn-primary" href="{{ route('login') }}">Me connecter</a>
            @endif
        </article>
    @else
        <span id="engagement"></span>
    @endunless

</div>
@endsection
