<?php

// Test d’intégration sur un PostgreSQL local, dans un schéma temporaire annulé en fin de test.
use App\Models\Administrateur;
use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$host = getenv('BENEVOLT_TEST_PG_HOST') ?: '127.0.0.1';
if (! in_array($host, ['127.0.0.1', '::1'], true)) {
    throw new RuntimeException('Ce test accepte uniquement un PostgreSQL local.');
}
foreach (['APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'SESSION_DRIVER' => 'array',
    'CACHE_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4'] as $name => $value) {
    putenv($name.'='.$value);
    $_ENV[$name] = $_SERVER[$name] = $value;
}
$app = require __DIR__.'/../../bootstrap/app.php';
$app->instance('request', Request::create('http://127.0.0.1'));
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$schema = 'test_statuts_'.bin2hex(random_bytes(6));
config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
    'driver' => 'pgsql', 'host' => $host, 'port' => getenv('BENEVOLT_TEST_PG_PORT') ?: '55487',
    'database' => getenv('BENEVOLT_TEST_PG_DATABASE') ?: 'postgres',
    'username' => getenv('BENEVOLT_TEST_PG_USER') ?: 'benevolt_test',
    'password' => getenv('BENEVOLT_TEST_PG_PASSWORD') ?: '', 'charset' => 'utf8', 'prefix' => '', 'sslmode' => 'prefer', 'search_path' => $schema,
]]);
DB::purge('pgsql');
$verifier = function (bool $ok, string $message): void {
    if (! $ok) {
        throw new RuntimeException($message);
    }
    echo "OK : $message\n";
};
$rejeter = function (callable $action) use ($verifier): void {
    DB::beginTransaction();
    try {
        $action();
    } catch (QueryException $erreur) {
        DB::rollBack();
        $verifier($erreur->getCode() === '23514', 'Le statut interdit est rejeté par PostgreSQL (23514).');

        return;
    }
    DB::rollBack();
    throw new RuntimeException('La contrainte aurait dû rejeter ce statut.');
};
$codeSortie = 0;
try {
    DB::beginTransaction();
    DB::statement('CREATE SCHEMA '.$schema);
    DB::statement('SET LOCAL search_path TO '.$schema);
    DB::unprepared("CREATE TABLE compte (
        idcompte SERIAL PRIMARY KEY, nom VARCHAR(150) NOT NULL, prenom VARCHAR(150) NOT NULL,
        emailconnexion VARCHAR(254) UNIQUE NOT NULL, creele TIMESTAMP NOT NULL, emailvalide BOOLEAN,
        motdepassehache VARCHAR(255), statut VARCHAR(50),
        CONSTRAINT ck_compte_statut CHECK (statut IN ('EN_ATTENTE','ACTIF','SUSPENDU','DESACTIVE'))
    );
    CREATE TABLE benevole (idbenevole SERIAL PRIMARY KEY, idcompte INT UNIQUE REFERENCES compte(idcompte), diponible BOOLEAN);
    CREATE TABLE administrateur (idadministrateur SERIAL PRIMARY KEY, idcompte INT UNIQUE REFERENCES compte(idcompte), service VARCHAR(50));
    CREATE TABLE association (idassociation SERIAL PRIMARY KEY);
    CREATE TABLE adhesion_membre (idadhesionmembre SERIAL PRIMARY KEY, idcompte INT REFERENCES compte(idcompte), idassociation INT, role VARCHAR(50), actif BOOLEAN);
    ");
    (require __DIR__.'/../../database/migrations/2026_12_09_000001_create_administration_tables.php')->up();
    $migration = require __DIR__.'/../../database/migrations/2026_12_10_000001_allow_refused_and_deleted_account_statuses.php';
    $acteur = Compte::create(['nom' => 'Test', 'prenom' => 'Personnel', 'emailconnexion' => 'equipe@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $personnel = new Administrateur;
    $personnel->forceFill(['idcompte' => $acteur->idcompte, 'service' => 'Engagement'])->save();
    $compte = Compte::create(['nom' => 'Test', 'prenom' => 'Bénévole', 'emailconnexion' => 'benevole@example.test', 'creele' => now(), 'statut' => 'EN_ATTENTE', 'motdepassehache' => 'CompteTest!2026']);
    Benevole::create(['idcompte' => $compte->idcompte, 'diponible' => true]);
    $rejeter(fn () => DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => 'SUPPRIME']));
    $rejeter(fn () => DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => 'REFUSE']));
    $migration->up();
    $migration->up();
    foreach (['ACTIF', 'SUSPENDU', 'DESACTIVE', 'REFUSE', 'EN_ATTENTE', null] as $statut) {
        DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => $statut]);
    }
    $verifier(true, 'Migration réexécutable et anciens statuts conservés.');
    $rejeter(fn () => DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => 'INVENTE']));
    $compte->refresh();
    Auth::setUser($acteur);
    $response = $kernel->handle(Request::create('/administration/benevoles/'.$compte->idcompte, 'DELETE', [
        'motif_suppression' => 'Test PostgreSQL local.', 'confirmer_suppression' => '1',
    ]));
    $verifier($response->getStatusCode() === 302, 'La requête HTTP de suppression retourne une redirection sans erreur 500 (HTTP '.$response->getStatusCode().').');
    $verifier($compte->fresh()->estSupprime(), 'Le statut SUPPRIME est enregistré sur PostgreSQL.');
    $verifier($compte->fresh()->motdepassehache === null, 'Le mot de passe est invalidé.');
    $verifier(DB::table('journal_administration')->where('action', 'COMPTE_SUPPRIME')->where('idobjet', $compte->idcompte)->exists(), 'La suppression est journalisée.');
    try {
        $migration->down();
        throw new LogicException('Le retour arrière aurait dû être refusé.');
    } catch (RuntimeException $exception) {
        $verifier(str_starts_with($exception->getMessage(), 'Retour arrière impossible'), 'Un retour arrière ne modifie pas les comptes utilisant les nouveaux statuts.');
    }
    $verifier($compte->fresh()->estSupprime(), 'Le compte reste supprimé après le retour arrière refusé.');
    DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => 'EN_ATTENTE']);
    $migration->down();
    $rejeter(fn () => DB::table('compte')->where('idcompte', $compte->idcompte)->update(['statut' => 'SUPPRIME']));
    echo "Tests PostgreSQL terminés ; schéma et données temporaires annulés.\n";
} catch (Throwable $erreur) {
    fwrite(STDERR, $erreur::class.': '.$erreur->getMessage()."\n");
    $codeSortie = 1;
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
}
exit($codeSortie);
