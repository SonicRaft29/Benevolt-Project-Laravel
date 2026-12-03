<?php

namespace Tests\Feature;

use App\Models\Mission;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RechercheMissionTest extends TestCase
{
    private int $numero = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // SQLite n’inclut pas REGEXP : fournir le moteur Unicode pour les tests.
        DB::connection()->getPdo()->sqliteCreateFunction('regexp', static function ($motif, $texte): int {
            return preg_match('~(*UCP)'.$motif.'~iu', $texte ?? '') === 1 ? 1 : 0;
        }, 2);

        Schema::create('domaine', function (Blueprint $table) {
            $table->string('codedomaine')->primary();
            $table->string('libelle');
        });
        Schema::create('type_activite', function (Blueprint $table) {
            $table->string('codeactivite')->primary();
            $table->string('libelle');
        });
        Schema::create('association', function (Blueprint $table) {
            $table->increments('idassociation');
            $table->string('codedomaine');
            $table->string('nom');
        });
        Schema::create('lieu', function (Blueprint $table) {
            $table->increments('idlieu');
            $table->string('ville');
            $table->string('codepostal');
            $table->decimal('latitude', 9, 6)->nullable();
            $table->decimal('longitude', 9, 6)->nullable();
        });
        Schema::create('mission', function (Blueprint $table) {
            $table->increments('idmission');
            $table->unsignedInteger('idassociation');
            $table->string('titre');
            $table->text('description');
            $table->string('statut');
            $table->string('nature');
            $table->string('modalitepresence');
            $table->timestamp('publieele')->nullable();
        });
        Schema::create('offre_mission', function (Blueprint $table) {
            $table->increments('idoffremission');
            $table->unsignedInteger('idmission');
            $table->unsignedInteger('idlieu');
        });
        Schema::create('mobiliser_activite', function (Blueprint $table) {
            $table->unsignedInteger('idmission');
            $table->string('codeactivite');
        });

        DB::table('domaine')->insert([
            ['codedomaine' => 'ENVIRONNEMENT', 'libelle' => 'Environnement'],
            ['codedomaine' => 'SPORT', 'libelle' => 'Sport'],
        ]);
        DB::table('type_activite')->insert([
            ['codeactivite' => 'NETTOYAGE', 'libelle' => 'Nettoyage'],
            ['codeactivite' => 'ANIMATION', 'libelle' => 'Animation'],
        ]);
        DB::table('association')->insert([
            ['idassociation' => 1, 'codedomaine' => 'ENVIRONNEMENT', 'nom' => 'Nature et lac'],
            ['idassociation' => 2, 'codedomaine' => 'SPORT', 'nom' => 'Sport ensemble'],
        ]);
        DB::table('lieu')->insert([
            ['idlieu' => 1, 'ville' => 'Annecy', 'codepostal' => '74000'],
            ['idlieu' => 2, 'ville' => 'Chambéry', 'codepostal' => '73000'],
        ]);
    }

    private function mission(string $titre, string $description = 'Agir ensemble pour la nature.', array $attributes = [], int $lieu = 1): Mission
    {
        $mission = Mission::create(array_merge([
            'idassociation' => 1, 'titre' => $titre, 'description' => $description,
            'statut' => 'PUBLIEE', 'nature' => 'PONCTUELLE', 'modalitepresence' => 'PRESENTIEL',
            'publieele' => now()->subMinutes(++$this->numero),
        ], $attributes));
        DB::table('offre_mission')->insert(['idmission' => $mission->idmission, 'idlieu' => $lieu]);

        return $mission;
    }

    private function assertResultats(string $recherche, array $attendues, array $filtres = []): void
    {
        $ids = collect($attendues)->pluck('idmission')->sort()->values()->all();
        $this->get(route('missions.index', array_merge(['recherche' => $recherche], $filtres)))
            ->assertOk()->assertViewHas('missions', fn ($missions) => $missions->total() === count($ids)
                && $missions->getCollection()->pluck('idmission')->sort()->values()->all() === $ids);
    }

    public function test_lac_trouve_les_missions_par_titre_ou_description(): void
    {
        $titre = $this->mission('Nettoyage des berges du lac');
        $description = $this->mission('Protéger notre environnement', 'Ramasser les déchets autour du lac d’Annecy.');
        $this->mission('Accompagner des enfants', 'Animer un atelier de dessin.');
        $this->assertResultats('lac', [$titre, $description]);
    }

    public function test_la_description_est_recherchee_en_entier(): void
    {
        $mission = $this->mission('Collecte de déchets', str_repeat('Préserver notre environnement. ', 15).'Rendez-vous au lac.');
        $this->assertResultats('lac', [$mission]);
    }

    public function test_lac_ne_correspond_pas_a_place_ou_a_un_fragment_de_mot(): void
    {
        $lac = $this->mission('Nettoyage des berges du lac', 'Préserver le milieu naturel.');
        $this->mission('Installer les espaces d’un forum de l’emploi', 'Mettre en place les tables et les panneaux.');
        $this->mission('Une place au forum', 'Accueillir les visiteurs.');
        $this->mission('Préserver la faune lacustre');
        $this->mission('Observer éclac', 'Un mot accolé ne constitue pas un résultat.');
        $this->mission('Observer lacé', 'Un mot accolé ne constitue pas un résultat.');
        $this->assertResultats('lac', [$lac]);
    }

    public function test_les_limites_de_mots_acceptent_la_ponctuation_et_les_apostrophes(): void
    {
        $a = $this->mission('LAC : une action collective');
        $b = $this->mission('Préserver les berges', 'Rendez-vous au (lac), près d’Annecy.');
        $c = $this->mission('Autour du lac-d’Annecy');
        $this->assertResultats('lac', [$a, $b, $c]);
        $this->assertResultats('lac Annecy', [$b, $c]);
    }

    public function test_tous_les_mots_sont_exiges_en_entier_meme_avec_plusieurs_termes(): void
    {
        $bonne = $this->mission('Nettoyage du lac', 'Une action à Annecy.');
        $this->mission('Mettre en place un forum', 'Une action à Annecy.');
        $this->mission('Nettoyage du lac', 'Une action à AnnecyleVieux.');
        $this->assertResultats('lac Annecy', [$bonne]);
    }

    public function test_les_mots_peuvent_etre_dans_des_champs_differents_et_dans_un_autre_ordre(): void
    {
        $mission = $this->mission('Nettoyage du lac', 'Les berges d’Annecy vous attendent.');
        $this->mission('Nettoyage du lac', 'Une action dans une autre commune.');
        $this->mission('Nettoyage à Annecy', 'Une action dans un parc.');
        $this->assertResultats('lac Annecy', [$mission]);
        $this->assertResultats('Annecy lac', [$mission]);
    }

    public function test_la_casse_les_espaces_repetes_et_les_mots_dupliques_sont_acceptes(): void
    {
        $mission = $this->mission('NETTOYAGE DU LAC', 'Une action à ANNECY.');
        $this->assertResultats("  lac\t ANNECY   lac  ", [$mission]);
    }

    public function test_un_mot_manquant_exclut_la_mission(): void
    {
        $this->mission('Nettoyage du lac', 'Nous agissons à Annecy.');
        $this->assertResultats('lac Annecy montagne', []);
    }

    public function test_les_accents_restent_significatifs(): void
    {
        $mission = $this->mission('Préserver un écosystème', 'Une action collective.');
        $this->assertResultats('écosystème', [$mission]);
        $this->assertResultats('ecosysteme', []);
    }

    public function test_seuls_le_titre_et_la_description_sont_recherches(): void
    {
        $this->mission('Aider les animaux', 'Soutenir un refuge.');
        // L’association s’appelle « Nature et lac » et le lieu est Annecy.
        $this->assertResultats('lac', []);
        $this->assertResultats('Annecy', []);
    }

    public function test_les_missions_non_publiees_sont_exclues_dans_les_deux_champs(): void
    {
        $publique = $this->mission('Nettoyage du lac');
        $this->mission('Lac secret', 'Une action à Annecy.', ['statut' => 'BROUILLON']);
        $this->mission('Une ancienne mission', 'Nettoyage au lac.', ['statut' => 'ARCHIVEE']);
        $this->assertResultats('lac', [$publique]);
    }

    public function test_une_recherche_vide_conserve_la_liste_des_missions_publiees(): void
    {
        $a = $this->mission('Aider les animaux');
        $b = $this->mission('Animer un atelier');
        $this->mission('Mission non publiée', '', ['statut' => 'BROUILLON']);
        $this->assertResultats('', [$a, $b]);
        $this->assertResultats('   ', [$a, $b]);
    }

    public function test_les_jokers_sql_et_les_metacaracteres_sont_recherches_litteralement(): void
    {
        $pourcent = $this->mission('Une mission à 100%');
        $underscore = $this->mission('Référence lac_2026');
        $regex = $this->mission('Atelier lac.*');
        $point = $this->mission('Important!', 'Une collecte utile.');
        $this->mission('Une mission ordinaire');
        $this->assertResultats('%', [$pourcent]);
        $this->assertResultats('_', [$underscore]);
        $this->assertResultats('lac.*', [$regex]);
        $this->assertResultats('!', [$point]);
    }

    public function test_la_saisie_ne_permet_pas_de_modifier_la_requete_sql(): void
    {
        $this->mission('Nettoyage du lac');
        $this->assertResultats("' OR 1=1 --", []);
        $this->assertDatabaseCount('mission', 1);
    }

    public function test_la_recherche_se_combine_avec_les_filtres_existants(): void
    {
        $bonne = $this->mission('Nettoyage du lac');
        $sport = $this->mission('Course au lac', 'Un événement sportif.', ['idassociation' => 2]);
        $distance = $this->mission('Sensibiliser au lac', 'Une rencontre en ligne.', ['modalitepresence' => 'DISTANCE']);
        $reguliere = $this->mission('Observer le lac', 'Suivre la biodiversité.', ['nature' => 'REGULIERE']);
        foreach ([$bonne, $sport, $distance, $reguliere] as $mission) {
            DB::table('mobiliser_activite')->insert(['idmission' => $mission->idmission, 'codeactivite' => 'NETTOYAGE']);
        }
        $animation = $this->mission('Atelier au lac');
        DB::table('mobiliser_activite')->insert(['idmission' => $animation->idmission, 'codeactivite' => 'ANIMATION']);

        $this->assertResultats('lac', [$bonne], [
            'categorie' => 'ENVIRONNEMENT', 'activite' => 'NETTOYAGE',
            'modalite' => 'PRESENTIEL', 'disponibilite' => 'PONCTUELLE',
        ]);
    }

    public function test_la_recherche_se_combine_avec_une_condition_sur_le_lieu(): void
    {
        $annecy = $this->mission('Nettoyage du lac');
        $this->mission('Nettoyage du lac', 'Une action collective.', [], 2);
        $this->mission('Aider les animaux');
        $resultats = Mission::where('statut', 'PUBLIEE')->rechercher('lac')
            ->whereHas('offres.lieu', fn ($lieu) => $lieu->where('ville', 'Annecy'))->pluck('idmission')->all();
        $this->assertSame([$annecy->idmission], $resultats);
    }

    public function test_la_pagination_conserve_les_mots_cles_et_les_filtres(): void
    {
        $missions = [];
        for ($i = 1; $i <= 13; $i++) {
            $missions[] = $this->mission('Une action pour le lac '.$i, 'Informer les habitants.', ['modalitepresence' => 'DISTANCE']);
        }
        $response = $this->get(route('missions.index', ['recherche' => 'lac', 'modalite' => 'DISTANCE']));
        $response->assertOk()->assertViewHas('missions', fn ($p) => $p->total() === 13 && $p->count() === 12);
        $suivante = $response->viewData('missions')->nextPageUrl();
        $this->assertStringContainsString('recherche=lac', $suivante);
        $this->assertStringContainsString('modalite=DISTANCE', $suivante);
        $this->get($suivante)->assertOk()->assertViewHas('missions', fn ($p) => $p->count() === 1
            && $p->first()->idmission === $missions[12]->idmission);
    }

    public function test_un_message_explique_absence_de_resultat_et_la_recherche_est_conservee(): void
    {
        $this->get(route('missions.index', ['recherche' => 'introuvable']))->assertOk()
            ->assertSee('Aucune mission trouvée')->assertSee('Essayez d’autres mots-clés')
            ->assertSee('value="introuvable"', false)->assertSee('Réinitialiser');
    }

    public function test_une_saisie_trop_longue_ou_un_tableau_sont_refuses(): void
    {
        $this->from('/missions')->get(route('missions.index', ['recherche' => str_repeat('a', 201)]))
            ->assertRedirect('/missions')->assertSessionHasErrors('recherche');
        $this->from('/missions')->get(route('missions.index', ['recherche' => ['lac']]))
            ->assertRedirect('/missions')->assertSessionHasErrors('recherche');
    }

    public function test_la_saisie_est_echappee_dans_le_formulaire_et_le_resume(): void
    {
        $this->get(route('missions.index', ['recherche' => '<script>alert(1)</script>']))->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_accueil_propose_la_recherche_par_mots_cles(): void
    {
        $this->get('/')->assertOk()->assertSee('name="recherche"', false)->assertSee('maxlength="200"', false);
    }
}
