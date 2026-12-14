@php($nomPublic = $profil->compte->prenom.' '.mb_substr($profil->compte->nom, 0, 1).'.')
<div class="identite-ligne">
    <x-image-identite :src="$profil->photo_url" :nom="$nomPublic" :alt="'Photo de '.$nomPublic" taille="grande" />
    <h2>{{ $nomPublic }}</h2>
</div>
@if ($profil->compte->creele && $profil->compte->creele->between(now()->subMonth(), now()))
    <p class="profil-badge">Nouveau bénévole</p>
@endif
<p class="muted">{{ $profil->lieu?->ville ?: 'Commune non renseignée' }}</p>
