import { existsSync, readFileSync, renameSync, unlinkSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { randomUUID } from 'node:crypto';
import { spawnSync } from 'node:child_process';
import { validateSecrets } from './secrets.mjs';

export function ageBinary(env = process.env) {
    if (env.BENEVOLT_AGE_BINARY) return env.BENEVOLT_AGE_BINARY;
    if (process.platform === 'win32' && env.LOCALAPPDATA) {
        const portable = resolve(env.LOCALAPPDATA, 'Benevolt/Tools/age.exe');
        if (existsSync(portable)) return portable;
    }
    return 'age';
}

function requireTerminal() {
    if (!process.stdin.isTTY) {
        throw new Error('Ouvrez un terminal interactif pour saisir le mot de passe sans affichage.');
    }
}

function checkResult(result, action) {
    if (result.error?.code === 'ENOENT') {
        throw new Error('age est introuvable. Lancez npm run download ou définissez BENEVOLT_AGE_BINARY.');
    }
    if (result.error || result.status !== 0) {
        throw new Error(`${action} impossible : mot de passe incorrect, opération annulée ou fichier endommagé.`);
    }
}

export function loadPasswordSecrets(file, { binary = ageBinary(), env = process.env } = {}) {
    if (!existsSync(file)) {
        throw new Error('Configuration chiffrée absente : secrets/dev.age doit être fourni avec le dépôt.');
    }
    const encrypted = readFileSync(file);
    if (encrypted.length > 1024 * 1024
        || !encrypted.subarray(0, 100).toString('ascii').startsWith('age-encryption.org/v1\n-> scrypt ')) {
        throw new Error('Un fichier age chiffré par mot de passe est attendu ; aucun fichier clair ou chiffré par clé privée n’est accepté.');
    }
    requireTerminal();
    // age lit la phrase secrète directement dans le terminal, sans argument ni variable d'environnement.
    const result = spawnSync(binary, ['--decrypt', file], {
        env, encoding: 'utf8', stdio: ['inherit', 'pipe', 'inherit'], maxBuffer: 1024 * 1024,
    });
    checkResult(result, 'Déchiffrement');
    let values;
    try { values = JSON.parse(result.stdout); }
    catch { throw new Error('La configuration déchiffrée doit être un objet JSON.'); }
    return validateSecrets(values);
}

export function encryptPasswordSecrets(values, file, { binary = ageBinary(), env = process.env } = {}) {
    const configuration = validateSecrets(values);
    requireTerminal();
    const temporary = resolve(dirname(file), `.encrypted-${randomUUID()}.age`);
    try {
        // Le fichier temporaire contient uniquement le résultat chiffré, jamais le JSON clair.
        const result = spawnSync(binary, ['--encrypt', '--passphrase', '--output', temporary], {
            input: JSON.stringify(configuration), env, encoding: 'utf8',
            stdio: ['pipe', 'ignore', 'inherit'], maxBuffer: 1024 * 1024,
        });
        checkResult(result, 'Chiffrement');
        renameSync(temporary, file);
    } finally {
        if (existsSync(temporary)) unlinkSync(temporary);
    }
}
