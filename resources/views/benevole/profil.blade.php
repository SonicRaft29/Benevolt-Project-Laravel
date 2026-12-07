@extends('layouts.app')

@section('title', 'Mon profil bénévole — Benevolt')

@section('content')
    @php
        $valeur = function ($champ, $defaut = '') {
            $v = old($champ, $defaut);
            return is_scalar($v) ? (string) $v : '';
        };
        $choix = function ($champ, $defaut) {
            $v = old($champ, session()->hasOldInput() ? [] : $defaut);
            return is_array($v) ? $v : [];
        };
        $domainesChoisis = $choix('domaines', $benevole->domainesPreferes->pluck('codedomaine')->all());
        $activitesChoisies = $choix('activites', $benevole->activitesPreferees->pluck('codeactivite')->all());
        $creneauxChoisis = $choix('disponibilites', $benevole->disponibilites->map(fn ($d) => $d->jours.'|'.$d->periode)->all());
    @endphp

    <section class="profile-page" aria-labelledby="profil-titre">
        <div class="profile-heading">
            @if ($photoDisponible)
                <img class="profile-avatar" src="{{ route('benevole.profile.photo', ['benevole' => $benevole->idbenevole, 'v' => sha1($benevole->photo)]) }}" alt="Votre photo de profil" width="96" height="96">
            @else
                <span class="profile-avatar profile-initials" aria-hidden="true">{{ mb_strtoupper(mb_substr($compte->prenom, 0, 1).mb_substr($compte->nom, 0, 1)) }}</span>
            @endif
            <div>
                <p class="auth-eyebrow">Mon espace bénévole</p>
                <h1 id="profil-titre">Mon profil</h1>
                <p>{{ $compte->prenom }} {{ $compte->nom }}</p>
                <p class="muted">Présentez-vous et précisez vos envies pour faciliter les rencontres avec les associations.</p>
            </div>
        </div>

        @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <div class="registration-errors" role="alert">
                <p><strong>Votre profil n’a pas été enregistré. Vérifiez les champs suivants :</strong></p>
                <ul>
                    @foreach ($errors->messages() as $champ => $messages)
                        <li><a href="#{{ strtok($champ, '.') }}">{{ $messages[0] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form class="profile-form" method="POST" action="{{ route('benevole.profile.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')

            <fieldset class="panel profile-section">
                <legend>Ma photo</legend>
                <div class="field">
                    <label for="photo">Ajouter ou remplacer ma photo</label>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-aide{{ $errors->has('photo') ? ' photo-erreur' : '' }}" @error('photo') aria-invalid="true" @enderror>
                    <small id="photo-aide" class="muted">JPG, PNG ou WebP · 2 Mo maximum · 4 000 pixels maximum de côté.</small>
                    @error('photo')<p id="photo-erreur" class="field-error">{{ $message }}</p>@enderror
                </div>
                @if ($benevole->photo)
                    <label class="profile-option" for="supprimer_photo">
                        <input type="checkbox" id="supprimer_photo" name="supprimer_photo" value="1" @checked($valeur('supprimer_photo', '0') === '1')>
                        <span>Supprimer ma photo actuelle</span>
                    </label>
                @endif
            </fieldset>

            <fieldset class="panel profile-section">
                <legend>Mes coordonnées</legend>
                <div class="profile-grid">
                    <div class="field">
                        <label for="telephone">Téléphone</label>
                        <input type="tel" id="telephone" name="telephone" value="{{ $valeur('telephone', $benevole->telephone) }}" autocomplete="tel" placeholder="06 12 34 56 78" maxlength="30" @error('telephone') aria-invalid="true" aria-describedby="telephone-erreur" @enderror>
                        @error('telephone')<p id="telephone-erreur" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field profile-wide">
                        <label for="rue">Adresse</label>
                        <input id="rue" name="rue" value="{{ $valeur('rue', $benevole->lieu?->rue) }}" autocomplete="street-address" maxlength="255" @error('rue') aria-invalid="true" aria-describedby="rue-erreur" @enderror>
                        @error('rue')<p id="rue-erreur" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="codepostal">Code postal</label>
                        <input id="codepostal" name="codepostal" value="{{ $valeur('codepostal', $benevole->lieu?->codepostal) }}" autocomplete="postal-code" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" @error('codepostal') aria-invalid="true" aria-describedby="codepostal-erreur" @enderror>
                        @error('codepostal')<p id="codepostal-erreur" class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="ville">Ville</label>
                        <input id="ville" name="ville" value="{{ $valeur('ville', $benevole->lieu?->ville) }}" autocomplete="address-level2" maxlength="255" @error('ville') aria-invalid="true" aria-describedby="ville-erreur" @enderror>
                        @error('ville')<p id="ville-erreur" class="field-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <p class="muted">Vous pouvez laisser l’adresse vide. Si vous la renseignez, indiquez au moins la ville et le code postal.</p>
            </fieldset>

            <fieldset class="panel profile-section">
                <legend>Quelques mots sur vous</legend>
                <div class="field">
                    <label for="presentation">Ma présentation</label>
                    <textarea id="presentation" name="presentation" rows="4" maxlength="2000" placeholder="Vos centres d’intérêt, vos expériences, ce que vous aimez partager…" @error('presentation') aria-invalid="true" aria-describedby="presentation-erreur" @enderror>{{ $valeur('presentation', $benevole->presentation) }}</textarea>
                    @error('presentation')<p id="presentation-erreur" class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="motivation">Mes motivations</label>
                    <textarea id="motivation" name="motivation" rows="4" maxlength="2000" placeholder="Qu’est-ce qui vous donne envie de devenir bénévole ?" @error('motivation') aria-invalid="true" aria-describedby="motivation-erreur" @enderror>{{ $valeur('motivation', $benevole->motivation) }}</textarea>
                    @error('motivation')<p id="motivation-erreur" class="field-error">{{ $message }}</p>@enderror
                </div>
                <p class="muted">2 000 caractères maximum par champ.</p>
            </fieldset>

            <fieldset class="panel profile-section">
                <legend>Mes envies de bénévolat</legend>
                <h2 id="domaines">Les causes qui m’intéressent</h2>
                <div class="profile-checklist">
                    @forelse ($domaines as $domaine)
                        <label class="profile-option"><input type="checkbox" name="domaines[]" value="{{ $domaine->codedomaine }}" @checked(in_array($domaine->codedomaine, $domainesChoisis, true))><span>{{ $domaine->libelle }}</span></label>
                    @empty
                        <p class="muted">Aucun domaine proposé pour le moment.</p>
                    @endforelse
                </div>
                <h2 id="activites">Les activités qui me plaisent</h2>
                <div class="profile-checklist">
                    @forelse ($activites as $activite)
                        <label class="profile-option"><input type="checkbox" name="activites[]" value="{{ $activite->codeactivite }}" @checked(in_array($activite->codeactivite, $activitesChoisies, true))><span>{{ $activite->libelle }}</span></label>
                    @empty
                        <p class="muted">Aucune activité proposée pour le moment.</p>
                    @endforelse
                </div>
            </fieldset>

            <fieldset class="panel profile-section">
                <legend>Mes disponibilités</legend>
                <input type="hidden" name="disponible" value="0">
                <label class="profile-option" for="disponible">
                    <input type="checkbox" id="disponible" name="disponible" value="1" @checked($valeur('disponible', $benevole->diponible ? '1' : '0') === '1')>
                    <span>Je suis disponible pour de nouvelles missions.</span>
                </label>
                <p class="muted" id="disponibilites">Cochez vos créneaux habituels. Ils restent enregistrés si vous vous indiquez temporairement indisponible.</p>
                <div class="profile-schedule-wrap">
                    <table class="profile-schedule">
                        <caption class="profile-sr-only">Mes jours et périodes de disponibilité</caption>
                        <thead><tr><th scope="col">Jour</th>@foreach ($periodes as $libelle)<th scope="col">{{ $libelle }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($jours as $jour)
                                <tr>
                                    <th scope="row">{{ $jour }}</th>
                                    @foreach ($periodes as $periode => $libelle)
                                        <td><label><span class="profile-sr-only">{{ $jour }}, {{ $libelle }}</span><input type="checkbox" name="disponibilites[]" value="{{ $jour.'|'.$periode }}" @checked(in_array($jour.'|'.$periode, $creneauxChoisis, true))></label></td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </fieldset>

            <div class="profile-actions">
                <button type="submit" class="btn btn-primary">Enregistrer mon profil</button>
                <a class="btn btn-outline" href="{{ route('benevole.dashboard') }}">Retour au tableau de bord</a>
            </div>
        </form>
    </section>
@endsection
