<?php

use App\Http\Controllers\ConnexionController;
use App\Http\Controllers\EngagementController;
use App\Http\Controllers\InscriptionAssociationController;
use App\Http\Controllers\InscriptionBenevoleController;
use App\Http\Controllers\MissionController;
use App\Http\Controllers\MonCompteController;
use App\Http\Controllers\ProfilBenevoleController;
use App\Http\Controllers\TableauDeBordController;
use App\Http\Middleware\VerifierAccesEspace;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/
Route::resource('missions', MissionController::class);
Route::post('/missions/{mission}/archiver', [MissionController::class, 'archiver'])->name('missions.archiver');
Route::post('/missions/{mission}/soumettre', [MissionController::class, 'soumettre'])->name('missions.soumettre');
Route::post('/missions/{mission}/confirmer', [MissionController::class, 'confirmerActualite'])
    ->middleware('auth')
    ->name('missions.confirmer');
Route::get('/mes-missions', [MissionController::class, 'mesMissions'])
    ->middleware('auth')
    ->name('missions.mes-missions');
Route::get('/mes-missions/{mission}/creneaux', [MissionController::class, 'creneaux'])
    ->middleware('auth')
    ->name('missions.creneaux');

Route::middleware('guest')->group(function () {
    Route::get('/inscription/association', [InscriptionAssociationController::class, 'create'])->name('association.register');
    Route::post('/inscription/association', [InscriptionAssociationController::class, 'store'])
        ->middleware('throttle:10,1')->name('association.register.store');

    // Inscription d'un bénévole
    Route::get('/inscription', [InscriptionBenevoleController::class, 'create'])->name('inscription');
    Route::post('/inscription', [InscriptionBenevoleController::class, 'store'])
        ->middleware('throttle:6,1')->name('inscription.store');
    Route::get('/inscription/envoyee', [InscriptionBenevoleController::class, 'envoyee'])->name('inscription.envoyee');
    Route::get('/inscription/attente', [InscriptionBenevoleController::class, 'attente'])->name('inscription.attente');
    Route::post('/inscription/renvoyer', [InscriptionBenevoleController::class, 'renvoyer'])
        ->middleware('throttle:5,1,renvoi-benevole')->name('inscription.renvoyer');

    Route::get('/connexion', [ConnexionController::class, 'create'])->name('login');
    Route::post('/connexion', [ConnexionController::class, 'store'])->name('login.store');
});

