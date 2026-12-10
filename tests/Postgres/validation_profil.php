<?php

use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
$schema = 'test_profil_'.bin2hex(random_bytes(6));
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
    DB::unprepared("CREATE TABLE compte (idcompte SERIAL PRIMARY KEY, nom VARCHAR(150), prenom VARCHAR(150), emailconnexion VARCHAR(254), creele TIMESTAMP, statut VARCHAR(50));
        CREATE TABLE lieu (idlieu SERIAL PRIMARY KEY, ville VARCHAR(255), codepostal CHAR(5), rue VARCHAR(255), departement VARCHAR(3), latitude DECIMAL(9,6), longitude DECIMAL(9,6),
            CHECK (latitude BETWEEN -90 AND 90), CHECK (longitude BETWEEN -180 AND 180), CHECK ((latitude IS NULL) = (longitude IS NULL)));
        CREATE TABLE benevole (idbenevole SERIAL PRIMARY KEY, idcompte INT UNIQUE REFERENCES compte(idcompte), idlieu INT REFERENCES lieu(idlieu),
            telephone VARCHAR(30), photo TEXT, presentation TEXT, motivation TEXT, diponible BOOLEAN);
        CREATE TABLE domaine (codedomaine VARCHAR(40) PRIMARY KEY, libelle VARCHAR(255));
        CREATE TABLE type_activite (codeactivite VARCHAR(40) PRIMARY KEY, libelle VARCHAR(255));
        CREATE TABLE preferer_domaine (idbenevole INT REFERENCES benevole(idbenevole), codedomaine VARCHAR(40) REFERENCES domaine(codedomaine), PRIMARY KEY(idbenevole,codedomaine));
        CREATE TABLE preferer_activite (idbenevole INT REFERENCES benevole(idbenevole), codeactivite VARCHAR(40) REFERENCES type_activite(codeactivite), PRIMARY KEY(idbenevole,codeactivite));
        CREATE TABLE disponibilite (iddisponibilite SERIAL PRIMARY KEY, idbenevole INT REFERENCES benevole(idbenevole), periode VARCHAR(255), jours VARCHAR(255));
        CREATE TABLE association (idassociation SERIAL PRIMARY KEY, nom TEXT, idlieu INT REFERENCES lieu(idlieu), statutverification TEXT);
        CREATE TABLE adhesion_membre (idadhesionmembre SERIAL PRIMARY KEY, idassociation INT REFERENCES association(idassociation), idcompte INT REFERENCES compte(idcompte), role TEXT, actif BOOLEAN);
        CREATE TABLE mission (idmission SERIAL PRIMARY KEY);
        INSERT INTO lieu(ville,codepostal,rue) VALUES ('Annecy','74000','1 rue publique');
        INSERT INTO domaine VALUES ('ENVIRONNEMENT','Environnement');
        INSERT INTO type_activite VALUES ('COLLECTE','Collecte');");
    $migration = require __DIR__.'/../../database/migrations/2026_12_10_000004_protect_volunteer_locations.php';
    $migration->up();
    $verifier(Schema::hasColumn('lieu', 'adresse_benevole_privee') && ! DB::table('lieu')->value('adresse_benevole_privee'), 'Migration additive : le lieu existant reste public et son contenu est conservé.');
    $compte = Compte::create(['nom' => 'Test', 'prenom' => 'Profil', 'emailconnexion' => 'profil@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $b = Benevole::create(['idcompte' => $compte->idcompte, 'idlieu' => 1, 'diponible' => true]);
    Auth::setUser($compte);
    $donnees = ['rue' => '12 rue privée', 'ville' => 'Annecy', 'codepostal' => '74000', 'latitude' => '45.899247', 'longitude' => '6.129384',
        'telephone' => '06 12 34 56 78', 'presentation' => 'Profil fictif PostgreSQL', 'motivation' => 'Participer', 'disponible' => '1',
        'domaines' => ['ENVIRONNEMENT', 'ENVIRONNEMENT'], 'activites' => ['COLLECTE', 'COLLECTE'], 'disponibilites' => ['JOURNEE_SEMAINE']];
    $reponse = $kernel->handle(Request::create('/espace-benevole/profil', 'PUT', $donnees));
    $b = $b->fresh();
    $verifier($reponse->getStatusCode() === 302 && $b->presentation === 'Profil fictif PostgreSQL' && $b->idlieu !== 1, 'Le profil est enregistré par HTTP dans PostgreSQL avec une adresse distincte.');
    $verifier($b->lieu->adresse_benevole_privee && $b->lieu->latitude === '45.899247' && DB::table('lieu')->where('idlieu', 1)->value('rue') === '1 rue publique', 'Adresse et coordonnées privées conservées ; lieu partagé inchangé.');
    $verifier($b->domaines()->count() === 1 && $b->activites()->count() === 1, 'Les clés composées ne provoquent pas d’erreur sur des choix en double.');
    $membre = Compte::create(['nom' => 'Test', 'prenom' => 'Association', 'emailconnexion' => 'asso@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $asso = DB::table('association')->insertGetId(['nom' => 'Association fictive', 'idlieu' => 1, 'statutverification' => 'VERIFIEE'], 'idassociation');
    DB::table('adhesion_membre')->insert(['idassociation' => $asso, 'idcompte' => $membre->idcompte, 'role' => 'ADMINISTRATEUR', 'actif' => true]);
    Auth::setUser($membre);
    $url = '/associations/'.$asso.'/benevoles';
    $reponse = $kernel->handle(Request::create($url.'?activite=COLLECTE&jours=SEMAINE&periode=JOURNEE'));
    $verifier($reponse->getStatusCode() === 200 && str_contains($reponse->getContent(), 'Profil fictif PostgreSQL'), 'Recherche associative filtrée fonctionnelle sous PostgreSQL.');
    $detail = $kernel->handle(Request::create($url.'/'.$b->idbenevole));
    $verifier($detail->getStatusCode() === 200 && ! str_contains($detail->getContent(), '12 rue privée') && ! str_contains($detail->getContent(), '0612345678'), 'Le détail associatif ne révèle pas les coordonnées privées.');
    $b->update(['diponible' => false]);
    $reponse = $kernel->handle(Request::create($url.'/'.$b->idbenevole));
    $verifier($reponse->getStatusCode() === 404, 'Un profil indisponible est inaccessible par son URL.');
    Auth::setUser($compte->fresh());
    $reponse = $kernel->handle(Request::create('/espace-benevole/profil', 'PUT', ['disponible' => '1']));
    $verifier($reponse->getStatusCode() === 302 && $b->fresh()->idlieu === null, 'L’effacement de la localisation est persistant.');
    try {
        $migration->down();
        throw new LogicException('Le retour arrière aurait dû protéger les adresses.');
    } catch (RuntimeException $erreur) {
        $verifier(str_contains($erreur->getMessage(), 'privées existent'), 'Un retour arrière ne rend pas les anciennes adresses privées publiques.');
    }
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
