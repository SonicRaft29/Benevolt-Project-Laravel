<?php

use App\Models\Compte;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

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
$schema = 'test_medias_'.bin2hex(random_bytes(6));
config(['database.default' => 'pgsql', 'database.connections.pgsql' => [
    'driver' => 'pgsql', 'host' => $hote, 'port' => getenv('BENEVOLT_TEST_PG_PORT') ?: '55487',
    'database' => getenv('BENEVOLT_TEST_PG_DATABASE') ?: 'postgres', 'username' => getenv('BENEVOLT_TEST_PG_USER') ?: 'benevolt_test',
    'password' => getenv('BENEVOLT_TEST_PG_PASSWORD') ?: '', 'charset' => 'utf8', 'prefix' => '', 'search_path' => $schema, 'sslmode' => 'prefer',
]]);
DB::purge('pgsql');
Storage::fake('public');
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
    DB::unprepared("CREATE TABLE compte (idcompte SERIAL PRIMARY KEY, nom TEXT, prenom TEXT, emailconnexion TEXT, creele TIMESTAMP, statut TEXT);
        CREATE TABLE association (idassociation SERIAL PRIMARY KEY, nom TEXT, statutverification TEXT);
        CREATE TABLE adhesion_membre (idadhesionmembre SERIAL PRIMARY KEY, idcompte INT, idassociation INT, role TEXT, actif BOOLEAN);
        CREATE TABLE mission (idmission SERIAL PRIMARY KEY, titre TEXT);
        INSERT INTO mission(titre) VALUES ('Mission existante');
        CREATE TABLE media_association (idmediaassociation SERIAL PRIMARY KEY, idassociation INT REFERENCES association(idassociation), idrapportmission INT,
            type VARCHAR(50),ressource TEXT,accordgalerie BOOLEAN,
            CONSTRAINT ck_media_association_type CHECK (type IN ('PHOTO','VIDEO','DOCUMENT')));");
    $migrationVideo = require __DIR__.'/../../database/migrations/2026_12_10_000002_add_video_presentation_to_missions.php';
    $migrationVideo->up();
    $verifier(Schema::hasColumn('mission', 'videopresentation') && DB::table('mission')->first()->videopresentation === null, 'La vidéo est facultative pour les missions existantes.');
    $verifier(DB::table('mission')->first()->titre === 'Mission existante', 'Le contenu de la mission est conservé.');
    DB::beginTransaction();
    try {
        DB::table('media_association')->insert(['type' => 'LOGO']);
        throw new LogicException('La contrainte aurait dû refuser LOGO.');
    } catch (\Illuminate\Database\QueryException $erreur) {
        DB::rollBack();
        $verifier($erreur->getCode() === '23514', 'Le problème de type LOGO est reproduit avant migration.');
    }
    $migrationLogo = require __DIR__.'/../../database/migrations/2026_12_10_000003_allow_association_logos.php';
    $migrationLogo->up();
    $acteur = Compte::create(['nom' => 'Test', 'prenom' => 'Logo', 'emailconnexion' => 'logo@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $asso = DB::table('association')->insertGetId(['nom' => 'Association fictive', 'statutverification' => 'VERIFIEE'], 'idassociation');
    DB::table('adhesion_membre')->insert(['idcompte' => $acteur->idcompte, 'idassociation' => $asso, 'role' => 'ADMINISTRATEUR', 'actif' => true]);
    Auth::setUser($acteur);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII=');
    $reponse = $kernel->handle(Request::create('/associations/'.$asso.'/logo', 'PUT', [], [], ['logo' => UploadedFile::fake()->createWithContent('logo.png', $png)]));
    $verifier($reponse->getStatusCode() === 302, 'Le téléversement du logo passe par la route HTTP sans erreur 500.');
    $logo = DB::table('media_association')->where('type', 'LOGO')->first();
    $verifier($logo && $logo->idassociation === $asso && Storage::disk('public')->exists($logo->ressource), 'Le logo et son fichier sont enregistrés pour la bonne association.');
    foreach (['PHOTO', 'VIDEO', 'DOCUMENT'] as $type) {
        DB::table('media_association')->insert(['type' => $type]);
    }
    $verifier(DB::table('media_association')->count() === 4, 'Les anciens types de média restent autorisés.');
    $migrationVideo->down();
    $verifier(DB::table('mission')->first()->titre === 'Mission existante', 'La migration vidéo peut être annulée sans supprimer la mission.');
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
