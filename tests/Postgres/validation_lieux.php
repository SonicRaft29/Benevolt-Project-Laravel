<?php

use App\Models\Benevole;
use App\Models\Compte;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
$schema = 'test_lieux_'.bin2hex(random_bytes(6));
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
    DB::unprepared("CREATE TABLE compte (idcompte SERIAL PRIMARY KEY, nom TEXT, prenom TEXT, emailconnexion TEXT, creele TIMESTAMP, statut TEXT);
        CREATE TABLE benevole (idbenevole SERIAL PRIMARY KEY, idcompte INT UNIQUE REFERENCES compte(idcompte), photo TEXT);
        CREATE TABLE lieu (idlieu SERIAL PRIMARY KEY, ville TEXT, codepostal CHAR(5), rue TEXT, departement VARCHAR(3), adresse_benevole_privee BOOLEAN NOT NULL DEFAULT FALSE);
        CREATE TABLE domaine (codedomaine VARCHAR(40) PRIMARY KEY, libelle TEXT);
        CREATE TABLE type_activite (codeactivite VARCHAR(40) PRIMARY KEY, libelle TEXT);
        CREATE TABLE association (idassociation SERIAL PRIMARY KEY, nom TEXT, codedomaine VARCHAR(40) REFERENCES domaine(codedomaine), statutverification TEXT);
        CREATE TABLE media_association (idmediaassociation SERIAL PRIMARY KEY, idassociation INT, idrapportmission INT, type TEXT, ressource TEXT);
        CREATE TABLE mission (idmission SERIAL PRIMARY KEY, idassociation INT REFERENCES association(idassociation), titre TEXT, description TEXT, nature TEXT,
            modalitepresence TEXT, inscriptiondirecte BOOLEAN, statut TEXT, publieele TIMESTAMP);
        CREATE TABLE mobiliser_activite (idmission INT, codeactivite VARCHAR(40));
        CREATE TABLE creneau (idcreneau SERIAL PRIMARY KEY, idmission INT REFERENCES mission(idmission), debut_creneau TIMESTAMP, fin_creneau TIMESTAMP, CHECK (fin_creneau > debut_creneau));
        CREATE TABLE offre_mission (idoffremission SERIAL PRIMARY KEY, idmission INT REFERENCES mission(idmission), idlieu INT REFERENCES lieu(idlieu),
            idcreneau INT REFERENCES creneau(idcreneau), capacite INT CHECK (capacite >= 0));
        CREATE TABLE engagement (idengagement SERIAL PRIMARY KEY, idbenevole INT REFERENCES benevole(idbenevole), idoffremission INT REFERENCES offre_mission(idoffremission), date_creation TIMESTAMP);
        CREATE TABLE inscription (idengagement INT PRIMARY KEY REFERENCES engagement(idengagement), statut TEXT CHECK(statut IN ('CONFIRMEE','ANNULEE')), date_confirmation TIMESTAMP);
        CREATE TABLE candidature (idengagement INT PRIMARY KEY REFERENCES engagement(idengagement), statut TEXT, idconversation INT);
        CREATE TABLE conversation (idconversation SERIAL PRIMARY KEY);
        CREATE TABLE participation (idparticipation SERIAL PRIMARY KEY, idengagement INT, date_accomplie TIMESTAMP);
        INSERT INTO domaine VALUES ('SOLIDARITE','Solidarité');
        INSERT INTO association(nom,codedomaine,statutverification) VALUES ('Association fictive','SOLIDARITE','VERIFIEE');
        INSERT INTO lieu(ville,codepostal,rue) VALUES ('Annecy','74000','1 rue publique'), ('Annecy','74000','24 avenue publique');");
    $mission = App\Models\Mission::create(['idassociation' => 1, 'titre' => 'Collecte fictive multi-lieux', 'description' => 'Exemple de test PostgreSQL.',
        'nature' => 'PONCTUELLE', 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => true, 'statut' => 'PUBLIEE', 'publieele' => now()]);
    $creneau = App\Models\Creneau::create(['idmission' => $mission->idmission, 'debut_creneau' => now()->addDays(8), 'fin_creneau' => now()->addDays(8)->addHours(3)]);
    $a = App\Models\OffreMission::create(['idmission' => $mission->idmission, 'idcreneau' => $creneau->idcreneau, 'idlieu' => 1, 'capacite' => 1]);
    $b = App\Models\OffreMission::create(['idmission' => $mission->idmission, 'idcreneau' => $creneau->idcreneau, 'idlieu' => 2, 'capacite' => 5]);
    $compte = Compte::create(['nom' => 'Test', 'prenom' => 'Places', 'emailconnexion' => 'places@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $benevole = Benevole::create(['idcompte' => $compte->idcompte]);
    Auth::forgetUser();
    $reponse = $kernel->handle(Request::create('/missions/'.$mission->idmission.'?lieu=2'));
    $verifier($reponse->getStatusCode() === 200 && str_contains($reponse->getContent(), '5 places restantes') && ! str_contains($reponse->getContent(), 'data-offre="'.$a->idoffremission.'"'), 'Un visiteur consulte seulement les offres du lieu choisi sous PostgreSQL.');
    Auth::setUser($compte);
    $reponse = $kernel->handle(Request::create('/missions/'.$mission->idmission.'/inscription', 'POST', ['offre' => $a->idoffremission, 'lieu' => 1]));
    $verifier($reponse->getStatusCode() === 302 && $a->fresh()->placesRestantes() === 0 && $b->fresh()->placesRestantes() === 5, 'Une inscription consomme la dernière place du bon couple lieu–créneau.');
    $reponse = $kernel->handle(Request::create('/missions/'.$mission->idmission.'?lieu=1'));
    $verifier($reponse->getStatusCode() === 200 && str_contains($reponse->getContent(), 'Complet · 0 place restante') && str_contains($reponse->getContent(), 'Vous êtes inscrit(e)'), 'Le dernier inscrit voit son badge sur un créneau complet.');
    DB::table('inscription')->update(['statut' => 'ANNULEE']);
    $verifier($a->fresh()->placesRestantes() === 1, 'Une inscription annulée ne consomme plus de place.');
    DB::table('inscription')->update(['statut' => 'CONFIRMEE']);
    $autre = Compte::create(['nom' => 'Test', 'prenom' => 'Autre', 'emailconnexion' => 'autre@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    Benevole::create(['idcompte' => $autre->idcompte]);
    Auth::setUser($autre);
    $nombre = DB::table('engagement')->count();
    $kernel->handle(Request::create('/missions/'.$mission->idmission.'/inscription', 'POST', ['offre' => $a->idoffremission, 'lieu' => 1]));
    $verifier(DB::table('engagement')->count() === $nombre, 'Le contrôleur refuse une inscription sur une offre complète, sous verrou PostgreSQL.');
    $kernel->handle(Request::create('/missions/'.$mission->idmission.'/inscription', 'POST', ['offre' => $b->idoffremission, 'lieu' => 1]));
    $verifier(DB::table('engagement')->count() === $nombre, 'Un créneau d’un autre lieu ne crée pas d’engagement.');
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
