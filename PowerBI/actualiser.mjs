import { readFileSync, writeFileSync, mkdirSync, existsSync, renameSync, cpSync } from 'node:fs';
import { resolve } from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { loadPasswordSecrets } from '../scripts/password-secrets.mjs';
import assert from 'node:assert/strict';

process.chdir(fileURLToPath(new URL('.', import.meta.url)));

export function extraire(db) {
    // Interdire le repli en clair de « prefer » sans affaiblir un mode vérifié.
    const ssl = ['verify-ca', 'verify-full'].includes(db.DB_SSLMODE) ? db.DB_SSLMODE : 'require';
    const env = {
        ...process.env, PGHOST: db.DB_HOST, PGPORT: db.DB_PORT, PGDATABASE: db.DB_DATABASE,
        PGUSER: db.DB_USERNAME, PGPASSWORD: db.DB_PASSWORD, PGSSLMODE: ssl,
        PGCLIENTENCODING: 'UTF8', PGCONNECT_TIMEOUT: '10',
        PGOPTIONS: '-c default_transaction_read_only=on -c statement_timeout=30000',
    };
    if (db.DB_SSLROOTCERT) env.PGSSLROOTCERT = db.DB_SSLROOTCERT;
    const sql = readFileSync('instantane.sql', 'utf8');
    const windows = 'C:/Program Files/PostgreSQL/18/bin/psql.exe';
    const psql = process.env.PSQL || (existsSync(windows) ? windows : 'psql');
    const result = spawnSync(psql, ['-XwAtq', '-v', 'ON_ERROR_STOP=1'], {
        env, encoding: 'utf8', maxBuffer: 32 * 1024 * 1024,
        input: `BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY;
SET LOCAL search_path TO "${db.DB_SEARCH_PATH}",pg_catalog;
${sql}
ROLLBACK;`,
    });
    if (result.status !== 0) throw new Error('Lecture impossible. Vérifier psql, la connexion et les droits SELECT.');
    return JSON.parse(result.stdout);
}

const schema = {
    Domaine: 'Code Libelle',
    Activite: 'Code Libelle',
    Formule: 'Formule Libelle',
    Periode: 'Mois Libelle Recent:int64 Extraction',
    Territoire: 'Cle Departement Ville Libelle',
    Departement: 'Departement Libelle',
    Missions: 'Mission:int64 Domaine Activite',
    Relations: 'Mois Domaine Nombre:int64',
    Validations: 'Mois Domaine Departement Nombre:int64',
    Abonnements: 'Formule Cle Nombre:int64 Actifs:int64 Montant:decimal',
    Paiements: 'Formule Cle Montant:decimal',
};

const liens = {
    'Domaine.Code': ['Missions.Domaine', 'Relations.Domaine', 'Validations.Domaine'],
    'Activite.Code': ['Missions.Activite'],
    'Formule.Formule': ['Abonnements.Formule', 'Paiements.Formule'],
    'Periode.Mois': ['Relations.Mois', 'Validations.Mois'],
    'Territoire.Cle': ['Abonnements.Cle', 'Paiements.Cle'],
    'Departement.Departement': ['Validations.Departement'],
};

// Les lignes sans événement restent visibles uniquement dans la fenêtre de comparaison.
const surDouzeMois = mesure =>
    `IF(CALCULATE(COUNTROWS(Periode), KEEPFILTERS(Periode[Recent] = 1)) > 0, COALESCE(CALCULATE([${mesure}], KEEPFILTERS(Periode[Recent] = 1)), 0))`;

