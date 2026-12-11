<?php

namespace Tests\Feature;

use App\Models\Association;
use App\Models\Benevole;
use App\Models\Compte;
use App\Models\MediaAssociation;
use App\Models\Mission;
use App\Models\OffreMission;
use App\Support\ImagePublique;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class AffichageMediasTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
        Storage::fake('public');
        Notification::fake();
    }

    private function compte(): Compte
    {
        return Compte::create(['nom' => 'Martin', 'prenom' => 'Camille', 'emailconnexion' => 'media'.++$this->numero.'@example.test',
            'creele' => now(), 'statut' => 'ACTIF', 'emailvalide' => true]);
    }

    private function association(Compte $compte, string $role = 'ADMINISTRATEUR', string $statut = 'VERIFIEE'): Association
    {
        $association = Association::create(['nom' => 'Les Amis du Lac', 'numerornaousiren' => 'W740000123',
            'codedomaine' => 'SOLIDARITE', 'idlieu' => 1, 'statutverification' => $statut]);
        $compte->associations()->attach($association->idassociation, ['role' => $role, 'actif' => true]);

        return $association;
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jZ1kAAAAASUVORK5CYII=');
    }

    private function image(string $nom = 'logo.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $this->png());
    }

    private function mission(Association $association, ?string $video = null): Mission
    {
        $mission = Mission::create(['idassociation' => $association->idassociation,
            'idadhesionmembre' => $association->membres()->firstOrFail()->idadhesionmembre,
            'titre' => 'Nettoyage du lac', 'description' => 'Nettoyer les berges.', 'nature' => 'REGULIERE',
            'modalitepresence' => 'DISTANCE', 'statut' => 'PUBLIEE', 'creele' => now(), 'videopresentation' => $video]);
        OffreMission::create(['idmission' => $mission->idmission]);

        return $mission;
    }

    public function test_la_photo_est_affichee_dans_lentete_le_profil_et_le_compte(): void
    {
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte, 'photo' => 'photos/camille.png']);
        Storage::disk('public')->put('photos/camille.png', $this->png());
        $url = route('medias.image', ['chemin' => 'photos/camille.png']);
        foreach (['/', '/espace-benevole', '/mon-compte', '/espace-benevole/profil'] as $page) {
            $this->actingAs($compte)->get($page)->assertOk()->assertSee($url)->assertSee('connecté en tant que Camille Martin');
        }
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_une_nouvelle_photo_est_immediatement_utilisee_dans_lentete(): void
    {
        $compte = $this->compte();
        $benevole = Benevole::create(['idcompte' => $compte->idcompte]);
        $this->actingAs($compte)->put('/espace-benevole/profil', ['photo' => $this->image('portrait.png')])
            ->assertRedirect('/espace-benevole/profil')->assertSessionHasNoErrors();
        Storage::disk('public')->assertExists($benevole->fresh()->photo);
        $this->get('/espace-benevole')->assertOk()->assertSee($benevole->fresh()->photo_url);
    }

    public function test_commande_medias_demo_reinstalle_les_fichiers_suivis_dans_git(): void
    {
        // Après un git clone, storage/app/public est vide (gitignored) : la base partagée
        // référence pourtant logos/iejHisopzuUgCqBqzbAwZyUWVstDFng4KBMdNfby.jpg (logo « kirby »).
        Storage::disk('public')->assertMissing('logos/iejHisopzuUgCqBqzbAwZyUWVstDFng4KBMdNfby.jpg');

        $this->artisan('benevolt:medias-demo')->assertSuccessful();

        Storage::disk('public')->assertExists('logos/iejHisopzuUgCqBqzbAwZyUWVstDFng4KBMdNfby.jpg');
    }

    public function test_logo_stocke_aussi_en_base_et_sert_depuis_la_base_sans_fichier(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $this->actingAs($compte)->put(route('association.logo.update', $association), ['logo' => $this->image()])
            ->assertRedirect('/espace-asso')->assertSessionHasNoErrors();

        $logo = $association->logo()->firstOrFail();
        $this->assertNotNull($logo->contenu);
        $this->assertSame('image/png', $logo->contenu_mime);
        $url = route('medias.image', ['chemin' => $logo->ressource]);
        $this->assertSame($url, $association->fresh()->logo_url);

        // Cas d'un clone (fichier absent du disque) : c'est la base qui sert l'image.
        Storage::disk('public')->delete($logo->ressource);
        $this->assertSame($url, $association->fresh()->logo_url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_commande_medias_demo_recopie_aussi_les_octets_en_base(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $association->logo()->create(['type' => 'LOGO', 'ressource' => 'logos/iejHisopzuUgCqBqzbAwZyUWVstDFng4KBMdNfby.jpg', 'accordgalerie' => false]);

        $this->artisan('benevolt:medias-demo')->assertSuccessful();

        $logo = $association->logo()->firstOrFail();
        $this->assertNotNull($logo->contenu);
        $this->assertNotEmpty($logo->contenu_mime);
        // Le logo kirby est servi par la base même sans fichier sur le disque.
        Storage::disk('public')->delete($logo->ressource);
        $this->get(route('medias.image', ['chemin' => $logo->ressource]))->assertOk();
    }

    public function test_upload_logo_refuse_par_php_est_signale_au_lieu_dechouer_en_500(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $fichier = new UploadedFile(sys_get_temp_dir().'/inexistant.png', 'logo.png', 'image/png', UPLOAD_ERR_INI_SIZE, true);
        $this->actingAs($compte)->put(route('association.logo.update', $association), ['logo' => $fichier])
            ->assertSessionHasErrors('logo');
    }

    public function test_logo_televerse_et_affiche_sur_association_et_missions(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $mission = $this->mission($association);
        $this->actingAs($compte)->put(route('association.logo.update', $association), ['logo' => $this->image()])
            ->assertRedirect('/espace-asso')->assertSessionHasNoErrors();
        $logo = $association->logo()->firstOrFail();
        Storage::disk('public')->assertExists($logo->ressource);
        $url = $association->fresh()->logo_url;
        $this->assertNotNull($url);
        foreach (['/espace-asso', '/missions', '/missions/'.$mission->idmission] as $page) {
            $this->get($page)->assertOk()->assertSee($url)->assertSee('Logo de Les Amis du Lac');
        }
    }

    public function test_un_remplacement_de_logo_ne_touche_pas_aux_photos_et_videos(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        Storage::disk('public')->put('logos/ancien.png', $this->png());
        MediaAssociation::create(['idassociation' => $association->idassociation, 'type' => 'LOGO', 'ressource' => 'logos/ancien.png']);
        foreach (['PHOTO', 'VIDEO'] as $type) {
            MediaAssociation::create(['idassociation' => $association->idassociation, 'type' => $type, 'ressource' => 'autre']);
        }
        $this->actingAs($compte)->put(route('association.logo.update', $association), ['logo' => $this->image()])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing('logos/ancien.png');
        $this->assertDatabaseCount('media_association', 3);
        $this->assertNotNull($association->fresh()->logo_url);
        $this->assertDatabaseHas('media_association', ['type' => 'PHOTO', 'ressource' => 'autre']);
    }

    public function test_les_droits_et_formats_du_logo_sont_verifies(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $url = route('association.logo.update', $association);
        $this->put($url, ['logo' => $this->image()])->assertRedirect('/connexion');
        $this->actingAs($this->compte())->put($url, ['logo' => $this->image()])->assertForbidden();
        foreach (['REFERENT', 'MEMBRE'] as $role) {
            $autre = $this->compte();
            $autre->associations()->attach($association->idassociation, ['role' => $role, 'actif' => true]);
            $this->actingAs($autre)->put($url, ['logo' => $this->image()])->assertForbidden();
        }
        $this->actingAs($compte)->put($url, ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg></svg>')])->assertSessionHasErrors('logo');
        $this->put($url, ['logo' => $this->image()->size(6000)])->assertSessionHasErrors('logo');
        $association->update(['statutverification' => 'EN_ATTENTE']);
        $this->put($url, ['logo' => $this->image()])->assertRedirect('/association/en-attente');
        $this->assertDatabaseCount('media_association', 0);
        $this->assertEmpty(Storage::disk('public')->allFiles('logos'));
    }

    public function test_un_echec_sql_conserve_lancien_logo_et_nettoie_le_nouveau_fichier(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        Storage::disk('public')->put('logos/ancien.png', $this->png());
        MediaAssociation::create(['idassociation' => $association->idassociation, 'type' => 'LOGO', 'ressource' => 'logos/ancien.png']);
        MediaAssociation::updating(fn () => throw new RuntimeException('Échec simulé.'));
        try {
            $this->withoutExceptionHandling()->actingAs($compte)->put(route('association.logo.update', $association), ['logo' => $this->image()]);
            $this->fail('Une erreur était attendue.');
        } catch (RuntimeException $erreur) {
            $this->assertSame('Échec simulé.', $erreur->getMessage());
        } finally {
            MediaAssociation::flushEventListeners();
        }
        $this->assertSame('logos/ancien.png', $association->logo()->firstOrFail()->ressource);
        $this->assertSame(['logos/ancien.png'], Storage::disk('public')->allFiles('logos'));
    }

    public function test_les_images_manquantes_ou_dangereuses_nont_pas_durl_affichable(): void
    {
        foreach (['photos/absente.png', '../secret.png', 'javascript:alert(1)', 'http://example.test/a.png'] as $chemin) {
            $this->assertNull(ImagePublique::url($chemin));
        }
        Storage::disk('public')->put('photos/texte.png', '<script>alert(1)</script>');
        $this->assertNull(ImagePublique::url('photos/texte.png'));
        $this->get(route('medias.image', ['chemin' => 'photos/texte.png']))->assertNotFound();
        $compte = $this->compte();
        Benevole::create(['idcompte' => $compte->idcompte, 'photo' => 'photos/absente.png']);
        $this->actingAs($compte)->get('/espace-benevole')->assertOk()->assertSee('CM')->assertDontSee('src="'.route('medias.image', ['chemin' => 'photos/absente.png']).'"', false);
    }

    public function test_la_video_de_mission_est_proposee_sans_charger_le_lecteur_avant_le_clic(): void
    {
        $association = $this->association($this->compte());
        $mission = $this->mission($association, 'https://youtu.be/M7lc1UVf-VE');
        $this->get('/missions/'.$mission->idmission)->assertOk()->assertSee('Vidéo de présentation de la mission')
            ->assertSee('data-charger-youtube="M7lc1UVf-VE"', false)->assertDontSee('<iframe', false)->assertDontSee('src="https://www.youtube', false);
        $mission->update(['videopresentation' => null]);
        $this->get('/missions/'.$mission->idmission)->assertOk()->assertDontSee('data-charger-youtube=', false);
        MediaAssociation::create(['idassociation' => $association->idassociation, 'type' => 'VIDEO', 'ressource' => 'https://www.youtube.com/watch?v=M7lc1UVf-VE']);
        $this->get('/missions/'.$mission->idmission)->assertOk()->assertSee('Vidéo de présentation de l’association')->assertSee('data-charger-youtube=', false);
    }

    public function test_les_liens_video_sont_valides_a_la_creation_et_modification(): void
    {
        $compte = $this->compte();
        $association = $this->association($compte);
        $data = ['idassociation' => $association->idassociation, 'titre' => 'Mission', 'description' => 'Description.',
            'nature' => 'REGULIERE', 'modalitepresence' => 'DISTANCE', 'statut' => 'BROUILLON'];
        $this->actingAs($compte)->post('/missions', $data + ['videopresentation' => 'https://example.test/video'])->assertSessionHasErrors('videopresentation');
        $this->assertDatabaseCount('mission', 0);
        $this->post('/missions', $data + ['videopresentation' => 'https://youtu.be/M7lc1UVf-VE'])->assertSessionHasNoErrors();
        $mission = Mission::firstOrFail();
        $this->assertSame('https://youtu.be/M7lc1UVf-VE', $mission->videopresentation);
        $this->put('/missions/'.$mission->idmission, $data + ['videopresentation' => '<iframe></iframe>'])->assertSessionHasErrors('videopresentation');
        $this->assertSame('https://youtu.be/M7lc1UVf-VE', $mission->fresh()->videopresentation);
        $this->put('/missions/'.$mission->idmission, $data + ['videopresentation' => ''])->assertSessionHasNoErrors();
        $this->assertNull($mission->fresh()->videopresentation);
    }
}
