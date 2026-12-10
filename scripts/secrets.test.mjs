import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { developmentEnvironment, validateSecrets } from './secrets.mjs';
import { loadPasswordSecrets } from './password-secrets.mjs';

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
        assert.throws(() => loadPasswordSecrets(join(directory, 'absent.json')), /absente/);
        const file = join(directory, 'clear.json');
        writeFileSync(file, JSON.stringify(example));
        assert.throws(() => loadPasswordSecrets(file), /aucun fichier clair/);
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



test('refuse un fichier age destiné à une clé privée au lieu d’un mot de passe', () => {
    const directory = temporaryDirectory();
    try {
        const file = join(directory, 'key.age');
        writeFileSync(file, 'age-encryption.org/v1\n-> X25519 destinataire\n');
        assert.throws(() => loadPasswordSecrets(file), /mot de passe est attendu/);
    } finally { cleanup(directory); }
});

const smtp = {
    ...example, MAIL_MAILER: 'smtp', MAIL_HOST: 'smtp.gmail.com', MAIL_PORT: '587', MAIL_ENCRYPTION: 'tls',
    MAIL_USERNAME: 'recette@gmail.com', MAIL_PASSWORD: 'abcdefghijklmnop',
    MAIL_FROM_ADDRESS: 'recette@gmail.com', MAIL_FROM_NAME: 'Benevolt', MAIL_TEST_RECIPIENT: 'recette@gmail.com',
};

test('charge le SMTP de recette sans exposer de secret dans le fichier dotenv', () => {
    const directory = temporaryDirectory();
    try {
        const env = developmentEnvironment(directory, smtp, {MAIL_URL:'ancien-dsn',MAIL_PASSWORD:'ancien'});
        assert.equal(env.MAIL_MAILER, 'smtp');
        assert.equal(env.MAIL_PASSWORD, smtp.MAIL_PASSWORD);
        assert.equal(env.MAIL_TEST_RECIPIENT, smtp.MAIL_USERNAME);
        assert.equal(env.MAIL_URL, '');
    } finally { cleanup(directory); }
});

for (const [label, patch] of [
    ['un autre destinataire', {MAIL_TEST_RECIPIENT:'autre@example.test'}],
    ['un destinataire absent', {MAIL_TEST_RECIPIENT:''}],
    ['un autre expéditeur', {MAIL_FROM_ADDRESS:'autre@gmail.com'}],
    ['un serveur SMTP différent', {MAIL_HOST:'smtp.example.test'}],
    ['un envoi sans TLS', {MAIL_ENCRYPTION:''}],
    ['un port SMTP différent', {MAIL_PORT:'25'}],
    ['un mot de passe principal au lieu du mot de passe d’application', {MAIL_PASSWORD:'MotDePasseHabituel!2026'}],
    ['une URL de transport non contrôlée', {MAIL_URL:'smtp://exemple'}],
    ['une injection dans le nom expéditeur', {MAIL_FROM_NAME:'Benevolt\r\nBcc: autre@example.test'}],
]) {
    test(`refuse pour le SMTP de recette : ${label}`, () => assert.throws(() => validateSecrets({...smtp,...patch})));
}
