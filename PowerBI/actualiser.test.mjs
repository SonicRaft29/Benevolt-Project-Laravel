import { test } from 'node:test';
import assert from 'node:assert/strict';
import { preparer } from './actualiser.mjs';
import { vues } from '../public/js/statistiques-vues.js';

function exemple() {
    return {
        date: '2026-02-18',
        Domaine: [['A', 'Animaux'], ['B', 'Sport']],
        Activite: [['X', 'Animation'], ['Y', 'Collecte']],
        Missions: [[1, 'A', 'X'], [1, 'A', 'Y'], [2, 'A', '-']],
        Relations: [['2025-02', 'A', 1], ['2026-02', 'A', 3]],
        Validations: [['2025-12', 'A', '74', 1], ['2026-02', 'A', 'Inconnu', 1]],
        Formule: [['BASIQUE'], ['DECOUVERTE']],
        Abonnements: [['BASIQUE', '74', 'Annecy', 2, 1, 39], ['DECOUVERTE', '74', 'Annecy', 1, 1, 0]],
        Paiements: [['BASIQUE', '74', 'Annecy', 78]],
        controle: [2, 4, 2, 2, 78, 3],
    };
}

test('US 59 — deux missions distinctes, un domaine vide et une activité absente', () => {
    const data = exemple();
    preparer(data);
    assert.equal(data.Domaine.length, 2);
    assert.equal(new Set(data.Missions.map(m => m[0])).size, 2);
    assert.equal(data.Activite.filter(([code]) => code === '-').length, 1);
    assert.match(vues.missions(data, {}), /Missions publiées<\/dt><dd>2</);
    assert.match(vues.missions(data, {activite: 'X'}), /Missions publiées<\/dt><dd>1</);
    assert.match(vues.missions(data, {domaine: 'B'}), /Missions publiées<\/dt><dd>0</);
});

test('US 60 — douze mois calendaires avec les mois vides et le changement d’année', () => {
    const data = exemple();
    preparer(data);
    const mois = data.Periode.filter(r => r[2]).map(r => r[0]);
    assert.equal(mois.length, 12);
    assert.equal(mois[0], '2025-03');
    assert.equal(mois.at(-1), '2026-02');
    assert(data.Periode.some(r => r[0] === '2025-02' && r[2] === 0));
    const page = vues.relations(data, {});
    assert.equal(page.match(/class="stats-paire"/g).length, 12);
    assert.match(page, /Mises en relation<\/dt><dd>3</);
    const vide = {date: '2024-01-31', controle: [0, 0, 0, 0, null, 0]};
    preparer(vide);
    assert.equal(vide.Periode.length, 12);
    assert.equal(vide.Periode[0][0], '2023-02');
});

test('US 61 — conservation des lieux inconnus et contrôle des clés', () => {
    const data = exemple();
    preparer(data);
    assert.deepEqual(data.Departement, [['74', '74 · Haute-Savoie'], ['Inconnu', 'Inconnu']]);
    assert.match(vues.participations(data, {mois: '2026-02'}), /Département inconnu<\/dt><dd>1</);
    assert.match(vues.participations(data, {departement: '74'}), /Département inconnu<\/dt><dd>0</);
    const invalide = exemple();
    invalide.Validations[0][1] = 'Z';
    assert.throws(() => preparer(invalide), /Validations.Domaine/);
});

test('US 62 — territoire partagé, contrats actifs distincts du total et contrôle des paiements', () => {
    const data = exemple();
    preparer(data);
    assert.equal(data.Territoire.length, 1);
    assert.equal(data.Abonnements[1][1], data.Paiements[0][1]);
    assert.deepEqual(data.Abonnements[0].slice(2), [2, 1, 39]);
    const page = vues.abonnements(data, {ville: '74 | Annecy', formule: 'BASIQUE'});
    assert.match(page, /Abonnements<\/dt><dd>2</);
    assert.match(page, /CA encaissé<\/dt><dd>78,00\s€/);
    assert.match(vues.abonnements(data, {formule: 'DECOUVERTE'}), /CA encaissé<\/dt><dd>0,00\s€/);
    const invalide = exemple();
    invalide.Paiements[0][3] = 77;
    assert.throws(() => preparer(invalide), /Totaux incompatibles/);
});

test('Les noms issus de la base restent du texte dans les graphiques et tableaux', () => {
    const data = exemple();
    data.Domaine[0][1] = 'Arts <img onerror="test">';
    preparer(data);
    const html = vues.missions(data, {});
    assert(!html.includes('<img'));
    assert(html.includes('Arts &lt;img'));
});
