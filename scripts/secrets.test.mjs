import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { once } from 'node:events';
import { get } from 'node:http';
import { developmentEnvironment, loadSecrets, validateSecrets } from './secrets.mjs';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const example = {
    APP_ENV: 'local', DB_CONNECTION: 'pgsql', DB_HOST: '127.0.0.1', DB_PORT: '1',
    DB_DATABASE: 'benevolt_test', DB_USERNAME: 'benevolt_test',
    DB_PASSWORD: 'Fictif_é#=&"\'\\_ne_pas_utiliser', DB_SEARCH_PATH: 'public', DB_SSLMODE: 'prefer',
};

function temporaryDirectory() {
    return mkdtempSync(join(tmpdir(), 'benevolt-secrets-test-'));
}

function cleanup(directory) {
    // Supprimer uniquement le répertoire de test explicitement créé sous le dossier temporaire.
    assert.equal(dirname(directory), resolve(tmpdir()));
    assert.match(directory.split(/[\\/]/).at(-1), /^benevolt-secrets-test-/);
    rmSync(directory, { recursive: true, force: true });
}

function readPage(port) {
    return new Promise((resolve, reject) => {
        const request = get(`http://127.0.0.1:${port}/`, response => {
            let body = '';
            response.setEncoding('utf8');
            response.on('data', chunk => { body += chunk; });
            response.on('end', () => resolve({ status: response.statusCode, body }));
            response.on('error', reject);
        });
        request.setTimeout(10000, () => request.destroy(new Error('Délai HTTP dépassé')));
        request.on('error', reject);
    });
}

test('préserve exactement un mot de passe Unicode avec caractères spéciaux', () => {
    assert.equal(validateSecrets(example).DB_PASSWORD, example.DB_PASSWORD);
});

for (const [label, patch] of [
    ['mot de passe absent', { DB_PASSWORD: '' }],
    ['mot de passe faible', { DB_PASSWORD: 'court' }],
    ['modèle non renseigné', { DB_PASSWORD: 'A_RENSEIGNER_DANS_SOPS' }],
    ['environnement de production', { APP_ENV: 'production' }],
    ['variable exécutable injectée', { NODE_OPTIONS: '--require dangereux.js' }],
    ['valeur non textuelle', { DB_PORT: 5432 }],
    ['caractère nul', { DB_PASSWORD: 'fictif-long\0interdit' }],
    ['port invalide', { DB_PORT: '70000' }],
    ['injection dans le DSN', { DB_HOST: 'localhost;autre=valeur' }],
    ['schéma invalide', { DB_SEARCH_PATH: 'public;autre' }],
    ['base distante sans vérification TLS', { DB_HOST: 'dev.example.test', DB_SSLMODE: 'require' }],
    ['option de compatibilité incorrecte', { BENEVOLT_ALLOW_LEGACY_DB: 'oui' }],
]) {
    test(`refuse : ${label}`, () => assert.throws(() => validateSecrets({ ...example, ...patch })));
}

test('accepte une base distante avec vérification TLS complète', () => {
    assert.equal(validateSecrets({ ...example, DB_HOST: 'dev.example.test', DB_SSLMODE: 'verify-full' }).DB_SSLMODE, 'verify-full');
});

test('la compatibilité avec des accès existants doit être explicitement chiffrée dans le fichier', () => {
    const existing = { ...example, DB_HOST: 'existing.example.test', DB_PASSWORD: 'court' };
    assert.throws(() => validateSecrets(existing));
    assert.throws(() => validateSecrets({ ...existing, BENEVOLT_ALLOW_LEGACY_DB: 'false' }));
    assert.equal(validateSecrets({ ...existing, BENEVOLT_ALLOW_LEGACY_DB: 'true' }).DB_PASSWORD, 'court');
    assert.throws(() => validateSecrets({ ...existing, DB_PASSWORD: '', BENEVOLT_ALLOW_LEGACY_DB: 'true' }));
});

test('refuse un fichier absent ou une configuration en clair', () => {
    const directory = temporaryDirectory();
    try {
        assert.throws(() => loadSecrets(join(directory, 'absent.json')), /absente/);
        const file = join(directory, 'clear.json');
        writeFileSync(file, JSON.stringify(example));
        assert.throws(() => loadSecrets(file), /aucun fichier clair/);
    } finally { cleanup(directory); }
});

test('les variables partagées priment sans modifier le parent et neutralisent une ancienne URL', () => {
    const directory = temporaryDirectory();
    try {
        const parent = { DATABASE_URL: 'ancienne-url', DB_PASSWORD: 'ancien', APP_CONFIG_CACHE: 'autre.php' };
        const env = developmentEnvironment(directory, example, parent);
        assert.equal(env.DATABASE_URL, '');
        assert.equal(env.DB_PASSWORD, example.DB_PASSWORD);
        assert.equal(env.APP_CONFIG_CACHE, resolve(directory, 'bootstrap/cache/config.php'));
        assert.equal(env.MAIL_MAILER, 'log');
        assert.equal(parent.DB_PASSWORD, 'ancien');
    } finally { cleanup(directory); }
});

