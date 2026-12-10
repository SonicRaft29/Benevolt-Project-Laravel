@extends('admin.layout')
@section('admin-title', 'Validation des inscriptions')
@section('admin-description', 'Choisir séparément le contrôle des prochains comptes bénévoles et associations.')
@section('admin-content')
<section class="admin-card">
    <h2>Contrôle avant l’accès aux fonctionnalités</h2>
    <p>Lorsque la vérification est activée, chaque nouvelle inscription arrive dans la liste du service concerné. L’association peut se connecter à une page d’attente, mais ne peut pas créer de mission avant sa vérification.</p>
    <form method="POST" action="{{ route('admin.parametres.update') }}" class="admin-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="validation_benevoles" value="0">
        <label class="admin-switch"><input type="checkbox" role="switch" name="validation_benevoles" value="1" @checked(old('validation_benevoles',$parametres->validation_benevoles))><span><strong>Valider les nouveaux bénévoles</strong>Les inscriptions seront examinées par le service Engagement. La confirmation de l’e-mail reste nécessaire dans le parcours normal.</span></label>
        <input type="hidden" name="validation_associations" value="0">
        <label class="admin-switch"><input type="checkbox" role="switch" name="validation_associations" value="1" @checked(old('validation_associations',$parametres->validation_associations))><span><strong>Valider les nouvelles associations</strong>Les inscriptions seront examinées par le service Diffusion avant l’accès à la gestion des missions.</span></label>
        <p class="admin-muted">Ce réglage concerne les futures inscriptions. Désactiver le contrôle ne valide pas les dossiers déjà en attente. La modération des annonces reste obligatoire dans tous les cas.</p>
        <div class="field"><label for="motif">Motif du changement</label><textarea id="motif" name="motif" required maxlength="1000">{{ old('motif') }}</textarea></div>
        <button class="btn btn-primary">Enregistrer les réglages</button>
    </form>
</section>
@endsection
