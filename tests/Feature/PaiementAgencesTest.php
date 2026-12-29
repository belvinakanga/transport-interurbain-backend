<?php

namespace Tests\Feature;

use App\Models\Achat;
use App\Models\Agence;
use App\Models\AgenceCompteMtn;
use App\Models\AgenceCreditMouvement;
use App\Models\Siege;
use App\Models\TransactionMtn;
use App\Models\Trajet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Option 3 ACTIVÉE : paiement MTN MoMo direct à l'agence, commission déduite
 * du crédit prépayé. Les routes étant déclarées au démarrage selon le
 * drapeau, celui-ci est posé avant le boot de l'application.
 */
class PaiementAgencesTest extends TestCase
{
    use RefreshDatabase;

    private string $statutMtn = 'SUCCESSFUL';

    protected function setUp(): void
    {
        putenv('TOKENDE_PAIEMENT_AGENCES_ACTIF=true');
        $_ENV['TOKENDE_PAIEMENT_AGENCES_ACTIF'] = $_SERVER['TOKENDE_PAIEMENT_AGENCES_ACTIF'] = 'true';
        foreach (['TOKENDE_MTN_SUBSCRIPTION_KEY' => 'sub-tokende', 'TOKENDE_MTN_API_USER' => 'user-tokende', 'TOKENDE_MTN_API_KEY' => 'key-tokende'] as $k => $v) {
            putenv("$k=$v");
            $_ENV[$k] = $_SERVER[$k] = $v;
        }

        parent::setUp();

        Http::fake(function ($requete) {
            $url = $requete->url();

            if (str_ends_with($url, '/collection/token/')) {
                return Http::response(['access_token' => 'jeton', 'expires_in' => 3600]);
            }
            if (str_ends_with($url, '/collection/v1_0/requesttopay')) {
                return Http::response(null, 202);
            }
            if (str_contains($url, '/collection/v1_0/requesttopay/')) {
                return Http::response([
                    'status' => $this->statutMtn,
                    'amount' => (string) TransactionMtn::latest('id')->value('montant'),
                    'financialTransactionId' => '123456',
                    'reason' => $this->statutMtn === 'FAILED' ? 'APPROVAL_REJECTED' : null,
                ]);
            }

            return Http::response(null, 404);
        });
    }

    protected function tearDown(): void
    {
        foreach (['TOKENDE_PAIEMENT_AGENCES_ACTIF', 'TOKENDE_MTN_SUBSCRIPTION_KEY', 'TOKENDE_MTN_API_USER', 'TOKENDE_MTN_API_KEY'] as $k) {
            putenv($k);
            unset($_ENV[$k], $_SERVER[$k]);
        }

        parent::tearDown();
    }

    private function agence(float $credit = 1000, bool $compteActif = true): Agence
    {
        $agence = Agence::create(['nom_agence' => 'Agence Test ' . uniqid(), 'ville' => 'Brazzaville', 'adresse' => 'Centre', 'telephone' => '242060000000', 'actif' => true]);
        $agence->forceFill(['credit_solde' => $credit])->save();

        AgenceCompteMtn::create([
            'agence_id' => $agence->id,
            'numero_marchand' => '242060000001',
            'subscription_key' => 'sub-agence',
            'api_user' => 'user-agence',
            'api_key' => 'key-agence',
            'actif' => $compteActif,
            'verifie_le' => $compteActif ? now() : null,
        ]);

        return $agence;
    }

    private function trajet(Agence $agence): Trajet
    {
        $trajet = Trajet::create([
            'agence_id' => $agence->id,
            'depart' => 'Brazzaville',
            'arrivee' => 'Pointe-Noire',
            'date_depart' => now()->addDays(10)->format('Y-m-d'),
            'heure_depart' => '08:00',
            'prix' => 5000,
            'places_totales' => 10,
            'places_disponibles' => 10,
        ]);

        foreach (range(1, 10) as $n) {
            Siege::create(['trajet_id' => $trajet->id, 'numero_siege' => $n, 'statut' => 'disponible']);
        }

        return $trajet;
    }

    private function corps(Trajet $trajet, array $sieges = [3, 4]): array
    {
        return [
            'telephone' => '242061234567',
            'trajet_id' => $trajet->id,
            'nombre_places' => count($sieges),
            'sieges' => $sieges,
            'voyageurs' => array_map(fn ($s) => [
                'prenom' => 'Awa', 'nom' => 'Test' . $s, 'email' => null, 'telephone' => '242061234567', 'siege' => $s,
            ], $sieges),
        ];
    }

    public function test_configuration_annonce_l_option_active(): void
    {
        $this->getJson('/api/paiements-agence/configuration')
            ->assertOk()
            ->assertJson(['actif' => true, 'operateurs' => ['MTN']]);
    }

