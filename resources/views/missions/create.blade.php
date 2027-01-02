@extends('layouts.app')

@section('title', 'Créer une mission — Benevolt')

@section('content')
<section class="missions-page section">
    <div class="missions-toolbar panel">
        <div>
            <p class="auth-eyebrow">Espace Asso</p>
            <h1 class="intro-title">Créer une mission de bénévolat</h1>
            <p class="intro-text">Préparez votre annonce puis soumettez-la à Benevolt. Elle sera visible après modération.</p>
        </div>

        <a href="{{ url()->previous() }}" class="btn btn-outline">Retour</a>
    </div>

    @if ($errors->any())
        <div class="panel" style="border-left: 4px solid #dc2626; margin-bottom: 1rem;">
            <strong>Veuillez corriger les erreurs suivantes :</strong>
            <ul style="margin: 0.5rem 0 0 1.2rem;">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('missions.store') }}" class="panel" id="mission-create-form">
        @csrf

        {{-- Association --}}
        <div class="field" style="margin-bottom: 1rem;">
            <label for="idassociation">Association *</label>
            <select id="idassociation" name="idassociation" required>
                @foreach ($adhesions as $adhesion)
                    <option value="{{ $adhesion->idassociation }}"
                        @selected((int) old('idassociation', $associationSelectionnee->idassociation) === (int) $adhesion->idassociation)>
                        {{ $adhesion->association->nom }} — {{ $droitsParAssociation[$adhesion->idassociation]['formule'] }} : {{ $droitsParAssociation[$adhesion->idassociation]['utilisees'] }}/{{ $droitsParAssociation[$adhesion->idassociation]['limite'] }} places utilisées
                    </option>
                @endforeach
            </select>
        </div>

        <p class="muted" style="margin-bottom:1.5rem">Les annonces publiées ou en cours de modération réservent une place. Si votre quota est atteint, archivez une annonce ou contactez Benevolt pour changer de formule. Vous pouvez toujours enregistrer un brouillon.</p>

        {{-- Titre & Description --}}
        <div class="field" style="margin-bottom: 1rem;">
            <label for="titre">Titre de la mission *</label>
            <input type="text"
                   id="titre"
                   name="titre"
                   required
                   placeholder="Ex : Animation d’ateliers zéro déchet – Annecy"
                   value="{{ old('titre') }}">
        </div>

        <div class="field" style="margin-bottom: 1rem;">
            <label for="description">Description *</label>
            <textarea id="description" name="description" rows="4" required
                      placeholder="Décrivez la mission et les actions des bénévoles...">{{ old('description') }}</textarea>
        </div>

        <div class="field" style="margin-bottom:1rem">
            <label for="videopresentation">Vidéo de présentation (lien YouTube, facultatif)</label>
            <input id="videopresentation" name="videopresentation" type="url" maxlength="2048" value="{{ old('videopresentation') }}" placeholder="https://www.youtube.com/watch?v=…">
            @error('videopresentation')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        {{-- Type, Modalité, Lieu --}}
        <div class="mission-filters-grid" style="margin-bottom: 1rem;">
            <div class="field">
                <label for="nature">Type de mission *</label>
                <select id="nature" name="nature" required>
                    <option value="REGULIERE" @selected(old('nature', 'REGULIERE') === 'REGULIERE')>Régulière</option>
                    <option value="PONCTUELLE" @selected(old('nature') === 'PONCTUELLE')>Ponctuelle</option>
                </select>
            </div>

            <div class="field">
                <label for="modalitepresence">Lieu de réalisation *</label>
                <select id="modalitepresence" name="modalitepresence" required>
                    <option value="PRESENTIEL" @selected(old('modalitepresence', 'PRESENTIEL') === 'PRESENTIEL')>En présentiel</option>
                    <option value="DISTANCE" @selected(old('modalitepresence') === 'DISTANCE')>À distance</option>
                </select>
            </div>

            <div class="field" id="lieu-wrapper">
                <label for="idlieu">Lieu (ville / adresse) *</label>
                <select id="idlieu" name="idlieu">
                    <option value="">-- Choisir un lieu --</option>
                    @foreach ($lieux as $lieu)
                        <option value="{{ $lieu->idlieu }}"
                            @selected((int) old('idlieu', $associationSelectionnee->idlieu) === (int) $lieu->idlieu)>
                            {{ $lieu->ville }} ({{ $lieu->codepostal }}) — {{ $lieu->rue }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <details id="autres-lieux-wrapper" class="mission-autres-lieux">
            <summary>Ajouter d’autres lieux (facultatif)</summary>
            <p class="muted">Pour une mission ponctuelle, le calendrier s’appliquera à chaque lieu choisi, avec un nombre de places indépendant pour chaque couple lieu–créneau. La formule Découverte permet uniquement le siège.</p>
            <div class="mission-autres-lieux-choix">
                @foreach ($lieux as $lieu)
                    <label>
                        <input type="checkbox" name="lieux_supplementaires[]" value="{{ $lieu->idlieu }}" @checked(in_array($lieu->idlieu, (array) old('lieux_supplementaires', [])))>
                        <span>{{ $lieu->ville }} ({{ $lieu->codepostal }}) — {{ $lieu->rue }}</span>
                    </label>
                @endforeach
            </div>
        </details>

        {{-- Inscription directe (affiché uniquement si PONCTUELLE) --}}
        <div id="inscription-directe-wrapper" class="field" style="margin-bottom: 1rem; display: none;">
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="hidden" name="inscriptiondirecte" value="0">
                <input type="checkbox"
                       id="inscriptiondirecte"
                       name="inscriptiondirecte"
                       value="1"
                       @checked(old('inscriptiondirecte', '1') == '1')>
                <span>Activer l’inscription directe des bénévoles sur des créneaux</span>
            </label>
        </div>

        {{-- Section Créneaux & Places (Histoire 2) --}}
        <div id="creneaux-section" class="panel" style="margin-bottom: 1.5rem; display: none; background: #f9fafb;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin-bottom: 1rem;">
                <div>
                    <h2 style="margin: 0;">Créneaux et nombre de places</h2>
                    <p class="muted" style="margin: 0;">Définissez chaque créneau horaire et la capacité maximale.</p>
                </div>
                <button type="button" id="add-creneau-btn" class="btn btn-outline">+ Ajouter un créneau</button>
            </div>

            @php
                $oldCreneaux = old('creneaux', [
                    ['debut_creneau' => '', 'fin_creneau' => '', 'capacite' => 10],
                ]);
            @endphp

            <div id="creneaux-list" style="display: flex; flex-direction: column; gap: 0.75rem;">
                @foreach ($oldCreneaux as $index => $creneau)
                    <div class="creneau-row mission-filters-grid" style="align-items: end; padding-bottom: 0.75rem; border-bottom: 1px solid #e5e7eb;">
                        <div class="field">
                            <label>Début *</label>
                            <input type="datetime-local"
                                   name="creneaux[{{ $index }}][debut_creneau]" aria-label="Début du créneau"
                                   value="{{ $creneau['debut_creneau'] ?? '' }}">
                        </div>

                        <div class="field">
                            <label>Fin *</label>
                            <input type="datetime-local"
                                   name="creneaux[{{ $index }}][fin_creneau]" aria-label="Fin du créneau"
                                   value="{{ $creneau['fin_creneau'] ?? '' }}">
                        </div>

                        <div class="field">
                            <label>Places *</label>
                            <input type="number"
                                   min="1"
                                   name="creneaux[{{ $index }}][capacite]" aria-label="Nombre de places"
                                   value="{{ $creneau['capacite'] ?? 10 }}">
                        </div>

                        <div>
                            <button type="button" class="btn btn-outline remove-creneau-btn">Supprimer</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Dates, durée, fréquence --}}
        <div class="mission-filters-grid" style="margin-bottom: 1rem;">
            <div class="field">
                <label for="debutsouhaite">Date de début souhaitée</label>
                <input type="datetime-local" id="debutsouhaite" name="debutsouhaite" value="{{ old('debutsouhaite') }}">
            </div>

            <div class="field">
                <label for="duree">Durée</label>
                <input type="text" id="duree" name="duree" placeholder="Ex : 2 heures par sortie / Toute l'année" value="{{ old('duree') }}">
            </div>

            <div class="field">
                <label for="frequence">Fréquence</label>
                <input type="text" id="frequence" name="frequence" placeholder="Ex : Chaque semaine / Une fois" value="{{ old('frequence') }}">
            </div>
        </div>

        <div class="field" style="margin-bottom: 1rem;">
            <label for="informationspratiques">Informations pratiques</label>
            <textarea id="informationspratiques" name="informationspratiques" rows="2"
                      placeholder="Point de rendez-vous, matériel fourni ou à prévoir...">{{ old('informationspratiques') }}</textarea>
        </div>

        <div class="mission-filters-grid" style="margin-bottom: 1rem;">
            <div class="field">
                <label for="competencessouhaitees">Compétences souhaitées</label>
                <textarea id="competencessouhaitees" name="competencessouhaitees" rows="2">{{ old('competencessouhaitees') }}</textarea>
            </div>

            <div class="field">
                <label for="formationproposee">Accueil / formation proposée</label>
                <textarea id="formationproposee" name="formationproposee" rows="2">{{ old('formationproposee') }}</textarea>
            </div>
        </div>

        {{-- Types d'activité (mobiliser_activite) --}}
        <div class="field" style="margin-bottom: 1rem;">
            <label>Types d’activité</label>
            <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; margin-top: 0.4rem;">
                @foreach ($typesActivite as $activite)
                    <label style="display: flex; align-items: center; gap: 0.35rem; cursor: pointer;">
                        <input type="checkbox"
                               name="activites[]"
                               value="{{ $activite->codeactivite }}"
                               @checked(in_array($activite->codeactivite, old('activites', [])))>
                        <span>{{ $activite->libelle }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- Mission sensible --}}
        <div class="field" style="margin-bottom: 1rem;">
            <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                <input type="checkbox" id="sensible" name="sensible" value="1" @checked(old('sensible'))>
                <span>Mission sensible (nécessite des justificatifs)</span>
            </label>
        </div>

        <div id="justificatifs-wrapper" class="field" style="margin-bottom: 1rem; display: none;">
            <label for="justificatifsexiges">Justificatifs exigés *</label>
            <textarea id="justificatifsexiges" name="justificatifsexiges" rows="2"
                      placeholder="Ex : Bulletin n°3 du casier judiciaire">{{ old('justificatifsexiges') }}</textarea>
        </div>

        {{-- Statut --}}
        <div class="field" style="margin-bottom: 1.5rem;">
            <label for="statut">Statut *</label>
            <select id="statut" name="statut" required>
                <option value="EN_ATTENTE_MODERATION" @selected(old('statut', 'EN_ATTENTE_MODERATION') === 'EN_ATTENTE_MODERATION')>Soumettre à la modération Benevolt</option>
                <option value="BROUILLON" @selected(old('statut') === 'BROUILLON')>Enregistrer en brouillon</option>
            </select>
        </div>

        <div style="display: flex; gap: 0.75rem;">
            <button type="submit" class="btn btn-primary">Créer la mission</button>
            <a href="{{ route('dashboard') }}" class="btn btn-outline">Annuler</a>
        </div>
    </form>
</section>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const natureSelect = document.getElementById('nature');
    const modaliteSelect = document.getElementById('modalitepresence');
    const lieuWrapper = document.getElementById('lieu-wrapper');
    const lieuSelect = document.getElementById('idlieu');

    const inscriptionWrapper = document.getElementById('inscription-directe-wrapper');
    const inscriptionCheckbox = document.getElementById('inscriptiondirecte');
    const creneauxSection = document.getElementById('creneaux-section');
    const creneauxList = document.getElementById('creneaux-list');
    const addCreneauBtn = document.getElementById('add-creneau-btn');

    const sensibleCheckbox = document.getElementById('sensible');
    const justificatifsWrapper = document.getElementById('justificatifs-wrapper');
    const justificatifsInput = document.getElementById('justificatifsexiges');

    let creneauIndex = creneauxList.querySelectorAll('.creneau-row').length;

    function refreshVisibility() {
        const isPonctuelle = natureSelect.value === 'PONCTUELLE';
        inscriptionWrapper.style.display = isPonctuelle ? '' : 'none';

        const showCreneaux = isPonctuelle;
        creneauxSection.style.display = showCreneaux ? '' : 'none';
        creneauxSection.querySelectorAll('input').forEach(input => {
            input.required = showCreneaux && (!input.name.endsWith('[capacite]') || inscriptionCheckbox.checked);
            input.disabled = !showCreneaux;
        });

        const isPresentiel = modaliteSelect.value === 'PRESENTIEL';
        lieuWrapper.style.display = isPresentiel ? '' : 'none';
        lieuSelect.required = isPresentiel;
        lieuSelect.disabled = !isPresentiel;
        const autresLieux = document.getElementById('autres-lieux-wrapper');
        autresLieux.hidden = !isPresentiel;
        autresLieux.querySelectorAll('input').forEach(input => { input.disabled = !isPresentiel; });

        const isSensible = sensibleCheckbox.checked;
        justificatifsWrapper.style.display = isSensible ? '' : 'none';
        justificatifsInput.required = isSensible;
        justificatifsInput.disabled = !isSensible;
    }

    addCreneauBtn.addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'creneau-row mission-filters-grid';
        row.style.cssText = 'align-items: end; padding-bottom: 0.75rem; border-bottom: 1px solid #e5e7eb;';
        row.innerHTML = `
            <div class="field">
                <label>Début *</label>
                <input type="datetime-local" name="creneaux[${creneauIndex}][debut_creneau]" aria-label="Début du créneau" required>
            </div>
            <div class="field">
                <label>Fin *</label>
                <input type="datetime-local" name="creneaux[${creneauIndex}][fin_creneau]" aria-label="Fin du créneau" required>
            </div>
            <div class="field">
                <label>Places *</label>
                <input type="number" min="1" name="creneaux[${creneauIndex}][capacite]" aria-label="Nombre de places" value="10" required>
            </div>
            <div>
                <button type="button" class="btn btn-outline remove-creneau-btn">Supprimer</button>
            </div>
        `;
        creneauxList.appendChild(row);
        creneauIndex++;
        refreshVisibility();
    });

    creneauxList.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-creneau-btn')) {
            if (creneauxList.querySelectorAll('.creneau-row').length > 1) {
                e.target.closest('.creneau-row').remove();
            }
        }
    });

    natureSelect.addEventListener('change', refreshVisibility);
    inscriptionCheckbox.addEventListener('change', refreshVisibility);
    modaliteSelect.addEventListener('change', refreshVisibility);
    sensibleCheckbox.addEventListener('change', refreshVisibility);

    refreshVisibility();
});
</script>
@endsection
