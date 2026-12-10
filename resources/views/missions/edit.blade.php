@extends('layouts.app')
@section('title', 'Modifier une mission - Benevolt')
@section('content')
<section class="section"><h1>Modifier votre annonce</h1><p class="muted">Les modifications d’une annonce publiée nécessitent une nouvelle modération. Pour préserver les inscriptions existantes, sa nature, ses lieux et ses créneaux restent inchangés.</p>
@if($errors->any())<div class="panel" role="alert"><ul>@foreach($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ route('missions.update',$mission) }}" class="panel">@csrf @method('PUT')
    <div class="field"><label for="titre">Titre</label><input id="titre" name="titre" value="{{ old('titre',$mission->titre) }}" required maxlength="255"></div>
    @foreach(['description'=>'Description','competencessouhaitees'=>'Compétences souhaitées','informationspratiques'=>'Informations pratiques','formationproposee'=>'Formation proposée'] as $champ=>$libelle)<div class="field"><label for="{{ $champ }}">{{ $libelle }}</label><textarea id="{{ $champ }}" name="{{ $champ }}" rows="4" @required($champ==='description')>{{ old($champ,$mission->$champ) }}</textarea></div>@endforeach
    @foreach(['duree'=>'Durée','frequence'=>'Fréquence'] as $champ=>$libelle)<div class="field"><label for="{{ $champ }}">{{ $libelle }}</label><input id="{{ $champ }}" name="{{ $champ }}" value="{{ old($champ,$mission->$champ) }}" maxlength="255"></div>@endforeach
    <div class="field"><label for="videopresentation">Vidéo de présentation (YouTube, facultatif)</label><input id="videopresentation" name="videopresentation" type="url" maxlength="2048" value="{{ old('videopresentation',$mission->videopresentation) }}"></div>
    <div class="field"><label for="statut">Enregistrement</label><select id="statut" name="statut"><option value="BROUILLON">Conserver en brouillon</option><option value="EN_ATTENTE_MODERATION" @selected(old('statut')==='EN_ATTENTE_MODERATION')>Soumettre à la modération</option></select></div>
    <div class="admin-actions" style="margin-top:20px"><button class="btn btn-primary">Enregistrer</button><a href="{{ route('missions.mes-missions') }}" class="btn btn-outline">Retour à mes missions</a></div>
</form></section>
@endsection