// Lien de validation reçu par mail (signé, expire au bout de 60 min)
Route::get('/email/verifier/{id}/{hash}', [InscriptionBenevoleController::class, 'verifier'])
    ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::get('/association/en-attente', \App\Http\Controllers\AttenteAssociationController::class)
        ->name('association.attente');
    Route::post('/deconnexion', [ConnexionController::class, 'destroy'])->name('logout');
    Route::get('/tableau-de-bord', [TableauDeBordController::class, 'index'])->name('dashboard');
    Route::get('/espace-benevole', [TableauDeBordController::class, 'benevole'])
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.dashboard');

    Route::get('/mon-compte', MonCompteController::class)
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.compte');
    // Préférences d'e-mails informatifs, communes à tous les espaces.
    Route::put('/mon-compte/notifications', [\App\Http\Controllers\PreferenceNotificationController::class, 'update'])
        ->middleware('throttle:10,1')->name('compte.notifications.update');
    Route::post('/missions/{mission}/inscription', [EngagementController::class, 'inscrire'])
        ->middleware('throttle:20,1')->name('missions.inscrire');
    Route::post('/missions/{mission}/candidature', [EngagementController::class, 'candidater'])
        ->middleware('throttle:20,1')->name('missions.candidater');

    // Profil du bénévole
    Route::middleware(VerifierAccesEspace::class.':benevole')->group(function () {
        Route::get('/espace-benevole/engagements', [\App\Http\Controllers\EngagementsBenevoleController::class, 'index'])->name('benevole.engagements');
        Route::post('/espace-benevole/engagements/{engagement}/desinscription', [\App\Http\Controllers\EngagementsBenevoleController::class, 'desinscrire'])->middleware('throttle:20,1')->name('benevole.engagements.desinscrire');
        Route::post('/espace-benevole/engagements/{engagement}/retrait', [\App\Http\Controllers\EngagementsBenevoleController::class, 'retirerCandidature'])->middleware('throttle:20,1')->name('benevole.engagements.retirer');
        Route::get('/espace-benevole/engagements/{engagement}/conversation', [\App\Http\Controllers\EngagementsBenevoleController::class, 'conversation'])->name('benevole.engagements.conversation');
        Route::post('/espace-benevole/engagements/{engagement}/conversation/messages', [\App\Http\Controllers\EngagementsBenevoleController::class, 'envoyer'])->middleware('throttle:20,1')->name('benevole.engagements.conversation.messages');
        Route::post('/espace-benevole/engagements/{engagement}/conversation/archiver', [\App\Http\Controllers\EngagementsBenevoleController::class, 'archiver'])->middleware('throttle:10,1')->name('benevole.engagements.conversation.archiver');
        Route::get('/espace-benevole/engagements/{engagement}/attestation', [\App\Http\Controllers\EngagementsBenevoleController::class, 'attestation'])->name('benevole.engagements.attestation');
        Route::get('/espace-benevole/favoris', [MissionController::class, 'favoris'])->name('benevole.favoris');
        Route::post('/missions/{mission}/favori', [MissionController::class, 'favori'])->middleware('throttle:20,1')->name('missions.favori');
    });
    Route::get('/espace-benevole/profil', [ProfilBenevoleController::class, 'edit'])
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.profil');
    Route::put('/espace-benevole/profil', [ProfilBenevoleController::class, 'update'])
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.profil.update');

    Route::get('/espace-asso', [TableauDeBordController::class, 'association'])
        ->middleware(VerifierAccesEspace::class.':association')->name('association.dashboard');

    Route::get('/espace-personnel', [TableauDeBordController::class, 'personnel'])
        ->middleware(VerifierAccesEspace::class.':personnel')->name('personnel.dashboard');
});

Route::get('/', function () {
    return view('welcome');
});

require __DIR__.'/admin.php';

Route::middleware(['auth', VerifierAccesEspace::class.':association'])->group(function () {
    Route::get('/associations/{association}/suivi-engagements', \App\Http\Controllers\SuiviEngagementsAssociationController::class)->name('association.engagements');
    Route::get('/associations/{association}/mises-en-relation', [\App\Http\Controllers\MisesEnRelationController::class, 'index'])->name('association.mises-en-relation');
    Route::get('/associations/{association}/mises-en-relation/{conversation}', [\App\Http\Controllers\MisesEnRelationController::class, 'show'])->name('association.mises-en-relation.show');
    Route::post('/associations/{association}/mises-en-relation/{conversation}/messages', [\App\Http\Controllers\MisesEnRelationController::class, 'envoyer'])->middleware('throttle:20,1')->name('association.mises-en-relation.messages');
    Route::post('/associations/{association}/mises-en-relation/{conversation}/participation', [\App\Http\Controllers\MisesEnRelationController::class, 'participation'])->middleware('throttle:10,1')->name('association.mises-en-relation.participation');
    Route::post('/associations/{association}/mises-en-relation/{conversation}/archiver', [\App\Http\Controllers\MisesEnRelationController::class, 'archiver'])->middleware('throttle:10,1')->name('association.mises-en-relation.archiver');
    Route::post('/associations/{association}/mises-en-relation/{conversation}/accomplie', [\App\Http\Controllers\MisesEnRelationController::class, 'accomplie'])->middleware('throttle:10,1')->name('association.mises-en-relation.accomplie');
    Route::get('/associations/{association}/benevoles', [\App\Http\Controllers\CommunauteBenevoleController::class, 'index'])->name('association.benevoles.index');
    Route::get('/associations/{association}/benevoles/{benevole}', [\App\Http\Controllers\CommunauteBenevoleController::class, 'show'])->name('association.benevoles.show');
});

Route::get('/medias/images/{chemin}', \App\Http\Controllers\ImagePubliqueController::class)
    ->where('chemin', '.+')->name('medias.image');
Route::put('/associations/{association}/logo', [\App\Http\Controllers\LogoAssociationController::class, 'update'])
    ->middleware(['auth', VerifierAccesEspace::class.':association'])->name('association.logo.update');
