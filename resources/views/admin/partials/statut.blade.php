@php
    $valeur = $statut ?? 'NON_RENSEIGNE';
    $libelle = \App\Models\Mission::STATUTS[$valeur] ?? [
        'ACTIF' => 'Actif', 'EN_ATTENTE' => 'En attente', 'SUSPENDU' => 'Suspendu', 'REFUSE' => 'Refusé',
        'APPROUVEE' => 'Approuvée', 'REFUSEE' => 'Refusée', 'NON_REQUISE' => 'Validation automatique',
        'VERIFIEE' => 'Vérifiée', 'SUSPENDUE' => 'Suspendue', 'REMPLACE' => 'Remplacé',
    ][$valeur] ?? ucfirst(mb_strtolower(str_replace('_', ' ', $valeur)));
@endphp
<span @class(['admin-pill', 'admin-pill-active' => in_array($valeur, ['ACTIF','APPROUVEE','VERIFIEE','PUBLIEE']), 'admin-pill-pending' => str_starts_with($valeur, 'EN_ATTENTE') || $valeur === 'MODIFICATIONS_DEMANDEES', 'admin-pill-closed' => in_array($valeur, ['SUSPENDU','SUSPENDUE','REFUSE','REFUSEE','ARCHIVEE'])])>{{ $libelle }}</span>
