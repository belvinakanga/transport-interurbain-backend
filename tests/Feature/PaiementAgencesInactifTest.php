<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Option 3 DÉSACTIVÉE (par défaut) : rien ne change pour les voyageurs ni
 * pour le back-office.
 */
class PaiementAgencesInactifTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuration_dit_inactif(): void
    {
        $this->getJson('/api/paiements-agence/configuration')
            ->assertOk()
            ->assertJson(['actif' => false, 'operateurs' => []]);
    }

    public function test_aucune_route_de_paiement_agence(): void
    {
        $user = User::factory()->create(['role' => 'agent']);

        $this->actingAs($user, 'sanctum')->postJson('/api/paiements-agence', [])->assertNotFound();
        $this->actingAs($user)->get('/agent/credit')->assertNotFound();
        $this->putJson('/api/webhooks/mtn-momo/' . \Illuminate\Support\Str::uuid())->assertNotFound();
    }

    public function test_achat_direct_pas_bloque(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/achats', [])
            ->assertStatus(422); // validation habituelle, pas « paiement_agence_requis »
    }
}
