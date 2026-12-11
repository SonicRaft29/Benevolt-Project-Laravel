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
$schema = 'test_retraits_'.bin2hex(random_bytes(6));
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
        CREATE TABLE lieu (idlieu SERIAL PRIMARY KEY, ville TEXT, codepostal CHAR(5), rue TEXT, adresse_benevole_privee BOOLEAN DEFAULT FALSE);
        CREATE TABLE association (idassociation SERIAL PRIMARY KEY, nom TEXT, statutverification TEXT);
        CREATE TABLE adhesion_membre (idadhesionmembre SERIAL PRIMARY KEY, idcompte INT REFERENCES compte(idcompte), idassociation INT REFERENCES association(idassociation), role TEXT, actif BOOLEAN);
        CREATE TABLE mission (idmission SERIAL PRIMARY KEY, idassociation INT REFERENCES association(idassociation), idadhesionmembre INT REFERENCES adhesion_membre(idadhesionmembre), titre TEXT, description TEXT, nature TEXT, modalitepresence TEXT, inscriptiondirecte BOOLEAN, sensible BOOLEAN, statut TEXT);
        CREATE TABLE creneau (idcreneau SERIAL PRIMARY KEY, idmission INT REFERENCES mission(idmission), debut_creneau TIMESTAMP, fin_creneau TIMESTAMP CHECK(fin_creneau>debut_creneau));
        CREATE TABLE offre_mission (idoffremission SERIAL PRIMARY KEY, idmission INT REFERENCES mission(idmission), idlieu INT REFERENCES lieu(idlieu), idcreneau INT REFERENCES creneau(idcreneau), capacite INT CHECK(capacite>=0));
        CREATE TABLE engagement (idengagement SERIAL PRIMARY KEY, idbenevole INT REFERENCES benevole(idbenevole), idoffremission INT REFERENCES offre_mission(idoffremission), date_creation TIMESTAMP);
        CREATE TABLE inscription (idengagement INT PRIMARY KEY REFERENCES engagement(idengagement), statut TEXT CHECK(statut IN('CONFIRMEE','ANNULEE')), date_confirmation TIMESTAMP, date_annulation TIMESTAMP,
            CHECK ((statut='ANNULEE')=(date_annulation IS NOT NULL)), CHECK(date_annulation>=date_confirmation));
        CREATE TABLE conversation (idconversation SERIAL PRIMARY KEY, idbenevole INT REFERENCES benevole(idbenevole), idassociation INT REFERENCES association(idassociation), adh_idadhesionmembre INT REFERENCES adhesion_membre(idadhesionmembre),
            date_ouverture TIMESTAMP, date_fermeture TIMESTAMP, motif_fermeture TEXT, archivee BOOLEAN, motifarchivage TEXT, CHECK(date_fermeture>=date_ouverture), CHECK(motif_fermeture IS NULL OR date_fermeture IS NOT NULL));
        CREATE TABLE candidature (idengagement INT PRIMARY KEY REFERENCES engagement(idengagement), idconversation INT UNIQUE REFERENCES conversation(idconversation),
            statut TEXT CHECK(statut IN('EN_COURS','ACCEPTEE','REFUSEE','ARCHIVEE')), etat_instruction TEXT CHECK(etat_instruction IN('A_VERIFIER','EN_ATTENTE','TRAITEE')),
            date_transmise TIMESTAMP, motif_archivage TEXT, message_initial TEXT, CHECK(statut<>'ARCHIVEE' OR motif_archivage IS NOT NULL));
        CREATE TABLE message (idmessage SERIAL PRIMARY KEY, idconversation INT REFERENCES conversation(idconversation), idcompte INT REFERENCES compte(idcompte), contenue TEXT, date_envoye TIMESTAMP);
        CREATE TABLE participation (idparticipation SERIAL PRIMARY KEY, idengagement INT UNIQUE REFERENCES engagement(idengagement), debuteffectif TIMESTAMP, date_validation TIMESTAMP, date_accomplie TIMESTAMP CHECK(date_accomplie>=debuteffectif));
        INSERT INTO lieu(ville,codepostal,rue) VALUES('Annecy','74000','Lieu de test');
        INSERT INTO association(nom,statutverification) VALUES('Association fictive','VERIFIEE');");
    $compte = Compte::create(['nom' => 'Test', 'prenom' => 'Bénévole', 'emailconnexion' => 'benevole@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    $benevole = Benevole::create(['idcompte' => $compte->idcompte]);
    $membre = Compte::create(['nom' => 'Test', 'prenom' => 'Référent', 'emailconnexion' => 'asso@example.test', 'creele' => now(), 'statut' => 'ACTIF']);
    DB::table('adhesion_membre')->insert(['idcompte' => $membre->idcompte, 'idassociation' => 1, 'role' => 'ADMINISTRATEUR', 'actif' => true]);
    $mission = App\Models\Mission::create(['idassociation' => 1, 'idadhesionmembre' => 1, 'titre' => 'Collecte fictive', 'description' => 'Test', 'nature' => 'PONCTUELLE', 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => true, 'sensible' => false, 'statut' => 'PUBLIEE']);
    $creneau = App\Models\Creneau::create(['idmission' => $mission->idmission, 'debut_creneau' => now()->addDay(), 'fin_creneau' => now()->addDay()->addHours(3)]);
    $offre = App\Models\OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1, 'idcreneau' => $creneau->idcreneau, 'capacite' => 1]);
    $engagement = App\Models\Engagement::create(['idbenevole' => $benevole->idbenevole, 'idoffremission' => $offre->idoffremission, 'date_creation' => now()]);
    App\Models\Inscription::create(['idengagement' => $engagement->idengagement, 'statut' => 'CONFIRMEE', 'date_confirmation' => now()]);
    $migration = require __DIR__.'/../../database/migrations/2026_12_10_000005_create_evenements_engagement.php';
    $migration->up();
    $verifier(DB::table('inscription')->count() === 1 && DB::table('inscription')->value('statut') === 'CONFIRMEE', 'La migration du suivi ne modifie pas les inscriptions existantes.');
    Illuminate\Support\Facades\Notification::fake();
    Auth::setUser($compte);
    $url = '/espace-benevole/engagements/'.$engagement->idengagement.'/desinscription';
    $reponse = $kernel->handle(Request::create($url, 'POST', ['confirmation' => '1']));
    $verifier($reponse->getStatusCode() === 302 && $engagement->fresh()->inscription->statut === 'ANNULEE' && $offre->fresh()->placesRestantes() === 1, 'Désinscription HTTP et libération de la place avec les contraintes PostgreSQL réelles de statut/date.');
    $verifier(DB::table('evenement_engagement')->count() === 1 && DB::table('evenement_engagement')->value('visible_association'), 'Le retrait est enregistré pour le suivi associatif.');
    $kernel->handle(Request::create($url, 'POST', ['confirmation' => '1']));
    $verifier(DB::table('evenement_engagement')->count() === 1, 'Une répétition n’ajoute pas un deuxième retrait.');
    $missionReg = App\Models\Mission::create(['idassociation' => 1, 'idadhesionmembre' => 1, 'titre' => 'Mission régulière fictive', 'description' => 'Test', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'inscriptiondirecte' => false, 'sensible' => false, 'statut' => 'PUBLIEE']);
    $offreReg = App\Models\OffreMission::create(['idmission' => $missionReg->idmission, 'idlieu' => 1]);
    $reponse = $kernel->handle(Request::create('/missions/'.$missionReg->idmission.'/candidature', 'POST', ['offre' => $offreReg->idoffremission, 'lieu' => 1, 'message' => 'Message conservé après le retrait.']));
    $candidature = App\Models\Candidature::first();
    $verifier($reponse->getStatusCode() === 302 && $candidature !== null, 'La création de candidature fonctionne sans colonne archivee2, absente du schéma partagé.');
    $reponse = $kernel->handle(Request::create('/espace-benevole/engagements/'.$candidature->idengagement.'/retrait', 'POST', ['confirmation' => '1']));
    $candidature = $candidature->fresh();
    $verifier($reponse->getStatusCode() === 302 && $candidature->statut === 'ARCHIVEE' && $candidature->motif_archivage !== null && $candidature->conversation->archivee,
        'Retrait HTTP : motif obligatoire renseigné et conversation archivée avec une fermeture datée.');
    $verifier(DB::table('message')->count() === 1 && DB::table('message')->value('contenue') === 'Message conservé après le retrait.', 'Les messages restent dans l’historique.');
    $reponse = $kernel->handle(Request::create('/espace-benevole/engagements'));
    $verifier($reponse->getStatusCode() === 200 && str_contains($reponse->getContent(), 'Inscription annulée') && str_contains($reponse->getContent(), 'Candidature archivée'), 'La page privée restitue les états après retrait.');
    Auth::setUser($membre);
    $reponse = $kernel->handle(Request::create('/associations/1/suivi-engagements'));
    $verifier($reponse->getStatusCode() === 200 && str_contains($reponse->getContent(), 'Désinscription') && str_contains($reponse->getContent(), 'Retrait de candidature'), 'Les deux événements sont consultables par le bon responsable associatif.');
    DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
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
