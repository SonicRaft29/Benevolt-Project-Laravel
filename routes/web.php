<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\MissionController;
use App\Http\Controllers\ConnexionController;
use App\Http\Controllers\TableauDeBordController;
use App\Http\Controllers\MonCompteController;
use App\Http\Controllers\EngagementController;
use App\Http\Controllers\InscriptionAssociationController;
use App\Http\Middleware\VerifierAccesEspace;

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
Route::get('/mes-missions', [MissionController::class, 'mesMissions'])
    ->middleware('auth')
    ->name('missions.mes-missions');

Route::middleware('guest')->group(function () {
    Route::get('/inscription/association', [InscriptionAssociationController::class, 'create'])->name('association.register');
    Route::post('/inscription/association', [InscriptionAssociationController::class, 'store'])
        ->middleware('throttle:10,1')->name('association.register.store');
    Route::get('/connexion', [ConnexionController::class, 'create'])->name('login');
    Route::post('/connexion', [ConnexionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/deconnexion', [ConnexionController::class, 'destroy'])->name('logout');
    Route::get('/tableau-de-bord', [TableauDeBordController::class, 'index'])->name('dashboard');
    Route::get('/espace-benevole', [TableauDeBordController::class, 'benevole'])
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.dashboard');
    Route::get('/mon-compte', MonCompteController::class)
        ->middleware(VerifierAccesEspace::class.':benevole')->name('benevole.compte');
    Route::post('/missions/{mission}/inscription', [EngagementController::class, 'inscrire'])
        ->middleware('throttle:20,1')->name('missions.inscrire');
    Route::post('/missions/{mission}/candidature', [EngagementController::class, 'candidater'])
        ->middleware('throttle:20,1')->name('missions.candidater');
    Route::get('/espace-asso', [TableauDeBordController::class, 'association'])
        ->middleware(VerifierAccesEspace::class.':association')->name('association.dashboard');
});

Route::get('/', function () {
    return view('welcome');
});