const mesures = {
    Periode: { 'Date de référence': 'SELECTEDVALUE(Periode[Extraction])' },
    Missions: {
        'Missions publiées': 'COALESCE(DISTINCTCOUNT(Missions[Mission]), 0)',
        'Domaines sans mission': 'COALESCE(COUNTROWS(FILTER(VALUES(Domaine[Code]), [Missions publiées] = 0)), 0)',
        'Domaines couverts': 'COALESCE(DISTINCTCOUNT(Missions[Domaine]), 0)',
        'Activité non renseignée': 'CALCULATE([Missions publiées], KEEPFILTERS(Activite[Code] = "-"))',
    },
    Relations: {
        'Mises en relation': 'SUM(Relations[Nombre])',
        'Relations sur 12 mois': surDouzeMois('Mises en relation'),
    },
    Validations: {
        'Participations validées': 'SUM(Validations[Nombre])',
        'Validées sur 12 mois': surDouzeMois('Participations validées'),
        'Ratio validations / relations': 'DIVIDE([Validées sur 12 mois], [Relations sur 12 mois])',
        'Départements représentés': 'COALESCE(CALCULATE(DISTINCTCOUNT(Validations[Departement]), KEEPFILTERS(Validations[Departement] <> "Inconnu")), 0)',
        'Département inconnu': 'COALESCE(CALCULATE([Participations validées], KEEPFILTERS(Validations[Departement] = "Inconnu")), 0)',
    },
    Abonnements: {
        'Abonnements souscrits': 'SUM(Abonnements[Nombre])',
        'Abonnements actifs': 'SUM(Abonnements[Actifs])',
        'CA théorique': 'SUM(Abonnements[Montant])',
    },
    Paiements: { 'CA encaissé': 'IF(COUNTROWS(Abonnements) > 0 || COUNTROWS(Paiements) > 0, COALESCE(SUM(Paiements[Montant]), 0))' },
};

const uniques = values => [...new Set(values)].sort();
const somme = rows => rows.reduce((total, row) => total + row.at(-1), 0);
const cle = (dep, ville) => dep + ' | ' + ville;
const depts = JSON.parse(readFileSync('departements.json', 'utf8'));
const nomDepartement = code => depts[code] ? code + ' · ' + depts[code] : code;

export function preparer(data) {
    for (const nom of Object.keys(schema)) data[nom] ??= [];
    assert.deepEqual([
        uniques(data.Missions.map(r => r[0])).length, somme(data.Relations), somme(data.Validations),
        somme(data.Abonnements.map(r => r.slice(0, -1))), +somme(data.Paiements).toFixed(2),
        somme(data.Abonnements.map(r => r.slice(0, -2))),
    ], data.controle.map(v => v ?? 0), 'Totaux incompatibles avec PostgreSQL');
    if (data.Missions.some(r => r[2] === '-')) data.Activite.push(['-', 'Non renseignée']);
    assert.match(data.date, /^\d{4}-(0[1-9]|1[012])-\d{2}$/);
    const [annee, mois] = data.date.split('-').map(Number);
    const date = data.date.split('-').reverse().join('/');
    const fenetre = Array.from({length: 12}, (_, i) =>
        new Date(Date.UTC(annee, mois - 12 + i, 1)).toISOString().slice(0, 7));
    const historique = [...data.Relations, ...data.Validations].map(r => r[0]);
    const noms = ['Janv.', 'Févr.', 'Mars', 'Avr.', 'Mai', 'Juin', 'Juil.', 'Août', 'Sept.', 'Oct.', 'Nov.', 'Déc.'];
    data.Periode = uniques([...historique, ...fenetre]).map(m =>
        [m, noms[Number(m.slice(5)) - 1] + ' ' + m.slice(0, 4), Number(fenetre.includes(m)), date]);
    const libelles = { Sante: 'Santé', Education: 'Éducation', 'Culture / Loisirs': 'Culture et loisirs',
        'Solidarite / Insertion': 'Solidarité et insertion' };
    data.Domaine = data.Domaine.map(([code, nom]) => [code, libelles[nom] ?? nom]);
    const formules = { DECOUVERTE: 'Découverte', BASIQUE: 'Basique', CONFORT: 'Confort' };
    data.Formule = data.Formule.map(([code]) => [code, formules[code] ?? code]);
    data.Departement = uniques(data.Validations.map(r => r[2])).map(d => [d, nomDepartement(d)]);
    const lieux = new Map();
    for (const nom of ['Abonnements', 'Paiements']) {
        data[nom] = data[nom].map(([formule, dep, ville, ...reste]) => {
            const id = cle(dep, ville);
            lieux.set(id, [id, dep, ville, nomDepartement(dep)]);
            return [formule, id, ...reste];
        });
    }
    data.Territoire = [...lieux.values()];
    for (const [dimension, faits] of Object.entries(liens)) {
        const ids = data[dimension.split('.')[0]].map(r => r[0].toUpperCase());
        assert.equal(new Set(ids).size, ids.length, dimension);
        for (const fait of faits) {
            const [table, champ] = fait.split('.');
            const index = schema[table].split(' ').indexOf(champ);
            assert(data[table].every(r => ids.includes(r[index].toUpperCase())), fait);
        }
    }
}

