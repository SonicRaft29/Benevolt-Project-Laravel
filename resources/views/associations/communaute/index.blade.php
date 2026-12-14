@extends('layouts.app')
@section('title', 'Trouver des bénévoles — Benevolt')
@section('content')
<section class="communaute-page">
    <p class="auth-eyebrow">{{ $association->nom }}</p>
    <h1>{{ $mission ? 'Bénévoles suggérés pour votre mission' : 'Trouver des bénévoles' }}</h1>
    @if ($mission)
        <p>Pour « {{ $mission->titre }} », ces profils correspondent aux types d’activité{{ $mission->modalitepresence === 'DISTANCE' ? '.' : ' et à une commune de la mission.' }}</p>
        <a href="{{ route('association.benevoles.index', $association) }}">Voir toute la communauté</a>
    @else
        <p class="muted">Découvrez les envies et disponibilités des bénévoles actuellement disponibles.</p>
    @endif
    @if ($errors->any())
        <div class="auth-status" role="alert"><ul>@foreach ($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach</ul></div>
    @endif
    <form method="GET" action="{{ route('association.benevoles.index', $association) }}" class="panel communaute-filtres">
        @if ($mission)<input type="hidden" name="mission" value="{{ $mission->idmission }}">@endif
        <div class="field"><label for="ville">Ville ou code postal</label><input id="ville" name="ville" value="{{ request('ville') }}" placeholder="Ex. Annecy ou 74000" maxlength="255"></div>
        <div class="field"><label for="domaine">Domaine</label><select id="domaine" name="domaine"><option value="">Tous les domaines</option>@foreach ($domaines as $d)<option value="{{ $d->codedomaine }}" @selected(request('domaine') === $d->codedomaine)>{{ $d->libelle }}</option>@endforeach</select></div>
        <div class="field"><label for="activite">Type d’activité</label><select id="activite" name="activite"><option value="">Toutes les activités</option>@foreach ($activites as $a)<option value="{{ $a->codeactivite }}" @selected(request('activite') === $a->codeactivite)>{{ $a->libelle }}</option>@endforeach</select></div>
        <div class="field"><label for="periode">Moment de disponibilité</label><select id="periode" name="periode"><option value="">Journée et soirée</option>@foreach ($periodes as $code => $libelle)<option value="{{ $code }}" @selected(request('periode') === $code)>{{ $libelle }}</option>@endforeach</select></div>
        <div class="field"><label for="jours">Jours disponibles</label><select id="jours" name="jours"><option value="">Tous les jours</option>@foreach ($jours as $code => $libelle)<option value="{{ $code }}" @selected(request('jours') === $code)>{{ $libelle }}</option>@endforeach</select></div>
        <div class="field"><button class="btn btn-primary">Rechercher</button><a href="{{ route('association.benevoles.index', ['association' => $association, 'mission' => $mission?->idmission]) }}">Réinitialiser</a></div>
    </form>
    <p role="status">{{ $benevoles->total() }} {{ $benevoles->total() > 1 ? 'bénévoles correspondent' : 'bénévole correspond' }} à votre recherche.</p>
    <div class="communaute-grille">
        @forelse ($benevoles as $profil)
            <article class="panel">
                @include('associations.communaute.identite')
                <p>{{ \Illuminate\Support\Str::limit($profil->presentation ?: 'Ce bénévole n’a pas encore rédigé sa présentation.', 180) }}</p>
                <p><strong>Activités :</strong> {{ $profil->activites->pluck('libelle')->join(', ') ?: 'Non précisées' }}</p>
                <a class="btn btn-outline" href="{{ route('association.benevoles.show', ['association' => $association, 'benevole' => $profil]) }}">Voir le profil</a>
            </article>
        @empty
            <p class="panel">Aucun bénévole disponible ne correspond à ces critères. Essayez d’élargir votre recherche.</p>
        @endforelse
    </div>
    {{ $benevoles->onEachSide(1)->links('partials.pagination') }}
    <a class="btn btn-outline" href="{{ route('association.dashboard') }}">Retour à mon espace</a>
</section>
@endsection
