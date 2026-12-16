<article class="panel prefs-mail" aria-labelledby="prefs-notifications-titre">
    <h2 id="prefs-notifications-titre">E-mails informatifs</h2>
    <p class="muted">Choisissez les e-mails que vous souhaitez recevoir, puis enregistrez vos préférences.</p>

    <form method="POST" action="{{ route('compte.notifications.update') }}" novalidate>
        @csrf
        @method('PUT')

        @php
            $types = \App\Models\PreferenceNotification::TYPES;
            $compteEtMessages = array_flip(['inscription', 'connexion', 'profil', 'message', 'decision']);
            $groupes = [
                'Compte et échanges' => array_intersect_key($types, $compteEtMessages),
                'Missions et candidatures' => array_diff_key($types, $compteEtMessages),
            ];
        @endphp
        <div class="prefs-mail-groupes">
            @foreach ($groupes as $titreGroupe => $options)
                <fieldset>
                    <legend>{{ $titreGroupe }}</legend>
                    @foreach ($options as $type => $libelle)
                        <label class="prefs-mail-option">
                            <span>{{ $libelle }}</span>
                            <input type="checkbox" role="switch" name="preferences[]" value="{{ $type }}" @checked($compte->accepteNotification($type))>
                        </label>
                    @endforeach
                </fieldset>
            @endforeach
        </div>
        @error('preferences')<p class="field-error" role="alert">{{ $message }}</p>@enderror

        <div class="prefs-mail-actions">
            <button class="btn btn-primary" type="submit">Enregistrer mes préférences</button>
        </div>
    </form>
</article>
