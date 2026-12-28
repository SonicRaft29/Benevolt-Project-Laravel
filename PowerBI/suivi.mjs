// Processus enfant local de npm start. Le serveur HTTP reste disponible pendant les lectures.
import { spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { generer } from './actualiser.mjs';

const fichier = '.local/statistiques.json';
const script = './actualiser-desktop.ps1';
let derniereInstance, dernierContenu, prochaineLecture = 0;

function desktop(...args) {
    const {status, stdout} = spawnSync('powershell.exe', [
        '-NoProfile', '-NonInteractive', '-File', script, ...args,
    ], {
        encoding: 'utf8', windowsHide: true, timeout: 20000,
        env: Object.fromEntries(Object.entries(process.env).filter(([cle]) => !/^(DB_|MAIL_|DATABASE_URL)/i.test(cle))),
    });
    if (status !== 0) throw Error('Contrôle de Desktop impossible. Vérifier le ruban Accueil et les autorisations PowerShell.');
    return stdout.trim();
}

function synchroniser() {
    const instance = desktop();
    if (!instance) {
        derniereInstance = undefined;
        return;
    }
    if (derniereInstance === instance && Date.now() < prochaineLecture) return;
    const {status, stdout} = spawnSync(process.env.BENEVOLT_PHP_BINARY || 'php', [
        'artisan', 'benevolt:statistiques', '--no-ansi', '--no-interaction',
    ], {
        cwd: '..', encoding: 'utf8', windowsHide: true, timeout: 45000, maxBuffer: 32 * 1024 * 1024,
    });
    if (status !== 0) throw Error('Statistiques indisponibles.');
    const data = JSON.parse(stdout);
    const prochain = data.expiration * 1000;
    delete data.actualisation;
    delete data.expiration;
    const contenu = JSON.stringify(data);
    if (contenu !== dernierContenu || instance !== derniereInstance || !existsSync(fichier)) {
        generer(data, true, true);
        if (desktop('-Cible', instance) !== 'OK') throw Error('Rapport fermé pendant la lecture.');
        console.log('Power BI · Actualisation demandée dans Benevolt_Local.');
        derniereInstance = instance;
        dernierContenu = contenu;
    }
    prochaineLecture = prochain;
}

function verifier() {
    try {
        synchroniser();
    } catch (erreur) {
        console.warn('Power BI · ' + (erreur instanceof SyntaxError ? 'Réponse non valide.' : erreur.message) + ' Nouvel essai dans une minute.');
    }
    if (process.connected) setTimeout(verifier, Math.min(60000, prochaineLecture > Date.now() ? prochaineLecture - Date.now() : 60000));
}

process.once('disconnect', () => process.exit(0));
verifier();
