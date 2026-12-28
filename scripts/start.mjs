import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { fork, spawn, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';
import { developmentEnvironment } from './secrets.mjs';
import { loadPasswordSecrets } from './password-secrets.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

function options(args) {
    const result = { file: 'secrets/dev.age', port: 6210, check: false };
    while (args.length) {
        const argument = args.shift();
        if (argument === '--check') result.check = true;
        else if (argument === '--secrets' && args.length) result.file = args.shift();
        else if (argument === '--port' && args.length) {
            const value = args.shift();
            if (!/^\d+$/.test(value) || Number(value) < 1 || Number(value) > 65535) {
                throw new Error('Port HTTP invalide.');
            }
            result.port = Number(value);
        } else throw new Error('Options : --check, --secrets chemin, --port numéro.');
    }
    return result;
}

try {
    const settings = options(process.argv.slice(2));
    const values = loadPasswordSecrets(resolve(root, settings.file));
    if (values.BENEVOLT_ALLOW_LEGACY_DB === 'true') {
        console.warn('Compatibilité explicite avec les accès existants : le chiffrement du fichier ne renforce pas le mot de passe ni le mode TLS de la base.');
    }
    const env = developmentEnvironment(root, values, process.env, settings.port);
    const php = process.env.BENEVOLT_PHP_BINARY || 'php';
    // Ce contrôle charge uniquement la configuration, sans démarrer le noyau ni ouvrir la base.
    const check = spawnSync(php, [resolve(root, 'scripts/check-secrets.php')], {
        cwd: root, env, encoding: 'utf8', windowsHide: true,
    });
    if (check.error || check.status !== 0) {
        throw new Error('Configuration PHP/Laravel invalide ou PHP introuvable. Vérifiez APP_KEY locale et l’installation des dépendances.');
    }
    console.log('Configuration chiffrée chargée et vérifiée, sans connexion à la base.');
    if (!settings.check) {
        // Limites d'upload relevées au-dessus du plafond applicatif (2 Mo) : un fichier
        // trop gros pour PHP arrive ainsi jusqu'à la validation Laravel, qui affiche une
        // erreur claire au lieu d'abandonner silencieusement le fichier.
        const child = spawn(php, ['-d', 'upload_max_filesize=10M', '-d', 'post_max_size=12M', '-S', `127.0.0.1:${settings.port}`, '-t', 'public'], {
            cwd: root, env, stdio: 'inherit', windowsHide: true,
        });
        console.log(`Benevolt : http://127.0.0.1:${settings.port} — développement uniquement.`);
        // Le suivi ne concerne que le poste Windows équipé du rapport actualisable.
        if (process.platform === 'win32' && existsSync(resolve(root, 'PowerBI/.local/Benevolt_Local.pbix'))) {
            const suivi = fork(resolve(root, 'PowerBI/suivi.mjs'), [], {
                cwd: root, windowsHide: true,
                env: {...env, DB_SSLMODE: ['verify-full', 'verify-ca'].includes(env.DB_SSLMODE) ? env.DB_SSLMODE : 'require'},
            });
            suivi.once('error', () => console.warn('Suivi Power BI indisponible.'));
            child.once('close', () => suivi.kill());
        }
        for (const signal of ['SIGINT', 'SIGTERM']) {
            process.once(signal, () => child.kill(signal));
        }
        child.once('error', () => {
            console.error('Impossible de démarrer PHP.');
            process.exitCode = 1;
        });
        child.once('exit', (code, signal) => {
            process.exitCode = code ?? (signal ? 1 : 0);
        });
    }
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
