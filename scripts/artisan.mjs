import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';
import { loadPasswordSecrets } from './password-secrets.mjs';
import { developmentEnvironment } from './secrets.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
try {
    const args = process.argv.slice(2);
    if (!args.length) throw new Error('Usage : npm run artisan -- commande [arguments]');
    const values = loadPasswordSecrets(resolve(root, 'secrets/dev.age'));
    const result = spawnSync(process.env.BENEVOLT_PHP_BINARY || 'php', ['artisan', ...args], {
        cwd: root, env: developmentEnvironment(root, values), stdio: 'inherit', windowsHide: true,
    });
    if (result.error) throw new Error('Impossible de lancer PHP.');
    process.exitCode = result.status ?? 1;
} catch (error) {
    console.error(error.message);
    process.exitCode = 1;
}
