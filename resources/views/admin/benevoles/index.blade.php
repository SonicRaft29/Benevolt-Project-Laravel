@extends('admin.layout')
@section('admin-title', 'Bénévoles')
@section('admin-description', 'Valider les inscriptions et suivre les comptes bénévoles.')
@section('admin-content')
<section class="admin-card">
    <form method="GET" class="admin-filters">
        <div class="field"><label for="q">Nom ou e-mail</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Rechercher un bénévole"></div>
        <div class="field"><label for="statut">État du compte</label><select id="statut" name="statut"><option value="">Tous</option>@foreach(['ACTIF'=>'Actif','EN_ATTENTE'=>'En attente','SUSPENDU'=>'Suspendu','REFUSE'=>'Refusé'] as $code=>$nom)<option value="{{ $code }}" @selected(request('statut')===$code)>{{ $nom }}</option>@endforeach</select></div>
        <div class="field"><label for="validation">Validation</label><select id="validation" name="validation"><option value="">Toutes</option>@foreach(['EN_ATTENTE'=>'À traiter','APPROUVEE'=>'Approuvées','REFUSEE'=>'Refusées','NON_REQUISE'=>'Automatiques'] as $code=>$nom)<option value="{{ $code }}" @selected(request('validation')===$code)>{{ $nom }}</option>@endforeach</select></div>
        <button class="btn btn-primary">Filtrer</button><a href="{{ route('admin.benevoles.index') }}" class="admin-muted">Réinitialiser</a>
    </form>
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Bénévole</th><th>Compte</th><th>E-mail confirmé</th><th>Validation</th><th>Action</th></tr></thead><tbody>
    @forelse($comptes as $compte)<tr><td>{{ $compte->prenom }} {{ $compte->nom }}<small>{{ $compte->emailconnexion }}</small></td><td>@include('admin.partials.statut', ['statut'=>$compte->statut])</td><td>{{ $compte->emailvalide ? 'Oui' : 'Non' }}</td><td>@if($compte->validation)@include('admin.partials.statut', ['statut'=>$compte->validation->statut])@else<span class="admin-muted">Compte existant</span>@endif</td><td><a href="{{ route('admin.benevoles.show', $compte) }}">Consulter</a></td></tr>
    @empty<tr><td colspan="5" class="admin-empty">Aucun bénévole ne correspond à ces critères.</td></tr>@endforelse
    </tbody></table></div>{{ $comptes->links('admin.partials.pagination') }}
</section>
@endsection
