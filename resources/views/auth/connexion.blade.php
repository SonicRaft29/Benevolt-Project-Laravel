@extends('layouts.app')

@section('title', 'Connexion — Benevolt')

@section('content')
    @php($espaceChoisi = old('espace', $espace))
    <section class="auth-page" aria-labelledby="connexion-titre">
        <p class="auth-eyebrow">Heureux de vous retrouver</p>
        <h1 id="connexion-titre">Connectez-vous à votre espace</h1>
        <p class="muted">Bénévoles, associations et personnel Benevolt : choisissez votre espace pour vous connecter.</p>

        <div class="panel auth-panel">
            @if (session('status'))
                <p class="auth-status" role="status">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('login.store') }}">
                @csrf
                <fieldset class="auth-spaces">
                    <legend>Je me connecte en tant que</legend>
                    <label><input type="radio" name="espace" value="benevole" @checked($espaceChoisi === 'benevole')> Bénévole</label>
                    <label><input type="radio" name="espace" value="association" @checked($espaceChoisi === 'association')> Association</label>
                    <label><input type="radio" name="espace" value="personnel" @checked($espaceChoisi === 'personnel')> Personnel Benevolt</label>
                </fieldset>
                @error('espace')<p class="field-error" role="alert">{{ $message }}</p>@enderror

                <div class="field">
                    <label for="email">Adresse e-mail</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" maxlength="254" required autofocus
                        @error('email') aria-invalid="true" aria-describedby="email-erreur" @enderror>
                    @error('email')<p id="email-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <div class="field">
                    <label for="password">Mot de passe</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                        @error('password') aria-invalid="true" aria-describedby="password-erreur" @enderror>
                    @error('password')<p id="password-erreur" class="field-error" role="alert">{{ $message }}</p>@enderror
                </div>

                <button class="btn btn-primary auth-submit" type="submit">Me connecter</button>
            </form>
            <p><a href="{{ route('inscription.envoyee') }}">Compte bénévole : je n’ai pas reçu le lien de confirmation</a></p>
        </div>
        <section class="panel auth-registration" aria-labelledby="inscription-titre">
            <h2 id="inscription-titre">Pas encore de compte ?</h2>
            <p class="muted">Rejoignez Benevolt pour vous engager ou trouver des bénévoles.</p>
            <div class="auth-registration-links">
                <a class="btn btn-outline" href="{{ route('inscription') }}">Créer mon compte bénévole</a>
                <a class="btn btn-outline" href="{{ route('association.register') }}">Inscrire mon association</a>
            </div>
            <p class="muted auth-staff-note">Personnel Benevolt : utilisez le compte fourni par votre responsable. Les comptes des services internes ne sont pas ouverts à l’inscription publique.</p>
        </section>
        <a class="auth-back" href="{{ route('missions.index') }}">← Découvrir les missions</a>
    </section>
@endsection