    public function test_achat_paye_sur_le_compte_de_l_agence_puis_commission_deduite(): void
    {
        $agence = $this->agence(1000);
        $trajet = $this->trajet($agence);
        $user = User::factory()->create();

        $ref = $this->actingAs($user, 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->assertStatus(202)
            ->assertJsonPath('transaction.statut', 'en_attente')
            ->assertJsonPath('transaction.montant', 10200)
            ->json('transaction.reference');

        // La demande part avec les identifiants de l'AGENCE, pas ceux de Tokende.
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/requesttopay')
            && $r->header('Ocp-Apim-Subscription-Key')[0] === 'sub-agence'
            && $r['amount'] === '10200'
            && $r['payer']['partyId'] === '242061234567');

        $this->getJson("/api/paiements-agence/$ref")
            ->assertOk()
            ->assertJsonPath('transaction.statut', 'finalisee')
            ->assertJsonPath('transaction.achat.reference', fn ($r) => str_starts_with($r, 'ACH-'));

        $achat = Achat::firstOrFail();
        $this->assertSame('payé', $achat->statut);
        $this->assertEquals(160, $achat->commission_tokende);
        $this->assertSame(2, $achat->reservation->billets()->count());
        $this->assertSame(2, Siege::where('trajet_id', $trajet->id)->where('statut', 'occupe')->count());

        $this->assertEquals(840, $agence->fresh()->credit_solde);
        $this->assertSame(1, AgenceCreditMouvement::where('type', 'commission')->count());

        // Une seconde lecture (rappel MTN, double clic) ne refait rien.
        $this->putJson("/api/webhooks/mtn-momo/$ref")->assertOk();
        $this->getJson("/api/paiements-agence/$ref")->assertJsonPath('transaction.statut', 'finalisee');
        $this->assertSame(1, Achat::count());
        $this->assertEquals(840, $agence->fresh()->credit_solde);
    }

    public function test_credit_insuffisant_refuse_avant_de_preleve_le_passager(): void
    {
        $agence = $this->agence(100); // commission de 2 billets = 160
        $trajet = $this->trajet($agence);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->assertStatus(409);

        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/requesttopay'));
        $this->assertSame(0, TransactionMtn::count());
    }

    public function test_agence_sans_compte_verifie_refusee(): void
    {
        $agence = $this->agence(1000, compteActif: false);
        $trajet = $this->trajet($agence);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->assertStatus(409);
    }

    public function test_paiement_refuse_par_le_passager(): void
    {
        $this->statutMtn = 'FAILED';
        $agence = $this->agence(1000);
        $trajet = $this->trajet($agence);

        $ref = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->json('transaction.reference');

        $this->getJson("/api/paiements-agence/$ref")
            ->assertJsonPath('transaction.statut', 'echouee')
            ->assertJsonPath('transaction.message', 'Paiement refusé sur le téléphone.');

        $this->assertSame(0, Achat::count());
        $this->assertEquals(1000, $agence->fresh()->credit_solde);
    }

    public function test_siege_pris_pendant_le_paiement_passe_a_rembourser(): void
    {
        $agence = $this->agence(1000);
        $trajet = $this->trajet($agence);

        $ref = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->json('transaction.reference');

        Siege::where('trajet_id', $trajet->id)->where('numero_siege', 3)->update(['statut' => 'occupe']);

        $this->getJson("/api/paiements-agence/$ref")->assertJsonPath('transaction.statut', 'a_rembourser');
        $this->assertSame(0, Achat::count());
        $this->assertEquals(1000, $agence->fresh()->credit_solde);
    }

    public function test_achat_sans_paiement_bloque_quand_l_option_est_active(): void
    {
        $agence = $this->agence();
        $trajet = $this->trajet($agence);
        $corps = $this->corps($trajet);
        unset($corps['telephone']);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/achats', $corps)
            ->assertStatus(409)
            ->assertJsonPath('code', 'paiement_agence_requis');
    }

    public function test_un_passager_ne_suit_que_ses_paiements(): void
    {
        $agence = $this->agence();
        $trajet = $this->trajet($agence);

        $ref = $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/paiements-agence', $this->corps($trajet))
            ->json('transaction.reference');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson("/api/paiements-agence/$ref")
            ->assertNotFound();
    }

    public function test_recharge_du_credit_sur_le_compte_tokende(): void
    {
        $agence = $this->agence(0);
        $agent = User::factory()->create(['role' => 'agent', 'agence_id' => $agence->id]);

        $this->actingAs($agent)
            ->post('/agent/credit/recharger', ['montant' => 20000, 'telephone' => '242069999999'])
            ->assertSessionHas('success');

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/requesttopay')
            && $r->header('Ocp-Apim-Subscription-Key')[0] === 'sub-tokende');

        $ref = TransactionMtn::where('objet', 'recharge')->value('reference');
        $this->actingAs($agent)->post("/agent/credit/transactions/$ref/verifier")->assertSessionHas('success');
        $this->actingAs($agent)->post("/agent/credit/transactions/$ref/verifier");

        $this->assertEquals(20000, $agence->fresh()->credit_solde);
        $this->assertSame(1, AgenceCreditMouvement::where('type', 'recharge')->count());

        $this->actingAs($agent)->get('/agent/credit')->assertOk()->assertSee('Crédit Tokende')->assertDontSee('key-agence');
    }

    public function test_admin_ajuste_le_credit_et_voit_les_agences(): void
    {
        $agence = $this->agence(0);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post("/admin/credit-agences/{$agence->id}/ajuster", ['montant' => 5000, 'motif' => 'Recharge espèces'])
            ->assertSessionHas('success');

        $this->assertEquals(5000, $agence->fresh()->credit_solde);
        $this->actingAs($admin)->get('/admin/credit-agences')->assertOk()->assertSee($agence->nom_agence);
        $this->actingAs($admin)->get("/admin/credit-agences/{$agence->id}")->assertOk()->assertSee('Recharge espèces');
    }

    public function test_les_cles_mtn_sont_chiffrees_en_base(): void
    {
        $agence = $this->agence();

        $brut = \DB::table('agence_comptes_mtn')->where('agence_id', $agence->id)->value('api_key');
        $this->assertNotSame('key-agence', $brut);
        $this->assertSame('key-agence', $agence->compteMtn->api_key);
        $this->assertArrayNotHasKey('api_key', $agence->compteMtn->toArray());
    }
}
