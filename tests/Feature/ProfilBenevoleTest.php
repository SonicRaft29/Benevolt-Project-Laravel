<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Benevole;
use App\Models\Compte;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Services\CompletionProfil;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class ProfilBenevoleTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Storage::fake('public');
        DB::table('type_activite')->insert(['codeactivite' => 'COLLECTE', 'libelle' => 'Collecte']);
    }

    private function compte(array $champs = []): Compte
    {
        return Compte::create(array_merge(['nom' => 'Martin', 'prenom' => 'Camille',
            'emailconnexion' => 'profil'.++$this->numero.'@example.test', 'creele' => now(),
            'statut' => 'ACTIF', 'emailvalide' => true], $champs));
    }

    private function benevole(array $champs = [], array $compte = []): Benevole
    {
        return Benevole::create(array_merge(['idcompte' => $this->compte($compte)->idcompte,
            'diponible' => true, 'presentation' => 'Je participe à des collectes.', 'motivation' => 'Protéger le lac.'], $champs));
    }

    private function association(Compte $compte, string $role = 'ADMINISTRATEUR', string $statut = 'VERIFIEE'): Association
    {
        $association = Association::create(['nom' => 'Collectif du lac', 'numerornaousiren' => 'W740000123',
            'idlieu' => 1, 'codedomaine' => 'SOLIDARITE', 'statutverification' => $statut]);
        $compte->associations()->attach($association->idassociation, ['role' => $role, 'actif' => true]);

        return $association;
    }

    private function donnees(array $champs = []): array
    {
        return array_merge(['rue' => '12 rue fictive', 'ville' => 'Annecy', 'codepostal' => '74000',
            'latitude' => '45.899247', 'longitude' => '6.129384', 'telephone' => '06 12 34 56 78',
            'presentation' => 'Quelques mots de test', 'motivation' => 'Aider près de chez moi',
            'domaines' => ['SOLIDARITE'], 'activites' => ['COLLECTE'],
            'disponibilites' => ['JOURNEE_SEMAINE', 'SOIREE_WEEKEND', 'JOURNEE_VACANCES'], 'disponible' => '1'], $champs);
    }

    private function image(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('portrait.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII='));
    }

    public function test_photo_stockee_aussi_en_base_et_servie_sans_fichier_disque(): void
    {
        $b = $this->benevole();
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['photo' => $this->image()]))
            ->assertSessionHasNoErrors();
        $b = $b->fresh();
        $this->assertNotNull($b->photo);
        $this->assertNotNull($b->photo_contenu);
        $this->assertSame('image/png', $b->photo_mime);

        // Cas d'un clone (fichier absent du disque) : la base suffit à servir la photo.
        $url = route('medias.image', ['chemin' => $b->photo]);
        Storage::disk('public')->delete($b->photo);
        $this->assertSame($url, $b->photo_url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_upload_refuse_par_php_est_signale_au_lieu_detre_ignore(): void
    {
        $b = $this->benevole();
        // Fichier écarté par PHP (upload_max_filesize) : présent mais invalide.
        $fichier = new UploadedFile(sys_get_temp_dir().'/inexistant.jpg', 'gros.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['photo' => $fichier]))
            ->assertSessionHasErrors('photo');
        $this->assertNull($b->fresh()->photo);
    }

    public function test_profil_complet_enregistre_et_restitue_avec_completion_a_cent(): void
    {
        $b = $this->benevole(['presentation' => null, 'motivation' => null]);
        $this->assertSame(0, app(CompletionProfil::class)->calculer($b)['pourcentage']);
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['photo' => $this->image()]))
            ->assertRedirect('/espace-benevole/profil')->assertSessionHasNoErrors();
        $b = $b->fresh();
        $this->assertSame('0612345678', $b->telephone);
        $this->assertSame('12 rue fictive', $b->lieu->rue);
        $this->assertTrue($b->lieu->adresse_benevole_privee);
        $this->assertSame('45.899247', $b->lieu->latitude);
        $this->assertNotSame(1, $b->idlieu);
        $this->assertSame(3, $b->disponibilites()->count());
        $this->assertSame(['COLLECTE'], $b->activites->pluck('codeactivite')->all());
        $this->assertSame(100, app(CompletionProfil::class)->calculer($b)['pourcentage']);
        foreach (['/espace-benevole/profil', '/espace-benevole'] as $url) {
            $this->get($url)->assertOk()->assertSee('complété à 100 %')->assertDontSee('Ajouter une photo');
        }
        $this->get('/espace-benevole/profil')->assertSee('12 rue fictive')->assertSee('Quelques mots de test')->assertSee('Aider près de chez moi');
        $nombre = DB::table('lieu')->count();
        $this->put('/espace-benevole/profil', $this->donnees())->assertSessionHasNoErrors();
        $this->assertSame($nombre, DB::table('lieu')->count(), 'Enregistrer la même adresse ne doit pas créer un doublon.');
    }

    public function test_effacement_adresse_envies_et_disponibilites_est_persistant(): void
    {
        $b = $this->benevole();
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees())->assertSessionHasNoErrors();
        $this->put('/espace-benevole/profil', ['rue' => '', 'ville' => '', 'codepostal' => '', 'disponible' => '0'])->assertSessionHasNoErrors();
        $b = $b->fresh();
        $this->assertNull($b->idlieu);
        $this->assertFalse($b->diponible);
        $this->assertSame(0, $b->domaines()->count());
        $this->assertSame(0, $b->activites()->count());
        $this->assertSame(0, $b->disponibilites()->count());
        $this->get('/espace-benevole/profil')->assertSee('votre profil est masqué');
    }

    public function test_preferences_en_double_sont_dedoublonnees_sans_erreur_serveur(): void
    {
        $b = $this->benevole();
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees([
            'domaines' => ['SOLIDARITE', 'SOLIDARITE'], 'activites' => ['COLLECTE', 'COLLECTE'],
            'disponibilites' => ['JOURNEE_SEMAINE', 'JOURNEE_SEMAINE'],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(1, $b->domaines()->count());
        $this->assertSame(1, $b->activites()->count());
        $this->assertSame(1, $b->disponibilites()->count());
    }

    public function test_erreur_validation_conserve_les_cases_decochees(): void
    {
        $b = $this->benevole();
        $b->domaines()->attach('SOLIDARITE');
        $this->actingAs($b->compte)->from('/espace-benevole/profil')->put('/espace-benevole/profil', ['telephone' => '123'])
            ->assertSessionHasErrors('telephone')->assertSessionHasInput('domaines', []);
        $html = $this->get('/espace-benevole/profil')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="domaines\[\]"[^>]*checked/', $html);
        $this->assertSame(1, $b->domaines()->count(), 'Une erreur ne doit pas modifier la base.');
    }

    public function test_coordonnees_incompletes_et_choix_inconnus_refuses(): void
    {
        $b = $this->benevole();
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees([
            'longitude' => null, 'activites' => ['INCONNU'], 'disponibilites' => ['FAUX'],
        ]))->assertSessionHasErrors(['longitude', 'activites.0', 'disponibilites.0']);
        $this->assertNull($b->fresh()->idlieu);
    }

    public function test_modifier_un_lieu_ne_change_pas_les_autres_profils_ni_le_siege(): void
    {
        $b = $this->benevole(['idlieu' => 1]);
        $autre = $this->benevole(['idlieu' => 1]);
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees())->assertSessionHasNoErrors();
        $this->assertSame(1, $autre->fresh()->idlieu);
        $this->assertSame('1 rue du Lac', DB::table('lieu')->where('idlieu', 1)->value('rue'));
        $this->assertNotSame(1, $b->fresh()->idlieu);
    }

    public function test_remplacement_et_suppression_photo_apres_succes(): void
    {
        $b = $this->benevole(['photo' => 'photos/ancienne.png']);
        Storage::disk('public')->put('photos/ancienne.png', $this->image()->getContent());
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['photo' => $this->image()]))->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing('photos/ancienne.png');
        $chemin = $b->fresh()->photo;
        Storage::disk('public')->assertExists($chemin);
        $this->put('/espace-benevole/profil', $this->donnees(['supprimer_photo' => '1']))->assertSessionHasNoErrors();
        $this->assertNull($b->fresh()->photo);
        Storage::disk('public')->assertMissing($chemin);
    }

    public function test_echec_sql_conserve_ancienne_photo_et_nettoie_nouvelle(): void
    {
        $b = $this->benevole(['photo' => 'photos/ancienne.png']);
        Storage::disk('public')->put('photos/ancienne.png', $this->image()->getContent());
        DB::listen(function ($requete) {
            if (str_starts_with($requete->sql, 'insert into "disponibilite"')) {
                throw new RuntimeException('Échec SQL simulé après enregistrement de la photo.');
            }
        });
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['photo' => $this->image()]))->assertStatus(500);
        $this->assertSame('photos/ancienne.png', $b->fresh()->photo);
        Storage::disk('public')->assertExists('photos/ancienne.png');
        $this->assertSame(['photos/ancienne.png'], Storage::disk('public')->files('photos'));
        $this->assertNull($b->fresh()->idlieu);
    }

    public function test_photo_partagee_par_un_autre_profil_nest_pas_supprimee(): void
    {
        $b = $this->benevole(['photo' => 'photos/partagee.png']);
        $this->benevole(['photo' => 'photos/partagee.png']);
        Storage::disk('public')->put('photos/partagee.png', $this->image()->getContent());
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['supprimer_photo' => '1']))->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists('photos/partagee.png');
    }

    public function test_requete_ne_peut_pas_modifier_le_profil_dun_autre_benevole(): void
    {
        $b = $this->benevole();
        $autre = $this->benevole(['presentation' => 'Texte à conserver']);
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['idbenevole' => $autre->idbenevole]))->assertSessionHasNoErrors();
        $this->assertSame('Texte à conserver', $autre->fresh()->presentation);
    }

    public function test_profils_invisibles_sur_liste_detail_et_suggestions_apres_indisponibilite(): void
    {
        $b = $this->benevole(['idlieu' => 1]);
        $b->activites()->attach('COLLECTE');
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        $mission = Mission::create(['idassociation' => $asso->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Collecte',
            'description' => 'Collecte au lac', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'statut' => 'BROUILLON']);
        $mission->activites()->attach('COLLECTE');
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);
        $url = route('association.benevoles.index', $asso);
        $detail = route('association.benevoles.show', ['association' => $asso, 'benevole' => $b]);
        $this->actingAs($acteur)->get($url)->assertOk()->assertSee('Je participe à des collectes.');
        $this->get($detail)->assertOk();
        $this->get($url.'?mission='.$mission->idmission)->assertOk()->assertSee('Je participe à des collectes.');
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees(['disponible' => '0']))->assertSessionHasNoErrors();
        $this->actingAs($acteur)->get($url)->assertOk()->assertDontSee('Quelques mots de test');
        $this->get($detail)->assertNotFound();
        $this->get($url.'?mission='.$mission->idmission)->assertOk()->assertDontSee('Quelques mots de test');
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees())->assertSessionHasNoErrors();
        $this->actingAs($acteur)->get($detail)->assertOk()->assertSee('Quelques mots de test');
    }

    public function test_comptes_inactifs_absents_de_la_communaute(): void
    {
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        foreach (['SUSPENDU', 'EN_ATTENTE', 'REFUSE', 'SUPPRIME', 'DESACTIVE'] as $statut) {
            $b = $this->benevole([], ['statut' => $statut]);
            $this->actingAs($acteur)->get(route('association.benevoles.show', ['association' => $asso, 'benevole' => $b]))->assertNotFound();
        }
        $this->get(route('association.benevoles.index', $asso))->assertOk()->assertDontSee('Je participe à des collectes.');
    }

    public function test_les_coordonnees_privees_ne_sont_pas_transmises_aux_vues_associatives(): void
    {
        $b = $this->benevole();
        $this->actingAs($b->compte)->put('/espace-benevole/profil', $this->donnees())->assertSessionHasNoErrors();
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        $url = route('association.benevoles.show', ['association' => $asso, 'benevole' => $b]);
        $this->actingAs($acteur)->get($url)->assertOk()->assertSee('Annecy')->assertDontSee('12 rue fictive')->assertDontSee('0612345678')
            ->assertDontSee($b->compte->emailconnexion)->assertDontSee('45.899247')
            ->assertViewHas('profil', fn ($p) => ! array_key_exists('telephone', $p->getAttributes()) && ! array_key_exists('latitude', $p->lieu->getAttributes())
                && ! array_key_exists('emailconnexion', $p->compte->getAttributes()));
        $this->get('/missions/create?association='.$asso->idassociation)->assertOk()->assertDontSee('12 rue fictive');
        $this->post('/missions', ['idassociation' => $asso->idassociation, 'titre' => 'Essai', 'description' => 'Essai',
            'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'idlieu' => $b->fresh()->idlieu, 'statut' => 'BROUILLON'])
            ->assertSessionHasErrors('idlieu');
    }

    public function test_communaute_reservee_aux_roles_habilites_dune_association_verifiee(): void
    {
        $b = $this->benevole();
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        $url = route('association.benevoles.index', $asso);
        $detail = route('association.benevoles.show', ['association' => $asso, 'benevole' => $b]);
        $this->get($url)->assertRedirect('/connexion');
        $this->actingAs($b->compte)->get($detail)->assertForbidden();
        $autre = $this->compte();
        $this->association($autre);
        $this->actingAs($autre)->get($url)->assertForbidden();
        foreach (['PROPRIETAIRE', 'ADMINISTRATEUR', 'REFERENT', 'MEMBRE'] as $role) {
            $acteur->associations()->updateExistingPivot($asso->idassociation, ['role' => $role]);
            $response = $this->actingAs($acteur)->get($url);
            $role === 'MEMBRE' ? $response->assertForbidden() : $response->assertOk();
        }
        $asso->update(['statutverification' => 'EN_ATTENTE']);
        $this->get($url)->assertRedirect('/association/en-attente');
    }

    public function test_filtres_envies_ville_et_disponibilites_sur_la_meme_combinaison(): void
    {
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        $b = $this->benevole(['idlieu' => 1, 'presentation' => 'Profil correspondant']);
        $b->activites()->attach('COLLECTE');
        $b->domaines()->attach('SOLIDARITE');
        DB::table('disponibilite')->insert([
            ['idbenevole' => $b->idbenevole, 'periode' => 'JOURNEE', 'jours' => 'SEMAINE'],
            ['idbenevole' => $b->idbenevole, 'periode' => 'SOIREE', 'jours' => 'WEEKEND'],
        ]);
        $url = route('association.benevoles.index', $asso);
        $this->actingAs($acteur)->get($url.'?ville=Annecy&domaine=SOLIDARITE&activite=COLLECTE&periode=SOIREE&jours=WEEKEND')
            ->assertOk()->assertSee('Profil correspondant')->assertSee('Nouveau bénévole');
        $this->get($url.'?periode=SOIREE&jours=SEMAINE')->assertOk()->assertDontSee('Profil correspondant');
        $this->get($url.'?ville=Lyon')->assertOk()->assertDontSee('Profil correspondant');
        $this->get($url.'?activite=FAUX')->assertSessionHasErrors('activite');
    }

    public function test_suggestions_excluent_les_autres_villes_et_activites_et_isolent_les_associations(): void
    {
        $acteur = $this->compte();
        $asso = $this->association($acteur);
        $b = $this->benevole(['idlieu' => 2, 'presentation' => 'Profil lyonnais']);
        $b->activites()->attach('COLLECTE');
        $this->benevole(['idlieu' => 1, 'presentation' => 'Sans activité correspondante']);
        $mission = Mission::create(['idassociation' => $asso->idassociation, 'idadhesionmembre' => 1, 'titre' => 'Collecte',
            'description' => 'Mission', 'nature' => 'REGULIERE', 'modalitepresence' => 'PRESENTIEL', 'statut' => 'BROUILLON']);
        $mission->activites()->attach('COLLECTE');
        OffreMission::create(['idmission' => $mission->idmission, 'idlieu' => 1]);
        $url = route('association.benevoles.index', $asso).'?mission='.$mission->idmission;
        $this->actingAs($acteur)->get($url)->assertOk()->assertDontSee('Profil lyonnais')->assertDontSee('Sans activité correspondante');
        $mission->update(['modalitepresence' => 'DISTANCE']);
        $this->get($url)->assertOk()->assertSee('Profil lyonnais')->assertDontSee('Sans activité correspondante');
        $autre = $this->association($this->compte());
        $mission->update(['idassociation' => $autre->idassociation]);
        $this->get($url)->assertNotFound();
    }
}
