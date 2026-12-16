@extends('layouts.app')

@section('title', 'Inscription bénévole — Benevolt')

@section('content')
    <section class="auth-page" aria-labelledby="inscription-titre">
        <p class="auth-eyebrow">Rejoignez Benevolt</p>
        <h1 id="inscription-titre">Créer mon compte bénévole</h1>
        <p class="muted">Inscrivez-vous pour vous porter volontaire sur les missions qui vous ressemblent.</p>

        <div class="panel auth-panel">
            <form method="POST" action="{{ route('inscription.store') }}" novalidate>
                @csrf

                <div class="field">
                    <label for="prenom">Prénom</label>
                    <input id="prenom" name="prenom" type="text" value="{{ old('prenom') }}" maxlength="150" autocomplete="given-name" required autofocus
                        @error('prenom') aria-invalid="true" aria-describedby="prenom-erreur" @enderror>
                    @error('prenom')<p id="prenom-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="nom">Nom</label>
                    <input id="nom" name="nom" type="text" value="{{ old('nom') }}" maxlength="150" autocomplete="family-name" required
                        @error('nom') aria-invalid="true" aria-describedby="nom-erreur" @enderror>
                    @error('nom')<p id="nom-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="email">Adresse e-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" maxlength="254" autocomplete="email" placeholder="prenom.nom@mail.com" required
                        @error('email') aria-invalid="true" aria-describedby="email-erreur" @enderror>
                    @error('email')<p id="email-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                    @if ($errors->has('email'))
                        <a href="{{ route('inscription.envoyee') }}">Demander un nouveau lien de confirmation</a>
                    @endif
                </div>

                <div class="field">
                    <label for="password">Mot de passe</label>
                    <input id="password" name="password" type="password" minlength="12" autocomplete="new-password" required
                        aria-describedby="password-aide @error('password') password-erreur @enderror">
                    <p id="password-aide" class="muted">Au moins 12 caractères, avec une majuscule, une minuscule, un chiffre et un symbole.</p>
                    @error('password')<p id="password-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="password_confirmation">Confirmer le mot de passe</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>

                <div class="field field-checkbox">
                    <label>
                        <input type="checkbox" name="majeur" value="1" @checked(old('majeur'))>
                        J'atteste être âgé(e) de 18 ans ou plus.
                    </label>
                    @error('majeur')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="field field-checkbox">
                    <label>
                        <input type="checkbox" name="conditions" value="1" @checked(old('conditions'))>
                        J'accepte les Conditions Générales d'Utilisation et la Politique de confidentialité de Benevolt.
                    </label>
                    @error('conditions')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <p class="muted">Vos données servent à créer votre compte et à vous mettre en relation avec des associations.
                    Elles sont conservées jusqu'à 2 ans après votre dernière activité. Vous pouvez y accéder, les modifier
                    ou les supprimer depuis « Mon compte », ou en écrivant à dpo@benevolt.fr.</p>

                <button type="submit" class="btn btn-primary">Créer mon compte</button>
            </form>

            <p class="muted">Déjà inscrit ? <a href="{{ route('login') }}">Se connecter</a></p>
            @unless ($errors->has('email'))
                <p><a href="{{ route('inscription.envoyee') }}">Je n’ai pas reçu le lien de confirmation</a></p>
            @endunless
        </div>
    </section>
@endsection