test('refuse un cache Laravel existant au lieu de le supprimer silencieusement', () => {
    const directory = temporaryDirectory();
    try {
        mkdirSync(join(directory, 'bootstrap/cache'), { recursive: true });
        const cache = join(directory, 'bootstrap/cache/config.php');
        writeFileSync(cache, 'cache conservé');
        assert.throws(() => developmentEnvironment(directory, example), /Cache de configuration/);
        assert.equal(readFileSync(cache, 'utf8'), 'cache conservé');
    } finally { cleanup(directory); }
});

const sops = process.env.BENEVOLT_TEST_SOPS_BINARY;
const ageKeygen = process.env.BENEVOLT_TEST_AGE_KEYGEN;

test('SOPS réel : deux collaborateurs, refus d’un tiers, intégrité, PHP et .env inchangé', {
    skip: !sops || !ageKeygen ? 'Définir BENEVOLT_TEST_SOPS_BINARY et BENEVOLT_TEST_AGE_KEYGEN pour le test réel.' : false,
    timeout: 60000,
}, async () => {
    const directory = temporaryDirectory();
    const dotenvBefore = readFileSync(join(root, '.env'));
    let server;
    try {
        const recipients = [];
        for (const name of ['alice', 'bob', 'tiers']) {
            const key = join(directory, `${name}.key`);
            const generated = spawnSync(ageKeygen, ['-o', key], { encoding: 'utf8', windowsHide: true });
            assert.equal(generated.status, 0, 'Création de la clé de test');
            const publicKey = spawnSync(ageKeygen, ['-y', key], { encoding: 'utf8', windowsHide: true });
            assert.equal(publicKey.status, 0);
            if (name !== 'tiers') recipients.push(publicKey.stdout.trim());
        }
        const file = join(directory, 'dev.enc.json');
        const encrypt = values => spawnSync(sops, [
            'encrypt', '--age', recipients.join(','), '--input-type', 'json', '--output-type', 'json',
            '--filename-override', 'secrets/dev.enc.json', '--output', file,
        ], { input: JSON.stringify(values), encoding: 'utf8', windowsHide: true });
        const encrypted = encrypt(example);
        assert.equal(encrypted.status, 0, 'Chiffrement réel');
        assert.ok(!readFileSync(file, 'utf8').includes(example.DB_PASSWORD));
        const envFor = name => ({ ...process.env, SOPS_AGE_KEY_FILE: join(directory, `${name}.key`), SOPS_AGE_KEY: '' });
        for (const name of ['alice', 'bob']) {
            assert.equal(loadSecrets(file, { binary: sops, env: envFor(name) }).DB_PASSWORD, example.DB_PASSWORD);
        }
        assert.throws(() => loadSecrets(file, { binary: sops, env: envFor('tiers') }), /Déchiffrement impossible/);
        const tampered = join(directory, 'tampered.json');
        const modified = JSON.parse(readFileSync(file, 'utf8'));
        modified.DB_HOST = 'autre-hote';
        writeFileSync(tampered, JSON.stringify(modified));
        assert.throws(() => loadSecrets(tampered, { binary: sops, env: envFor('alice') }), /Déchiffrement impossible/);
        const php = process.env.BENEVOLT_PHP_BINARY || 'php';
        const inherited = { ...envFor('alice'), BENEVOLT_SOPS_BINARY: sops };
        const checked = spawnSync(process.execPath, ['scripts/start.mjs', '--check', '--secrets', file], {
            cwd: root, env: inherited, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(checked.status, 0, `Contrôle Laravel : ${checked.stdout}${checked.stderr}`);
        assert.ok(!checked.stdout.includes(example.DB_PASSWORD));
        // Simuler le remplacement du fichier chiffré reçu par pull : nouvelle variable, même .env.
        const updated = { ...example, DB_SSLROOTCERT: join(directory, 'autorite-publique.crt') };
        assert.equal(encrypt(updated).status, 0);
        assert.equal(loadSecrets(file, { binary: sops, env: envFor('bob') }).DB_SSLROOTCERT, updated.DB_SSLROOTCERT);
        const rechecked = spawnSync(process.execPath, ['scripts/start.mjs', '--check', '--secrets', file], {
            cwd: root, env: inherited, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(rechecked.status, 0, 'Nouvelle variable transmise à Laravel sans modifier .env');
        // Tester le serveur sur un port libre ; le compte PostgreSQL fictif ne permet aucun accès distant.
        const probe = createServer();
        probe.listen(0, '127.0.0.1');
        await once(probe, 'listening');
        const port = probe.address().port;
        await new Promise(resolve => probe.close(resolve));
        server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', 'public'], {
            cwd: root, env: developmentEnvironment(root, example, inherited, port),
            windowsHide: true, stdio: ['ignore', 'ignore', 'pipe'],
        });
        let response;
        for (let attempt = 0; attempt < 50; attempt++) {
            try {
                response = await readPage(port);
                break;
            } catch { await new Promise(resolve => setTimeout(resolve, 100)); }
        }
        assert.ok(response, 'Serveur HTTP démarré');
        assert.equal(response.status, 200);
        assert.match(response.body, /benevolt/i);
        assert.deepEqual(readFileSync(join(root, '.env')), dotenvBefore);
    } finally {
        if (server && server.exitCode === null) {
            server.kill();
            await once(server, 'exit');
        }
        cleanup(directory);
    }
});
