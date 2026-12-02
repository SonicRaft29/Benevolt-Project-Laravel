@extends('layouts.app')

@section('title', 'Inscrire mon association — Benevolt')

@section('content')
    <section class="registration-page" aria-labelledby="inscription-titre">
        <p class="auth-eyebrow">Rejoignez l’Espace Asso</p>
        <h1 id="inscription-titre">Créez le compte de votre association</h1>
        <p class="muted">Renseignez votre numéro RNA, les informations de votre association et vos identifiants de représentant.</p>

        @if ($errors->any())
            <div class="registration-errors" role="alert" tabindex="-1">
                <p><strong>Votre inscription n’a pas pu être enregistrée.</strong></p>
                <ul>
                    @foreach ($errors->messages() as $field => $messages)
                        <li><a href="#{{ $field }}">{{ $messages[0] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('association.register.store') }}" class="registration-form">
            @csrf
            <fieldset class="panel registration-section">
                <legend>1. Votre association</legend>
                <div class="registration-grid">
                    <div class="field">
                        <label for="rna">Numéro RNA *</label>
                        <input id="rna" name="rna" value="{{ old('rna') }}" maxlength="10" pattern="[Ww][0-9]{9}" placeholder="W123456789" required
                            aria-describedby="rna-aide{{ $errors->has('rna') ? ' rna-erreur' : '' }}" @error('rna') aria-invalid="true" @enderror>
                        <small id="rna-aide" class="muted">La lettre W suivie de 9 chiffres. Saisissez les informations de l’association ci-dessous.</small>
                        @error('rna')<p class="field-error" id="rna-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="nom_association">Nom de l’association *</label>
                        <input id="nom_association" name="nom_association" value="{{ old('nom_association') }}" maxlength="150" autocomplete="organization" required
                            @error('nom_association') aria-invalid="true" aria-describedby="nom_association-erreur" @enderror>
                        @error('nom_association')<p class="field-error" id="nom_association-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field registration-wide">
                        <label for="codedomaine">Domaine d’activité *</label>
                        <select id="codedomaine" name="codedomaine" required @error('codedomaine') aria-invalid="true" aria-describedby="codedomaine-erreur" @enderror>
                            <option value="">Choisir un domaine</option>
                            @foreach ($domaines as $domaine)
                                <option value="{{ $domaine->codedomaine }}" @selected(old('codedomaine') === $domaine->codedomaine)>{{ $domaine->libelle }}</option>
                            @endforeach
                        </select>
                        @error('codedomaine')<p class="field-error" id="codedomaine-erreur">{{ $message }}</p>@enderror
                        @if ($domaines->isEmpty())<p class="field-error">Aucun domaine n’est disponible. Contactez l’équipe du site avant de vous inscrire.</p>@endif
                    </div>
                    <div class="field registration-wide">
                        <label for="rue">Adresse de l’association (facultatif)</label>
                        <input id="rue" name="rue" value="{{ old('rue') }}" maxlength="255" autocomplete="street-address"
                            @error('rue') aria-invalid="true" aria-describedby="rue-erreur" @enderror>
                        @error('rue')<p class="field-error" id="rue-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="codepostal">Code postal *</label>
                        <input id="codepostal" name="codepostal" value="{{ old('codepostal') }}" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" autocomplete="postal-code" required
                            @error('codepostal') aria-invalid="true" aria-describedby="codepostal-erreur" @enderror>
                        @error('codepostal')<p class="field-error" id="codepostal-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="ville">Ville *</label>
                        <input id="ville" name="ville" value="{{ old('ville') }}" maxlength="255" autocomplete="address-level2" required
                            @error('ville') aria-invalid="true" aria-describedby="ville-erreur" @enderror>
                        @error('ville')<p class="field-error" id="ville-erreur">{{ $message }}</p>@enderror
                    </div>
                </div>
            </fieldset>

            <fieldset class="panel registration-section">
                <legend>2. Vos coordonnées de représentant</legend>
                <div class="registration-grid">
                    <div class="field">
                        <label for="prenom">Prénom *</label>
                        <input id="prenom" name="prenom" value="{{ old('prenom') }}" maxlength="150" autocomplete="given-name" required
                            @error('prenom') aria-invalid="true" aria-describedby="prenom-erreur" @enderror>
                        @error('prenom')<p class="field-error" id="prenom-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="nom">Nom *</label>
                        <input id="nom" name="nom" value="{{ old('nom') }}" maxlength="150" autocomplete="family-name" required
                            @error('nom') aria-invalid="true" aria-describedby="nom-erreur" @enderror>
                        @error('nom')<p class="field-error" id="nom-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field registration-wide">
                        <label for="email">Adresse e-mail de connexion *</label>
                        <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" autocomplete="username" required
                            @error('email') aria-invalid="true" aria-describedby="email-erreur" @enderror>
                        @error('email')<p class="field-error" id="email-erreur">{{ $message }}</p>@enderror
                    </div>
                </div>
            </fieldset>

            <fieldset class="panel registration-section">
                <legend>3. Sécurisez votre compte</legend>
                <p class="muted" id="password-aide">Au moins 12 caractères avec une majuscule, une minuscule, un chiffre et un caractère spécial.</p>
                <div class="registration-grid">
                    <div class="field">
                        <label for="password">Mot de passe *</label>
                        <input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required
                            aria-describedby="password-aide{{ $errors->has('password') ? ' password-erreur' : '' }}" @error('password') aria-invalid="true" @enderror>
                        @error('password')<p class="field-error" id="password-erreur">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirmer le mot de passe *</label>
                        <input id="password_confirmation" name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required>
                    </div>
                </div>
                <label class="registration-checkbox" for="representant">
                    <input id="representant" name="representant" type="checkbox" value="1" @checked(old('representant')) required
                        @error('representant') aria-invalid="true" aria-describedby="representant-erreur" @enderror>
                    <span>Je confirme être habilité à représenter cette association. *</span>
                </label>
                @error('representant')<p class="field-error" id="representant-erreur">{{ $message }}</p>@enderror
            </fieldset>

            <p class="muted">* Champs obligatoires</p>
            <button type="submit" class="btn btn-primary" @disabled($domaines->isEmpty())>Créer le compte de mon association</button>
        </form>

        <p class="registration-login">Déjà inscrit ? <a class="auth-back" href="{{ route('login', ['espace' => 'association']) }}">Me connecter à l’Espace Asso</a></p>
    </section>
@endsection
