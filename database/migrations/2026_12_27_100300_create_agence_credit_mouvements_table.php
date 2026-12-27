<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre du crédit Tokende des agences (option 3).
 *
 * Une ligne par mouvement, jamais modifiée ni supprimée. Les index uniques
 * empêchent de débiter deux fois la commission d'un même achat, ou de
 * créditer deux fois la même recharge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agence_credit_mouvements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agence_id')->index();
            $table->string('type', 20); // recharge | commission | ajustement
            $table->decimal('montant', 12, 2); // positif = crédit, négatif = débit
            $table->decimal('solde_apres', 12, 2);
            $table->string('libelle');
            $table->foreignId('achat_id')->nullable();
            $table->foreignId('transaction_mtn_id')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->timestamps();

            $table->unique(['type', 'achat_id']);
            $table->unique(['type', 'transaction_mtn_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agence_credit_mouvements');
    }
};
