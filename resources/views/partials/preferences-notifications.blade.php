<article class="panel" aria-labelledby="prefs-notifications-titre">
    <h2 id="prefs-notifications-titre">E-mails informatifs</h2>
    <p class="muted">Benevolt vous informe par e-mail à chaque étape importante : inscription, connexion,
        modification de profil, nouveau message, candidature, mise en relation, rappels, décisions…
        Décochez les envois que vous ne souhaitez plus recevoir.</p>

    <form method="POST" action="{{ route('compte.notifications.update') }}" novalidate>
        @csrf
        @method('PUT')

        @foreach (\App\Models\PreferenceNotification::TYPES as $type => $libelle)
            <div class="field">
                <label>
                    <input type="checkbox" name="preferences[]" value="{{ $type }}" @checked($compte->accepteNotification($type))>
                    {{ $libelle }}
                </label>
            </div>
        @endforeach
        @error('preferences')<p class="field-error">{{ $message }}</p>@enderror

        <button class="btn btn-primary" type="submit">Enregistrer mes préférences</button>
    </form>
</article>
