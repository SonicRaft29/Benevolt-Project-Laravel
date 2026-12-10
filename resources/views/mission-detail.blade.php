@extends('layouts.app')

@section('title', 'Benevolt - ' . $mission->titre)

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

    {{-- HISTOIRE 8 : choix de la localité, créneaux et places restantes --}}
    <article class="panel" id="localites">

        @if($mission->modalitepresence === 'DISTANCE')
            <h3>Mission à distance</h3>
            <p class="muted">Cette mission se réalise depuis chez vous.</p>
        @else
            <h3>Choisir une localité</h3>
            <p>
                @foreach($localites as $lieu)
                    @php
                        $dept = $lieu->departement ?: ($lieu->codepostal ? substr(trim($lieu->codepostal), 0, 2) : null);
                    @endphp
                    <a href="{{ route('missions.show', ['mission' => $mission->idmission, 'lieu' => $lieu->idlieu]) }}#localites"
                       class="btn {{ (int) $lieuChoisi === (int) $lieu->idlieu ? 'btn-primary' : 'btn-outline' }}">
                        {{ $lieu->ville }}@if($dept) ({{ $dept }})@endif
                    </a>
                @endforeach
            </p>
        @endif

        @if($mission->modalitepresence === 'DISTANCE' || $lieuChoisi)

            @if($mission->nature === 'PONCTUELLE')
                <h4>Créneaux</h4>
                <ul>
                    @forelse($offresChoisies as $offre)
                        @if($offre->creneau)
                            @php $places = $offre->placesRestantes(); @endphp
                            <li>
                                Le {{ $offre->creneau->debut_creneau->format('d/m/Y') }}
                                de {{ $offre->creneau->debut_creneau->format('H\hi') }}
                                à {{ $offre->creneau->fin_creneau->format('H\hi') }}
                                —
                                @if($offre->creneau->fin_creneau->isPast())
                                    <span class="muted">Créneau terminé</span>
                                @elseif($places === null)
                                    <strong>Places illimitées</strong>
                                @elseif($places === 0)
                                    <strong>Complet</strong>
                                @else
                                    <strong>{{ $places }} {{ $places > 1 ? 'places restantes' : 'place restante' }}</strong>
                                @endif

                                @if($mission->inscriptiondirecte && ! $offre->creneau->fin_creneau->isPast() && $places !== 0)
                                    @if(in_array($offre->idoffremission, $offresInscrit))
                                        <span class="mission-tag">Vous êtes inscrit(e)</span>
                                    @elseif($benevole)
                                        <form method="POST" action="{{ route('missions.inscrire', $mission->idmission) }}" style="display:inline">
                                            @csrf
                                            <input type="hidden" name="offre" value="{{ $offre->idoffremission }}">
                                            @if($lieuChoisi)<input type="hidden" name="lieu" value="{{ $lieuChoisi }}">@endif
                                            <button type="submit" class="btn btn-primary">M’inscrire</button>
                                        </form>
                                    @else
                                        <a class="btn btn-outline" href="{{ route('login') }}">Me connecter pour m’inscrire</a>
                                    @endif
                                @endif
                            </li>
                        @endif
                    @empty
                        <li class="muted">Aucun créneau pour cette localité.</li>
                    @endforelse
                </ul>
            @else
                <h4>Mission régulière</h4>
                <p class="muted">
                    Pas de créneau précis : cette mission se déroule
                    {{ $mission->frequence ? 'selon la fréquence suivante : ' . $mission->frequence : 'sur la durée indiquée' }}.
                </p>
                @php $places = $offresChoisies->first()?->placesRestantes(); @endphp
                @if($places !== null)
                    <p><strong>{{ $places }} {{ $places > 1 ? 'places restantes' : 'place restante' }}</strong></p>
                @endif
            @endif

        @else
            <p class="muted">Sélectionnez une localité pour afficher les créneaux disponibles.</p>
        @endif

    </article>

    @unless($mission->inscriptiondirecte)
        <article class="panel" id="engagement">
            <h3>Proposer mon aide</h3>
            @if($dejaCandidat)
                <p class="muted">Vous avez déjà proposé votre aide pour cette mission. L’association vous répondra par message.</p>
            @elseif($benevole)
                <p class="muted">Présentez-vous en quelques mots : votre message sera transmis à {{ $mission->association->nom }}.</p>
                <form method="POST" action="{{ route('missions.candidater', $mission->idmission) }}">
                    @csrf
                    @if($lieuChoisi)<input type="hidden" name="lieu" value="{{ $lieuChoisi }}">@endif
                    <div class="field">
                        <label for="message">Votre message</label>
                        <textarea id="message" name="message" rows="5" maxlength="2000" required
                            @error('message') aria-invalid="true" aria-describedby="message-erreur" @enderror>{{ old('message') }}</textarea>
                        @error('message')<p id="message-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="btn btn-primary">Envoyer mon message</button>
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