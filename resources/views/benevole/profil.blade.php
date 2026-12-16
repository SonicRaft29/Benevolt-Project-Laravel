@extends('layouts.app')

@section('title', 'Mon profil — Benevolt')

@section('content')
    <section class="auth-page profil-page" aria-labelledby="profil-titre">
        <p class="auth-eyebrow">Mon espace bénévole</p>
        <h1 id="profil-titre">Compléter mon profil</h1>
        <p class="muted">Plus votre profil est complet, plus les associations vous trouvent facilement.</p>

        @include('partials.completion-profil')
        <p class="profil-visibilite" role="status">{{ $benevole->diponible ? 'Votre profil est visible des associations vérifiées.' : 'Vous êtes indisponible : votre profil est masqué dans la communauté et les suggestions.' }}</p>

        @if (session('status'))
            <p class="auth-status" role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <div class="panel" role="alert">
                <p><strong>Le formulaire contient des erreurs :</strong></p>
                <ul>
                    @foreach ($errors->all() as $erreur)
                        <li>{{ $erreur }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('benevole.profil.update') }}" enctype="multipart/form-data" novalidate>
            @csrf
            @method('PUT')

            {{-- Photo et coordonnées --}}
            <div class="panel profil-bloc">
                <h2>Ma photo et mes coordonnées</h2>

                <div class="profil-photo">
<x-image-identite :src="$benevole->photo_url" :nom="$compte->prenom.' '.$compte->nom" alt="Votre photo de profil" taille="grande" />

                    <div class="field">
                        <label for="photo">Photo (JPEG ou PNG, 5 Mo maximum)</label>
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png">
                        @error('photo')<p class="field-error">{{ $message }}</p>@enderror
                        @if ($benevole->photo)
                            <label><input type="checkbox" name="supprimer_photo" value="1" @checked(old('supprimer_photo'))> Retirer ma photo actuelle</label>
                            <p class="muted">Si vous choisissez une nouvelle photo, elle remplacera l’ancienne.</p>
                        @endif
                    </div>
                </div>

                <div class="field">
                    <label for="telephone">Téléphone</label>
                    <input id="telephone" name="telephone" type="tel" value="{{ old('telephone', $benevole->telephone) }}"
                           placeholder="06 12 34 56 78" autocomplete="tel">
                    @error('telephone')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="recherche-adresse">Mon adresse</label>
                    <input id="recherche-adresse" type="text" autocomplete="off" placeholder="Tapez votre adresse ou votre ville"
                           aria-describedby="adresse-aide" aria-controls="adresse-suggestions">
                    <ul id="adresse-suggestions" class="profil-suggestions" role="listbox" hidden></ul>
                    <p id="adresse-aide" class="muted">
                        La rue et les coordonnées précises restent privées. Seule votre commune apparaît dans la communauté.
                    </p>
                </div>

                <div class="field">
                    <label for="rue">Numéro et rue</label>
                    <input id="rue" name="rue" type="text" autocomplete="address-line1" maxlength="255" value="{{ old('rue', $lieu->rue ?? '') }}">
                    @error('rue')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="profil-ligne">
                    <div class="field">
                        <label for="ville">Ville</label>
                        <input id="ville" name="ville" type="text" maxlength="255" value="{{ old('ville', $lieu->ville ?? '') }}">
                        @error('ville')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="codepostal">Code postal</label>
                        <input id="codepostal" name="codepostal" type="text" inputmode="numeric" maxlength="5"
                               value="{{ old('codepostal', $lieu->codepostal ?? '') }}">
                        @error('codepostal')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <input type="hidden" id="latitude" name="latitude" value="{{ old('latitude', $lieu->latitude ?? '') }}">
                <input type="hidden" id="longitude" name="longitude" value="{{ old('longitude', $lieu->longitude ?? '') }}">
            </div>

            {{-- Présentation --}}
            <div class="panel profil-bloc">
                <h2>Qui suis-je ?</h2>

                <div class="field">
                    <label for="presentation">Quelques mots sur vous</label>
                    <textarea id="presentation" name="presentation" rows="4" maxlength="2000">{{ old('presentation', $benevole->presentation) }}</textarea>
                    @error('presentation')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="motivation">Mes motivations</label>
                    <textarea id="motivation" name="motivation" rows="4" maxlength="2000">{{ old('motivation', $benevole->motivation) }}</textarea>
                    @error('motivation')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>

            {{-- Envies --}}
            <div class="panel profil-bloc">
                <h2>Mes envies de bénévolat</h2>

                <fieldset class="profil-choix" id="domaines">
                    <legend>Les domaines qui m'intéressent</legend>
                    @foreach ($domaines as $domaine)
                        <label>
                            <input type="checkbox" name="domaines[]" value="{{ $domaine->codedomaine }}"
                                   @checked(in_array($domaine->codedomaine, old('domaines', $domainesChoisis)))>
                            {{ $domaine->libelle }}
                        </label>
                    @endforeach
                </fieldset>

                <fieldset class="profil-choix" id="activites">
                    <legend>Les activités que j'aimerais faire</legend>
                    @foreach ($activites as $activite)
                        <label>
                            <input type="checkbox" name="activites[]" value="{{ $activite->codeactivite }}"
                                   @checked(in_array($activite->codeactivite, old('activites', $activitesChoisies)))>
                            {{ $activite->libelle }}
                        </label>
                    @endforeach
                </fieldset>
            </div>

            {{-- Disponibilités --}}
            <div class="panel profil-bloc" id="disponibilites">
                <h2>Mes disponibilités</h2>

                <div class="profil-dispos-cadre" tabindex="0" role="region" aria-label="Disponibilités par période et par jour">
                <table class="profil-dispos">
                    <thead>
                        <tr>
                            <th scope="col"><span class="sr-only">Moment</span></th>
                            @foreach ($jours as $libelleJours)
                                <th scope="col">{{ $libelleJours }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($periodes as $codePeriode => $libellePeriode)
                            <tr>
                                <th scope="row">{{ $libellePeriode }}</th>
                                @foreach ($jours as $codeJours => $libelleJours)
                                    @php($valeur = $codePeriode . '_' . $codeJours)
                                    <td>
                                        <input type="checkbox" name="disponibilites[]" value="{{ $valeur }}"
                                               aria-label="{{ $libellePeriode }}, {{ mb_strtolower($libelleJours) }}"
                                               @checked(in_array($valeur, old('disponibilites', $disponibilites)))>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <div class="field">
                    <input type="hidden" name="disponible" value="0">
                    <label>
                        <input type="checkbox" name="disponible" value="1" @checked(old('disponible', $benevole->diponible ?? true))>
                        Je suis disponible pour de nouvelles missions
                    </label>
                    <p class="muted">Si vous décochez cette case, votre profil n'est plus visible des associations.</p>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Enregistrer mon profil</button>
            <a href="{{ route('benevole.dashboard') }}" class="btn btn-outline">Retour à mon espace</a>
        </form>
    </section>

    <script src="{{ asset('js/profil.js') }}" defer></script>

@endsection
