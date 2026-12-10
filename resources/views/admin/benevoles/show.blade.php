@extends('admin.layout')
@section('admin-title', $compte->prenom.' '.$compte->nom)
@section('admin-description', 'Inscription et profil du bénévole.')
@section('admin-content')
<a class="admin-section-link" href="{{ route('admin.benevoles.index') }}">Retour aux bénévoles</a>
<p><x-image-identite :src="$compte->benevole->photo_url" :nom="$compte->prenom.' '.$compte->nom" :alt="'Photo de profil de '.$compte->prenom" taille="grande" /></p>
<section class="admin-card"><h2>Situation du compte</h2><dl class="admin-details"><dt>Adresse e-mail</dt><dd>{{ $compte->emailconnexion }}</dd><dt>État du compte</dt><dd>@include('admin.partials.statut', ['statut'=>$compte->statut])</dd><dt>E-mail confirmé</dt><dd>{{ $compte->emailvalide ? 'Oui' : 'Non' }}</dd><dt>Inscription</dt><dd>{{ $compte->creele?->format('d/m/Y à H:i') }}</dd><dt>Localisation</dt><dd>{{ $compte->benevole->lieu?->ville ?? 'Non renseignée' }}</dd></dl></section>
@if($compte->validation?->statut === 'EN_ATTENTE')
<section class="admin-card"><h2>Décider de l’inscription</h2><p class="admin-muted">L’approbation ne remplace pas la confirmation de l’adresse e-mail.</p><form method="POST" action="{{ route('admin.benevoles.validation', $compte) }}" class="admin-form">@csrf<div class="field"><label for="motif-validation">Motif (obligatoire en cas de refus)</label><textarea id="motif-validation" name="motif" maxlength="1000">{{ old('motif') }}</textarea></div><div class="admin-actions"><button name="decision" value="APPROUVEE" class="btn btn-primary">Approuver l’inscription</button><button name="decision" value="REFUSEE" class="btn admin-danger">Refuser l’inscription</button></div></form></section>
@elseif($compte->validation)
<section class="admin-card"><h2>Validation de l’inscription</h2>@include('admin.partials.statut', ['statut'=>$compte->validation->statut])<p>{{ $compte->validation->motif }}</p><p class="admin-muted">{{ $compte->validation->traiteele?->format('d/m/Y à H:i') }}</p></section>
@endif
@unless($compte->administrateur()->exists())
<section class="admin-card">
    <h2>Modifier le statut du bénévole</h2>
    <p class="admin-muted">Actif autorise l’accès, Suspendu le bloque temporairement, Refusé refuse le compte et En attente rouvre son examen. Un changement exige un motif et reste dans l’historique.</p>
    @unless($compte->emailvalide)
        <p class="admin-muted">L’adresse e-mail n’est pas confirmée. Pour activer malgré cela, choisissez Actif et autorisez explicitement l’activation manuelle ci-dessous.</p>
    @endunless
    <form method="POST" action="{{ route('admin.benevoles.statut', $compte) }}" class="admin-form">
        @csrf
        @method('PATCH')
        <div class="field">
            <label for="nouveau-statut">Nouveau statut</label>
            <select id="nouveau-statut" name="statut" required>
                @foreach(\App\Models\Compte::STATUTS as $code => $libelle)
                    <option value="{{ $code }}" @selected(old('statut', $compte->statut) === $code)>{{ $libelle }}</option>
                @endforeach
            </select>
        </div>
        @unless($compte->emailvalide)
            <label class="admin-inline-checkbox"><input type="checkbox" name="activer_sans_confirmation_email" value="1" @checked(old('activer_sans_confirmation_email'))><span>J’autorise l’activation manuelle sans e-mail confirmé. Ce choix sera enregistré dans l’historique et ne confirme pas l’adresse.</span></label>
        @endunless
        <div class="field"><label for="motif-statut">Motif du changement</label><textarea id="motif-statut" name="motif" required maxlength="1000">{{ old('motif') }}</textarea></div>
        <button class="btn btn-primary">Enregistrer le statut</button>
    </form>
</section>
<section class="admin-card"><h2>Corriger le profil</h2><form method="POST" action="{{ route('admin.benevoles.update', $compte) }}" class="admin-form">@csrf @method('PATCH')<div class="admin-form-grid"><div class="field"><label for="prenom">Prénom</label><input id="prenom" name="prenom" value="{{ old('prenom', $compte->prenom) }}" required maxlength="150"></div><div class="field"><label for="nom">Nom</label><input id="nom" name="nom" value="{{ old('nom', $compte->nom) }}" required maxlength="150"></div></div><div class="field"><label for="telephone">Téléphone</label><input id="telephone" name="telephone" value="{{ old('telephone', $compte->benevole->telephone) }}" maxlength="10"></div><div class="field"><label for="presentation">Présentation</label><textarea id="presentation" name="presentation" maxlength="3000">{{ old('presentation', $compte->benevole->presentation) }}</textarea></div><div class="field"><label for="motivation">Motivations</label><textarea id="motivation" name="motivation" maxlength="3000">{{ old('motivation', $compte->benevole->motivation) }}</textarea></div><div class="field"><label for="motif-profil">Motif de la correction</label><input id="motif-profil" name="motif" maxlength="1000" required></div><button class="btn btn-primary">Enregistrer les corrections</button></form></section>
<section class="admin-card">
    <h2>Supprimer le compte bénévole</h2>
    <p>Cette suppression retire le compte de la liste et bloque son accès. Ses données et son historique métier sont conservés : ce n’est pas un effacement définitif des données. L’adresse reste réservée au compte.</p>
    <p class="admin-muted">Un compte du personnel ou également lié à une association ne peut pas être supprimé depuis cet écran.</p>
    <form method="POST" action="{{ route('admin.benevoles.destroy', $compte) }}" class="admin-form">
        @csrf
        @method('DELETE')
        <div class="field"><label for="motif-suppression">Motif de la suppression</label><textarea id="motif-suppression" name="motif_suppression" required maxlength="1000">{{ old('motif_suppression') }}</textarea></div>
        <label class="admin-inline-checkbox"><input type="checkbox" name="confirmer_suppression" value="1" required><span>Je confirme la suppression de ce compte bénévole et la désactivation de son accès.</span></label>
        <button class="btn admin-danger">Supprimer le compte</button>
    </form>
</section>
@endunless
@endsection
