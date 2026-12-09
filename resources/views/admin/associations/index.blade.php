@extends('admin.layout')
@section('admin-title', 'Associations')
@section('admin-description', 'Vérifier les structures et gérer leur présence sur Benevolt.')
@section('admin-content')
<section class="admin-card">
<form method="GET" class="admin-filters"><div class="field"><label for="q">Nom ou numéro RNA/SIREN</label><input id="q" name="q" value="{{ request('q') }}" placeholder="Rechercher une association"></div><div class="field"><label for="statut">Vérification</label><select name="statut" id="statut"><option value="">Toutes</option>@foreach(['EN_ATTENTE'=>'En attente','VERIFIEE'=>'Vérifiée','REFUSEE'=>'Refusée','SUSPENDUE'=>'Suspendue'] as $code=>$nom)<option value="{{ $code }}" @selected(request('statut')===$code)>{{ $nom }}</option>@endforeach</select></div><button class="btn btn-primary">Filtrer</button><a href="{{ route('admin.associations.index') }}" class="admin-muted">Réinitialiser</a></form>
<div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Structure</th><th>Domaine</th><th>Vérification</th><th>Action</th></tr></thead><tbody>
@forelse($associations as $association)<tr><td>{{ $association->nom }}<small>{{ $association->numerornaousiren }} · {{ $association->lieu?->ville }}</small></td><td>{{ $association->domaine?->libelle }}</td><td>@include('admin.partials.statut', ['statut'=>$association->statutverification])</td><td><a href="{{ route('admin.associations.show', $association) }}">Consulter</a></td></tr>@empty<tr><td colspan="4" class="admin-empty">Aucune association ne correspond à ces critères.</td></tr>@endforelse
</tbody></table></div>{{ $associations->links('admin.partials.pagination') }}</section>
@endsection
