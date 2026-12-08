import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { encryptPasswordSecrets, loadPasswordSecrets } from './password-secrets.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const destination = resolve(root, 'secrets/dev.age');
try {
    const args = process.argv.slice(2);
    let values;
    if (args.length === 1 && args[0] === '--change-password') {
        console.log('Saisissez le mot de passe actuel, puis le nouveau mot de passe demandé par age.');
        values = loadPasswordSecrets(destination);
    } else if (args.length === 1) {
        try { values = JSON.parse(readFileSync(resolve(root, args[0]), 'utf8').replace(/^\uFEFF/, '')); }
        catch { throw new Error('Fichier JSON source illisible ou invalide.'); }
    } else throw new Error('Usage : npm run secrets:encrypt -- chemin/configuration.json, ou npm run secrets:password.');
    encryptPasswordSecrets(values, destination);
    console.log('Configuration chiffrée enregistrée. Seul secrets/dev.age doit être ajouté à Git.');
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
