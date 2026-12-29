<?php

namespace Tests\Feature;

use App\Models\Achat;
use App\Models\Agence;
use App\Models\JournalActivite;
use App\Models\Reservation;
use App\Models\Trajet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Supervision admin : journal d'activité, transactions, agences. */
class SupervisionTest extends TestCase
{
    use RefreshDatabase;

    private function agence(string $nom = 'Océan Express'): Agence
    {
        return Agence::create(['nom_agence' => $nom, 'ville' => 'Brazzaville', 'adresse' => 'Centre', 'telephone' => '242060000000', 'actif' => true]);
    }

    private function vente(Agence $agence, float $montant = 5100): Achat
    {
        $trajet = Trajet::create([
            'agence_id' => $agence->id, 'depart' => 'Brazzaville', 'arrivee' => 'Dolisie',
            'date_depart' => now()->addDays(5)->format('Y-m-d'), 'heure_depart' => '07:00',
            'prix' => 5000, 'places_totales' => 10, 'places_disponibles' => 10,
        ]);
        $client = User::factory()->create(['name' => 'Awa Client']);
        $resa = Reservation::create(['user_id' => $client->id, 'trajet_id' => $trajet->id, 'nombre_places' => 1, 'statut' => 'payée', 'type' => 'achat_direct']);

        return Achat::create([
            'user_id' => $client->id, 'trajet_id' => $trajet->id, 'reservation_id' => $resa->id,
            'montant' => $montant, 'montant_base' => 5000, 'frais_tokende' => 100, 'commission_tokende' => 80, 'part_agence' => 20,
            'reference' => 'ACH-TEST-0001', 'statut' => 'payé', 'description' => 'test',
        ]);
    }

    public function test_le_journal_trace_les_operations_avec_l_agence_et_l_auteur(): void
    {
        $agence = $this->agence();
        $agent = User::factory()->create(['role' => 'agent', 'agence_id' => $agence->id]);
        $this->actingAs($agent);

        $achat = $this->vente($agence);

        $ligne = JournalActivite::where('action', 'trajet.cree')->firstOrFail();
        $this->assertSame($agence->id, $ligne->agence_id);
        $this->assertSame($agent->id, $ligne->user_id);
        $this->assertSame('agent', $ligne->role);
        $this->assertStringContainsString('Brazzaville → Dolisie', $ligne->description);

        $this->assertSame($agence->id, JournalActivite::where('action', 'achat.cree')->value('agence_id'));

        $achat->update(['statut' => 'remboursé']);
        $statut = JournalActivite::where('action', 'achat.statut')->firstOrFail();
        $this->assertSame(['payé', 'remboursé'], $statut->changements['statut']);
    }

    public function test_aucune_valeur_secrete_dans_le_journal(): void
    {
        $user = User::factory()->create();
        $user->update(['password' => bcrypt('nouveau-secret'), 'name' => 'Nouveau nom']);

        $ligne = JournalActivite::where('action', 'utilisateur.modifie')->latest('id')->firstOrFail();
        $this->assertSame('modifié', $ligne->changements['password']);
        $this->assertStringNotContainsString('$2y$', json_encode($ligne->changements));
    }

    public function test_le_bruit_n_est_pas_journalise(): void
    {
        $agence = $this->agence();
        $trajet = Trajet::create([
            'agence_id' => $agence->id, 'depart' => 'A', 'arrivee' => 'B', 'date_depart' => now()->addDay()->format('Y-m-d'),
            'heure_depart' => '07:00', 'prix' => 1000, 'places_totales' => 5, 'places_disponibles' => 5,
        ]);
        $avant = JournalActivite::count();

        $trajet->update(['places_disponibles' => 4]); // chaque vente le fait
        $agence->forceFill(['credit_solde' => 10])->save();

        $this->assertSame($avant, JournalActivite::count());
    }

    public function test_suspension_d_agence_journalisee(): void
    {
        $agence = $this->agence();
        $agence->desactiver('Impayés');

        $this->assertTrue(JournalActivite::where('action', 'agence.suspendue')->where('agence_id', $agence->id)->exists());
    }

    public function test_connexion_back_office_journalisee(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'password' => bcrypt('motdepasse1')]);

        $this->post('/login', ['email' => $admin->email, 'password' => 'motdepasse1']);
        $this->assertTrue(JournalActivite::where('action', 'session.connexion')->where('user_id', $admin->id)->exists());

        auth()->logout();
        $this->post('/login', ['email' => $admin->email, 'password' => 'mauvais']);
        $this->assertTrue(JournalActivite::where('action', 'session.echec')->exists());
    }

    public function test_pages_reservees_a_l_admin(): void
    {
        $agence = $this->agence();
        $agent = User::factory()->create(['role' => 'agent', 'agence_id' => $agence->id]);

        foreach (['/admin/supervision', '/admin/supervision/transactions', '/admin/supervision/agences', "/admin/supervision/agences/{$agence->id}", '/admin/supervision/journal'] as $url) {
            $this->actingAs($agent)->get($url)->assertForbidden();
        }
    }

    public function test_l_admin_voit_tout(): void
    {
        $agence = $this->agence();
        $this->vente($agence);
        $this->agence('Stellimac Voyages');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get('/admin/supervision')->assertOk()->assertSee('5 100 FCFA')->assertSee('Océan Express');
        $this->get('/admin/supervision/transactions')->assertOk()->assertSee('ACH-TEST-0001')->assertSee('Awa Client');
        $this->get('/admin/supervision/transactions?type=paiement')->assertOk()->assertDontSee('ACH-TEST-0001');
        $this->get('/admin/supervision/agences')->assertOk()->assertSee('Stellimac Voyages');
        $this->get("/admin/supervision/agences/{$agence->id}")->assertOk()->assertSee('Brazzaville → Dolisie');
        $this->get("/admin/supervision/journal?agence_id={$agence->id}")->assertOk()->assertSee('Trajet créé');
    }

    public function test_exports_csv(): void
    {
        $this->vente($this->agence());
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $r = $this->get('/admin/supervision/transactions?format=csv')->assertOk();
        $this->assertStringContainsString('text/csv', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('ACH-TEST-0001', $r->streamedContent());

        $this->assertStringContainsString('trajet.cree', $this->get('/admin/supervision/journal?format=csv')->streamedContent());
    }
}
