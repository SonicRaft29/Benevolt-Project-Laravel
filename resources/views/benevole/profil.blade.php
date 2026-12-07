@extends('layouts.app')

@section('title', 'Mon profil — Benevolt')

@section('content')
    <section class="auth-page profil-page" aria-labelledby="profil-titre">
        <p class="auth-eyebrow">Mon espace bénévole</p>
        <h1 id="profil-titre">Compléter mon profil</h1>
        <p class="muted">Plus votre profil est complet, plus les associations vous trouvent facilement.</p>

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
                    @if ($benevole->photo)
                        <img src="{{ asset('storage/' . $benevole->photo) }}" alt="Votre photo de profil" width="96" height="96">
                    @else
                        <span class="profil-initiales" aria-hidden="true">{{ mb_substr($compte->prenom, 0, 1) }}{{ mb_substr($compte->nom, 0, 1) }}</span>
                    @endif

                    <div class="field">
                        <label for="photo">Photo (JPEG ou PNG, 2 Mo maximum)</label>
                        <input id="photo" name="photo" type="file" accept="image/jpeg,image/png">
                        @error('photo')<p class="field-error">{{ $message }}</p>@enderror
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
                        Nous ne conservons que votre ville et votre code postal, pour vous proposer des missions près de chez vous.
                    </p>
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

                <fieldset class="profil-choix">
                    <legend>Les domaines qui m'intéressent</legend>
                    @foreach ($domaines as $domaine)
                        <label>
                            <input type="checkbox" name="domaines[]" value="{{ $domaine->codedomaine }}"
                                   @checked(in_array($domaine->codedomaine, old('domaines', $domainesChoisis)))>
                            {{ $domaine->libelle }}
                        </label>
                    @endforeach
                </fieldset>

                <fieldset class="profil-choix">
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
            <div class="panel profil-bloc">
                <h2>Mes disponibilités</h2>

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

    <script>
        // Suggestion d'adresse avec l'API de géocodage de l'IGN (ex-API Adresse)
        (function () {
            const champ = document.getElementById('recherche-adresse');
            const liste = document.getElementById('adresse-suggestions');
            let minuteur;

            champ.addEventListener('input', function () {
                clearTimeout(minuteur);
                const texte = champ.value.trim();
                if (texte.length < 3) {
                    liste.hidden = true;
                    return;
                }

                minuteur = setTimeout(async function () {
                    try {
                        const reponse = await fetch('https://data.geopf.fr/geocodage/search?limit=5&q=' + encodeURIComponent(texte));
                        const donnees = await reponse.json();
                        liste.innerHTML = '';

                        (donnees.features || []).forEach(function (resultat) {
                            const p = resultat.properties;
                            const item = document.createElement('li');
                            item.textContent = p.label;
                            item.setAttribute('role', 'option');
                            item.tabIndex = 0;

                            const choisir = function () {
                                document.getElementById('ville').value = p.city;
                                document.getElementById('codepostal').value = p.postcode;
                                document.getElementById('longitude').value = resultat.geometry.coordinates[0];
                                document.getElementById('latitude').value = resultat.geometry.coordinates[1];
                                champ.value = p.label;
                                liste.hidden = true;
                            };
                            item.addEventListener('click', choisir);
                            item.addEventListener('keydown', function (e) {
                                if (e.key === 'Enter') { e.preventDefault(); choisir(); }
                            });
                            liste.appendChild(item);
                        });

                        liste.hidden = liste.children.length === 0;
                    } catch (erreur) {
                        // API injoignable : on peut toujours saisir la ville et le code postal à la main
                        liste.hidden = true;
                    }
                }, 300);
            });

            // Si la ville est modifiée à la main, les anciennes coordonnées ne correspondent plus
            ['ville', 'codepostal'].forEach(function (id) {
                document.getElementById(id).addEventListener('input', function () {
                    document.getElementById('latitude').value = '';
                    document.getElementById('longitude').value = '';
                });
            });
        })();
    </script>
@endsection
