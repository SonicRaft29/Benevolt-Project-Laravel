import { existsSync } from 'node:fs';
import { resolve } from 'node:path';

const allowed = new Set([
    'APP_ENV', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE',
    'DB_USERNAME', 'DB_PASSWORD', 'DB_SEARCH_PATH', 'DB_SSLMODE', 'DB_SSLROOTCERT',
    'BENEVOLT_ALLOW_LEGACY_DB',
    'MAIL_MAILER', 'MAIL_HOST', 'MAIL_PORT', 'MAIL_ENCRYPTION', 'MAIL_USERNAME',
    'MAIL_PASSWORD', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_NAME', 'MAIL_TEST_RECIPIENT',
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
    if (values.MAIL_MAILER !== undefined && !['log', 'smtp'].includes(values.MAIL_MAILER)) {
        throw new Error('Le transport de recette doit être log ou smtp.');
    }
    if (values.MAIL_MAILER === 'smtp') {
        if (values.MAIL_HOST !== 'smtp.gmail.com' || values.MAIL_PORT !== '587' || values.MAIL_ENCRYPTION !== 'tls') {
            throw new Error('La recette Gmail exige smtp.gmail.com, port 587 et TLS.');
        }
        if (!/^[a-zA-Z0-9.]+@gmail\.com$/.test(values.MAIL_USERNAME || '')
            || values.MAIL_FROM_ADDRESS !== values.MAIL_USERNAME
            || values.MAIL_TEST_RECIPIENT !== values.MAIL_USERNAME) {
            throw new Error('L’expéditeur et le destinataire de recette doivent être le même compte Gmail que le compte SMTP.');
        }
        if (!/^[a-zA-Z]{16}$/.test(values.MAIL_PASSWORD || '')) {
            throw new Error('Un mot de passe d’application Gmail de 16 lettres est attendu.');
        }
    }
    if (values.MAIL_FROM_NAME && /[\r\n]/.test(values.MAIL_FROM_NAME)) {
        throw new Error('Le nom d’expéditeur ne doit pas contenir de saut de ligne.');
    }
    return { ...values };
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
        MAIL_MAILER: values.MAIL_MAILER || 'log',
        MAIL_URL: '',
        MAIL_HOST: values.MAIL_HOST || '',
        MAIL_PORT: values.MAIL_PORT || '',
        MAIL_ENCRYPTION: values.MAIL_ENCRYPTION || '',
        MAIL_USERNAME: values.MAIL_USERNAME || '',
        MAIL_PASSWORD: values.MAIL_PASSWORD || '',
        MAIL_FROM_ADDRESS: values.MAIL_FROM_ADDRESS || 'hello@example.test',
        MAIL_FROM_NAME: values.MAIL_FROM_NAME || 'Benevolt',
        MAIL_TEST_RECIPIENT: values.MAIL_TEST_RECIPIENT || '',
        QUEUE_CONNECTION: 'sync',
        SESSION_DRIVER: 'file',
        SESSION_SECURE_COOKIE: 'false',
    };
}
