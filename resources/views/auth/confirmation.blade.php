@extends('layouts.app')
@section('title', 'Confirmation de votre adresse — Benevolt')
@section('content')
<section class="auth-page" aria-labelledby="titre-confirmation">
    <p class="auth-eyebrow">Compte bénévole</p>
    <h1 id="titre-confirmation">Confirmer mon adresse e-mail</h1>
    <div class="panel auth-panel">
        @if (session('creation'))
            <p>Votre compte a été créé avec l’adresse <strong>{{ session('email') }}</strong>. Vous n’avez pas besoin de vous réinscrire.</p>
        @endif
        <div role="status">
            @if ($lienInvalide ?? false)
                <p>Ce lien est invalide ou a expiré. Demandez un nouveau lien ci-dessous.</p>
            @endif
            @switch(session('confirmation'))
                @case('local')
                    <p>Mode de test local. L’envoi vers cette boîte est désactivé. Demandez au responsable du site de configurer l’envoi des confirmations.</p>
                    @break
                @case('erreur')
                    <p class="field-error">L’envoi du lien a échoué. Réessayez dans une minute sans recréer votre compte.</p>
                    @break
                @case('attente')
                    <p>Une demande vient d’être faite. Patientez une minute avant de réessayer.</p>
                    @break
                @case('envoi')
                    <p>{{ session('creation') ? 'Un lien de confirmation a été envoyé.' : 'Si un compte bénévole attend une confirmation à cette adresse, vous recevrez un nouveau lien.' }} Le lien est valable 60 minutes. Pensez à vérifier vos courriers indésirables.</p>
                    @break
            @endswitch
        </div>
        <form method="POST" action="{{ route('inscription.renvoyer') }}">
            @csrf
            <div class="field">
                <label for="email">Adresse utilisée lors de l’inscription</label>
                <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email', session('email')) }}" maxlength="254" required>
                @error('email')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary">Renvoyer le lien de confirmation</button>
        </form>
        <p class="muted">Après confirmation, l’équipe Benevolt peut encore devoir valider votre compte.</p>
        <a href="{{ route('login') }}">Me connecter</a>
    </div>
</section>
@endsection
