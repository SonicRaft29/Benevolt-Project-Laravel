<?php

use App\Http\Controllers\Admin;
use App\Http\Middleware\VerifierAccesAdministration;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', VerifierAccesAdministration::class])->prefix('administration')->name('admin.')->group(function () {
    Route::get('/', Admin\AccueilController::class)->name('accueil');

    Route::middleware(VerifierAccesAdministration::class.':statistiques')->group(function () {
        Route::get('/statistiques', [Admin\StatistiquesController::class, 'index'])->name('statistiques');
        Route::get('/statistiques/donnees', [Admin\StatistiquesController::class, 'donnees'])->name('statistiques.donnees');
    });

    Route::middleware(VerifierAccesAdministration::class.':benevoles')->group(function () {
        Route::get('/benevoles', [Admin\BenevoleController::class, 'index'])->name('benevoles.index');
        Route::get('/benevoles/{compte}', [Admin\BenevoleController::class, 'show'])->name('benevoles.show');
        Route::post('/benevoles/{compte}/validation', [Admin\BenevoleController::class, 'validation'])->name('benevoles.validation');
        Route::patch('/benevoles/{compte}/statut', [Admin\BenevoleController::class, 'statut'])->name('benevoles.statut');
        Route::patch('/benevoles/{compte}', [Admin\BenevoleController::class, 'update'])->name('benevoles.update');
        Route::delete('/benevoles/{compte}', [Admin\BenevoleController::class, 'destroy'])->name('benevoles.destroy');
    });
    Route::middleware(VerifierAccesAdministration::class.':associations')->group(function () {
        Route::get('/associations', [Admin\AssociationController::class, 'index'])->name('associations.index');
        Route::get('/associations/{association}', [Admin\AssociationController::class, 'show'])->name('associations.show');
        Route::post('/associations/{association}/validation/{compte}', [Admin\AssociationController::class, 'validation'])->name('associations.validation');
        Route::patch('/associations/{association}/verification', [Admin\AssociationController::class, 'verification'])->name('associations.verification');
        Route::patch('/associations/{association}', [Admin\AssociationController::class, 'update'])->name('associations.update');
    });
    foreach (['missions' => 'missions', 'juridique' => 'juridique'] as $prefixe => $droit) {
        Route::middleware(VerifierAccesAdministration::class.':'.$droit)->prefix($prefixe)->name($prefixe.'.')->group(function () {
            Route::get('/', [Admin\MissionController::class, 'index'])->name('index');
            Route::get('/{mission}', [Admin\MissionController::class, 'show'])->name('show');
            Route::post('/{mission}/decision', [Admin\MissionController::class, 'decision'])->name('decision');
        });
    }
    // Le contrôle du droit se fait par décision dans le contrôleur (candidatures pour Engagement, juridique pour l'avis).
    Route::prefix('candidatures')->name('candidatures.')->group(function () {
        Route::get('/', [Admin\CandidatureController::class, 'index'])->name('index');
        Route::post('/{candidature}/instruction', [Admin\CandidatureController::class, 'instruction'])->name('instruction');
    });
    Route::middleware(VerifierAccesAdministration::class.':abonnements')->group(function () {
        Route::get('/abonnements', [Admin\AbonnementController::class, 'index'])->name('abonnements.index');
        Route::get('/abonnements/{association}', [Admin\AbonnementController::class, 'show'])->name('abonnements.show');
        Route::post('/abonnements/{association}', [Admin\AbonnementController::class, 'store'])->name('abonnements.store');
    });
    Route::middleware(VerifierAccesAdministration::class.':parametres')->group(function () {
        Route::get('/parametres', [Admin\ParametreController::class, 'edit'])->name('parametres.edit');
        Route::put('/parametres', [Admin\ParametreController::class, 'update'])->name('parametres.update');
    });
    Route::middleware(VerifierAccesAdministration::class.':personnel')->group(function () {
        Route::get('/personnel', [Admin\PersonnelController::class, 'index'])->name('personnel.index');
        Route::post('/personnel', [Admin\PersonnelController::class, 'store'])->name('personnel.store');
        Route::patch('/personnel/{compte}/statut', [Admin\PersonnelController::class, 'statut'])->name('personnel.statut');
    });
    Route::get('/journal', Admin\JournalController::class)->middleware(VerifierAccesAdministration::class.':journal')->name('journal');
});
