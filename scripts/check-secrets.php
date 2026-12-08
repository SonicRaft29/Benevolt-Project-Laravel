<?php

// Ne charge que les fichiers de configuration : aucun fournisseur métier ni accès SQL.
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';

try {
    (new Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables)->bootstrap($app);
    (new Illuminate\Foundation\Bootstrap\LoadConfiguration)->bootstrap($app);
    $config = $app->make('config');
    $database = $config->get('database.connections.pgsql');
    foreach ([
        'host' => 'DB_HOST', 'port' => 'DB_PORT', 'database' => 'DB_DATABASE',
        'username' => 'DB_USERNAME', 'password' => 'DB_PASSWORD',
        'search_path' => 'DB_SEARCH_PATH', 'sslmode' => 'DB_SSLMODE', 'sslrootcert' => 'DB_SSLROOTCERT',
    ] as $field => $variable) {
        if ((string) ($database[$field] ?? '') !== (string) getenv($variable)) {
            exit(1);
        }
    }
    $key = $config->get('app.key');
    if (!is_string($key) || !str_starts_with($key, 'base64:')
        || strlen(base64_decode(substr($key, 7), true) ?: '') !== 32) {
        exit(1);
    }
    exit($config->get('database.default') === 'pgsql' && $config->get('app.env') === 'local'
        && !$config->get('app.debug') && empty($database['url']) ? 0 : 1);
} catch (Throwable $exception) {
    // Un message brut pourrait contenir des valeurs de configuration.
    exit(1);
}