function valeur(v) {
    if (typeof v === 'number') return String(v);
    assert.equal(typeof v, 'string');
    return '"' + v.replaceAll('"', '""').replaceAll('#(', '#(#)(').replace(/[\r\n]/g, ' ') + '"';
}

function table(nom, lignes, fichier) {
    const types = { string: 'text', int64: 'Int64.Type', decimal: 'Currency.Type' };
    const champs = schema[nom].split(' ').map(item => item.split(':'));
    let texte = 'table ' + nom + '\n';
    const signature = champs.map(([champ, type = 'string']) => {
        texte += `\n\tcolumn ${champ}\n\t\tdataType: ${type}\n\t\tsummarizeBy: none\n\t\tsourceColumn: ${champ}\n`;
        if (nom === 'Periode' && champ === 'Libelle') texte += '\t\tsortByColumn: Mois\n';
        return champ + ' = ' + types[type];
    });
    for (const [mesure, dax] of Object.entries(mesures[nom] || {})) {
        const format = /^(Taux|Ratio)/.test(mesure) ? '0.0%' : mesure.startsWith('CA ') ? '#,0.00 €' : '#,0';
        texte += `\n\tmeasure '${mesure}' = ${dax}\n\t\tformatString: ${format}\n`;
    }
    const rows = lignes.map(r => '\t\t\t\t{' + r.map(valeur).join(', ') + '}');
    const source = fichier
        ? `#table(type table [${signature.join(', ')}], Json.Document(File.Contents(${valeur(fichier)}))[${nom}])`
        : `#table(type table [${signature.join(', ')}], {
${rows.join(',\n')}
\t\t\t})`;
    return texte + `\n\tpartition ${nom} = m
\t\tmode: import
\t\tsource =
\t\t\t${source}
`;
}

export function generer(data, local = false) {
    preparer(data);
    const racine = local ? '.local' : '.';
    const dir = racine + '/Benevolt_BI.SemanticModel/definition';
    mkdirSync(dir + '/tables', {recursive: true});
    // Le PBIX autonome reste indépendant. La copie locale peut relire le fichier
    // à chaque actualisation dans Desktop, même si ce dernier reste ouvert.
    const fichier = local ? resolve(racine, 'statistiques.json') : null;
    if (local) {
        const tables = Object.fromEntries(Object.keys(schema).map(nom => [nom, data[nom]]));
        writeFileSync(fichier + '.tmp', JSON.stringify(tables));
        renameSync(fichier + '.tmp', fichier);
        if (existsSync(racine + '/Benevolt_Local.pbip')) {
            console.log('Fichier actualisé. Cliquer sur Actualiser dans le rapport local.');
            return;
        }
        cpSync('Benevolt_BI.Report', racine + '/Benevolt_BI.Report', {
            recursive: true, filter: path => !path.endsWith('.pbi'),
        });
        cpSync('Benevolt_BI.SemanticModel/definition.pbism', racine + '/Benevolt_BI.SemanticModel/definition.pbism');
        cpSync('Benevolt_BI.SemanticModel/definition/database.tmdl', dir + '/database.tmdl');
    }
    for (const nom of Object.keys(schema)) {
        writeFileSync(dir + '/tables/' + nom + '.tmdl', table(nom, data[nom], fichier));
    }
    const relations = Object.entries(liens).flatMap(([dim, faits]) => faits.map(fait =>
        `relationship ${fait.replace('.', '_')}
\tfromColumn: ${fait}
\ttoColumn: ${dim}\n`));
    writeFileSync(dir + '/relationships.tmdl', relations.join('\n'));
    writeFileSync(dir + '/model.tmdl', `model Model
\tculture: fr-FR
\tdefaultPowerBIDataSourceVersion: powerBI_V3
\tsourceQueryCulture: fr-FR

\tannotation Instantane = ${local ? 'Fichier local' : data.date}

${Object.keys(schema).map(t => 'ref table ' + t).join('\n')}
`);
    if (local) cpSync('Benevolt_BI.pbip', racine + '/Benevolt_Local.pbip');
    console.log('Instantané vérifié', data.date, data.controle);
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const options = process.argv.slice(2);
    if (options.length > 1 || options.some(opt => opt !== '--local')) throw new Error('Option possible : --local');
    generer(extraire(loadPasswordSecrets('../secrets/dev.age')), options.includes('--local'));
}
