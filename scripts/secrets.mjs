import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { spawnSync } from 'node:child_process';

const allowed = new Set([
    'APP_ENV', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE',
    'DB_USERNAME', 'DB_PASSWORD', 'DB_SEARCH_PATH', 'DB_SSLMODE', 'DB_SSLROOTCERT',
    'BENEVOLT_ALLOW_LEGACY_DB',
]);
const required = [
    'APP_ENV', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE',
    'DB_USERNAME', 'DB_PASSWORD', 'DB_SEARCH_PATH', 'DB_SSLMODE',
];
const loopback = new Set(['localhost', '127.0.0.1', '::1']);

export function validateSecrets(values) {
    if (!values || typeof values !== 'object' || Array.isArray(values)) {
        throw new Error('La configuration doit être un objet JSON à plat.');
    }
    for (const [key, value] of Object.entries(values)) {
        if (!allowed.has(key)) {
            throw new Error('Variable non autorisée : utilisez uniquement les noms du modèle secrets/dev.example.json.');
        }
        if (typeof value !== 'string' || value.includes('\0')) {
            throw new Error('Les variables doivent être des chaînes sans caractère nul.');
        }
    }
    for (const key of required) {
        if (!values[key]?.trim() || values[key].includes('A_RENSEIGNER')) {
            throw new Error(`Variable obligatoire absente ou à renseigner : ${key}.`);
        }
    }
    if (values.BENEVOLT_ALLOW_LEGACY_DB !== undefined
        && !['true', 'false'].includes(values.BENEVOLT_ALLOW_LEGACY_DB)) {
        throw new Error('BENEVOLT_ALLOW_LEGACY_DB doit valoir true ou false.');
    }
    const legacy = values.BENEVOLT_ALLOW_LEGACY_DB === 'true';
    if (values.APP_ENV !== 'local' || values.DB_CONNECTION !== 'pgsql') {
        throw new Error('Ce lanceur est réservé au développement local avec PostgreSQL.');
    }
    if (!/^[a-zA-Z0-9._:-]+$/.test(values.DB_HOST)) {
        throw new Error('DB_HOST doit être un nom de serveur ou une adresse IP.');
    }
    if (!/^\d+$/.test(values.DB_PORT) || Number(values.DB_PORT) < 1 || Number(values.DB_PORT) > 65535) {
        throw new Error('DB_PORT doit être compris entre 1 et 65535.');
    }
    if (!/^[a-zA-Z0-9_-]+$/.test(values.DB_DATABASE)
        || !/^[a-zA-Z0-9_.-]+$/.test(values.DB_USERNAME)
        || !/^[a-zA-Z_][a-zA-Z0-9_]*$/.test(values.DB_SEARCH_PATH)) {
        throw new Error('Noms de base, de rôle ou de schéma non pris en charge par ce lanceur.');
    }
    if (Buffer.byteLength(values.DB_PASSWORD, 'utf8') < 16 && !legacy) {
        throw new Error('Le mot de passe de développement doit comporter au moins 16 octets.');
    }
    const sslModes = new Set(['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full']);
    if (!sslModes.has(values.DB_SSLMODE)) {
        throw new Error('DB_SSLMODE invalide.');
    }
    if (!loopback.has(values.DB_HOST.toLowerCase()) && values.DB_SSLMODE !== 'verify-full' && !legacy) {
        throw new Error('Une base distante doit utiliser DB_SSLMODE=verify-full avec un certificat adapté.');
    }
    return { ...values };
}

export function sopsBinary(env = process.env) {
    if (env.BENEVOLT_SOPS_BINARY) return env.BENEVOLT_SOPS_BINARY;
    if (process.platform === 'win32' && env.LOCALAPPDATA) {
        const portable = resolve(env.LOCALAPPDATA, 'Benevolt/Tools/sops.exe');
        if (existsSync(portable)) return portable;
    }
    return 'sops';
}

export function loadSecrets(file, { binary = 'sops', env = process.env } = {}) {
    if (!existsSync(file)) {
        throw new Error('Configuration chiffrée absente. Consultez docs/secrets.md pour préparer secrets/dev.enc.json.');
    }
    try {
        const document = JSON.parse(readFileSync(file, 'utf8'));
        if (!document.sops?.mac || !document.sops?.age?.length) throw new Error();
    } catch {
        throw new Error('Fichier JSON chiffré SOPS avec destinataires age attendu ; aucun fichier clair n’est accepté.');
    }
    const result = spawnSync(binary, ['decrypt', '--output-type', 'json', file], {
        encoding: 'utf8', env, windowsHide: true, maxBuffer: 1024 * 1024, timeout: 15000,
    });
    if (result.error?.code === 'ENOENT') {
        throw new Error('SOPS est introuvable. Installez-le ou définissez BENEVOLT_SOPS_BINARY.');
    }
    if (result.error || result.status !== 0) {
        // Ne pas relayer stderr : une erreur d'outil peut contenir des valeurs sensibles.
        throw new Error('Déchiffrement impossible. Vérifiez votre clé age et les destinataires du fichier.');
    }
    let values;
    try {
        values = JSON.parse(result.stdout);
    } catch {
        throw new Error('Le contenu déchiffré doit être un objet JSON.');
    }
    return validateSecrets(values);
}

export function developmentEnvironment(root, values, parent = process.env, port = 6210) {
    const cache = resolve(root, 'bootstrap/cache/config.php');
    if (existsSync(cache)) {
        throw new Error('Cache de configuration Laravel présent. Exécutez php artisan config:clear avant de relancer.');
    }
    return {
        ...parent,
        ...validateSecrets(values),
        // Éviter qu'une ancienne URL ou un chemin de cache dans .env annule les variables injectées.
        DATABASE_URL: '',
        DB_SSLROOTCERT: values.DB_SSLROOTCERT || '',
        APP_BASE_PATH: root,
        APP_CONFIG_CACHE: cache,
        APP_ENV: 'local',
        APP_DEBUG: 'false',
        APP_URL: `http://127.0.0.1:${port}`,
        MAIL_MAILER: 'log',
        QUEUE_CONNECTION: 'sync',
        SESSION_DRIVER: 'file',
        SESSION_SECURE_COOKIE: 'false',
    };
}
