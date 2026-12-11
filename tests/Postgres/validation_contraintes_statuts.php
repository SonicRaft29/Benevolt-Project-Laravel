<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$hote = getenv('BENEVOLT_TEST_PG_HOST') ?: '127.0.0.1';
if (! in_array($hote, ['127.0.0.1', '::1'], true)) {
    throw new RuntimeException('Ce test accepte uniquement un PostgreSQL local.');
}
foreach (['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array'] as $nom => $valeur) {
    putenv($nom.'='.$valeur);
    $_ENV[$nom] = $_SERVER[$nom] = $valeur;
}
$app = require __DIR__.'/../../bootstrap/app.php';
$app->instance('request', Request::create('http://127.0.0.1'));
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$schema = 'test_statuts_'.bin2hex(random_bytes(6));
config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
    'driver' => 'pgsql', 'host' => $hote, 'port' => getenv('BENEVOLT_TEST_PG_PORT') ?: '55487',
    'database' => getenv('BENEVOLT_TEST_PG_DATABASE') ?: 'postgres', 'username' => getenv('BENEVOLT_TEST_PG_USER') ?: 'benevolt_test',
    'password' => getenv('BENEVOLT_TEST_PG_PASSWORD') ?: '', 'charset' => 'utf8', 'prefix' => '', 'search_path' => $schema, 'sslmode' => 'prefer',
]]);
DB::purge('pgsql');
$verifier = static function (bool $ok, string $message): void {
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo "OK : $message\n";
};
$sortie = 0;
try {
    DB::beginTransaction();
    DB::statement('CREATE SCHEMA '.$schema);
    // Schéma proche de la base partagée : contraintes d'origine qui refusent les nouveaux statuts.
    DB::unprepared("CREATE TABLE engagement (idengagement SERIAL PRIMARY KEY, idbenevole INT, idoffremission INT, date_creation TIMESTAMP);
        CREATE TABLE mission (idmission SERIAL PRIMARY KEY, statut TEXT CHECK (statut IN ('BROUILLON','EN_ATTENTE_MODERATION','PUBLIEE','REFUSEE','ARCHIVEE')), titre TEXT);
        CREATE TABLE candidature (idengagement INT PRIMARY KEY REFERENCES engagement(idengagement), statut TEXT CHECK (statut IN ('EN_COURS','ACCEPTEE','REFUSEE','ARCHIVEE')), motif_archivage TEXT, CHECK (statut <> 'ARCHIVEE' OR motif_archivage IS NOT NULL));
        CREATE TABLE dossier_controle (iddossiercontrole SERIAL PRIMARY KEY, statut TEXT CHECK (statut IN ('EN_COURS','ACCEPTE','REFUSE')), ouvertle TIMESTAMP);
        CREATE TABLE etape_controle (idetapecontrole SERIAL PRIMARY KEY, decision TEXT CHECK (decision IN ('PUBLIEE','REFUSEE')), date TIMESTAMP);");
    DB::table('engagement')->insert(['idbenevole' => 1, 'idoffremission' => 1, 'date_creation' => now()]);
    DB::table('candidature')->insert(['idengagement' => 1, 'statut' => 'ACCEPTEE']);
    DB::table('mission')->insert(['statut' => 'PUBLIEE', 'titre' => 'Mission existante']);

    // Avant migration : les nouveaux statuts sont refusés (reproduit les erreurs 500 constatées).
    $rejete = static function (callable $fn): bool {
        try {
            $fn();

            return false;
        } catch (Throwable) {
            return true;
        }
    };
    $verifier($rejete(fn () => DB::table('candidature')->where('idengagement', 1)->update(['statut' => 'PARTICIPATION_VALIDEE'])),
        'Avant migration, PARTICIPATION_VALIDEE est refusé (reproduction du bug de validation de participation).');
    $verifier($rejete(fn () => DB::table('mission')->where('idmission', 1)->update(['statut' => 'EN_ATTENTE_JURIDIQUE'])),
        'Avant migration, EN_ATTENTE_JURIDIQUE est refusé (reproduction du bug de publication d\'annonce).');

    // Application de la migration 000010.
    (require __DIR__.'/../../database/migrations/2026_12_10_000010_relax_statut_constraints.php')->up();

    DB::table('candidature')->where('idengagement', 1)->update(['statut' => 'PARTICIPATION_VALIDEE']);
    $verifier(DB::table('candidature')->value('statut') === 'PARTICIPATION_VALIDEE', 'Après migration, la validation de participation (PARTICIPATION_VALIDEE) est enregistrée.');
    DB::table('mission')->where('idmission', 1)->update(['statut' => 'EN_ATTENTE_JURIDIQUE']);
    $verifier(DB::table('mission')->value('statut') === 'EN_ATTENTE_JURIDIQUE', 'Après migration, la soumission d\'une annonce sensible (EN_ATTENTE_JURIDIQUE) est enregistrée.');
    DB::table('mission')->where('idmission', 1)->update(['statut' => 'MODIFICATIONS_DEMANDEES']);
    $verifier(DB::table('mission')->value('statut') === 'MODIFICATIONS_DEMANDEES', 'MODIFICATIONS_DEMANDEES est accepté.');
    DB::table('dossier_controle')->insert(['statut' => 'MODIFICATIONS_DEMANDEES', 'ouvertle' => now()]);
    $verifier(true, 'dossier_controle accepte MODIFICATIONS_DEMANDEES.');
    DB::table('etape_controle')->insert(['decision' => 'AVIS_FAVORABLE', 'date' => now()]);
    $verifier(true, 'etape_controle accepte AVIS_FAVORABLE.');

    // La règle métier d'archivage avec motif est conservée.
    $verifier($rejete(fn () => DB::table('candidature')->where('idengagement', 1)->update(['statut' => 'ARCHIVEE', 'motif_archivage' => null])),
        'Une candidature archivée sans motif reste refusée (règle métier conservée).');
    DB::table('candidature')->where('idengagement', 1)->update(['statut' => 'ARCHIVEE', 'motif_archivage' => 'Sans réponse.']);
    $verifier(true, 'Une candidature archivée avec motif est acceptée.');
    echo "Tests PostgreSQL terminés ; schéma et données temporaires annulés.\n";
} catch (Throwable $erreur) {
    fwrite(STDERR, $erreur::class.': '.$erreur->getMessage()."\n");
    $sortie = 1;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
exit($sortie);
