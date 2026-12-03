@extends('layouts.app')

@section('title', 'Connexion — Benevolt')

@section('content')
    @php($espaceChoisi = old('espace', $espace))
    <section class="auth-page" aria-labelledby="connexion-titre">
        <p class="auth-eyebrow">Heureux de vous retrouver</p>
        <h1 id="connexion-titre">Connectez-vous à votre espace</h1>
        <p class="muted">Retrouvez votre tableau de bord bénévole ou association.</p>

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
        </div>
        <p>Vous représentez une association ? <a class="auth-back" href="{{ route('association.register') }}">Créer son compte</a></p>
        <a class="auth-back" href="{{ route('missions.index') }}">← Découvrir les missions</a>
    </section>
@endsection
