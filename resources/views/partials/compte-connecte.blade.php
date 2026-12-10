@auth
    @php($utilisateurConnecte = auth()->user())
    <a class="entete-compte" href="{{ route('dashboard') }}" aria-label="Mon espace, connecté en tant que {{ $utilisateurConnecte->prenom }} {{ $utilisateurConnecte->nom }}">
        <x-image-identite :src="$utilisateurConnecte->benevole?->photo_url" :nom="$utilisateurConnecte->prenom.' '.$utilisateurConnecte->nom" :alt="'Photo de profil de '.$utilisateurConnecte->prenom" taille="petite" />
        <span><strong>{{ $utilisateurConnecte->prenom }}</strong><small>Mon tableau de bord</small></span>
    </a>
@endauth
