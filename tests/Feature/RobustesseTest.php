<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\Support\SchemaAdministration;
use Tests\TestCase;

class RobustesseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SchemaAdministration::creer();
    }

    public function test_les_identifiants_invalides_donnent_une_page_404_en_francais(): void
    {
        foreach (['/missions/abc', '/missions/99999999999999', '/missions/-1', '/missions/0', '/inexistant'] as $url) {
            $this->get($url)->assertNotFound()->assertSee('Page introuvable');
        }
    }

    public function test_un_nombre_hors_limites_refuse_par_postgresql_donne_une_404(): void
    {
        Route::get('/essai-hors-limites', function () {
            $erreur = new PDOException('Numeric value out of range');
            (new \ReflectionProperty(\Exception::class, 'code'))->setValue($erreur, '22003');
            throw new QueryException('pgsql', 'select 1', [], $erreur);
        });
        $this->get('/essai-hors-limites')->assertNotFound();
    }

    public function test_les_filtres_detournes_sont_refuses_sans_erreur_serveur(): void
    {
        foreach (['categorie', 'activite', 'disponibilite', 'ville', 'recherche', 'rayon', 'modalite'] as $filtre) {
            $this->from('/')->get('/missions?'.$filtre.'[]=x')->assertRedirect('/')->assertSessionHasErrors($filtre);
        }
        $this->get('/missions?recherche='.urlencode('<script>alert(1)</script>'))->assertOk()->assertDontSee('<script>alert(1)', false);
        $this->get('/missions?categorie='.urlencode("' OR 1=1 --"))->assertOk();
    }

    public function test_les_entetes_de_securite_sont_presents(): void
    {
        foreach (['/connexion', '/inexistant'] as $url) {
            $reponse = $this->get($url)->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy')->assertHeader('Permissions-Policy');
            $this->assertStringContainsString("frame-ancestors 'none'", $reponse->headers->get('Content-Security-Policy'));
        }
    }

    public function test_les_messages_et_lheure_sont_francais(): void
    {
        $this->assertSame('Europe/Paris', now()->timezoneName);
        $this->assertSame('Le champ « adresse e-mail » est obligatoire.', validator([], ['email' => 'required'])->errors()->first());
    }

    public function test_les_pages_ont_un_lien_devitement_et_une_description(): void
    {
        $this->get('/connexion')->assertOk()->assertSee('href="#contenu"', false)->assertSee('id="contenu"', false)
            ->assertSee('<meta name="description"', false);
    }
}
