<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Demandes de paiement MTN MoMo (requesttopay) de l'option 3.
 *
 * objet = billet   : le passager paie l'agence (compte de l'agence).
 * objet = recharge : l'agence recharge son crédit (compte de Tokende).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions_mtn', function (Blueprint $table) {
            $table->id();
            $table->uuid('reference')->unique();
            $table->string('objet', 20);
            $table->string('statut', 30)->default('en_attente')->index();
            $table->foreignId('agence_id')->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('trajet_id')->nullable();
            $table->foreignId('reservation_id')->nullable();
            $table->foreignId('achat_id')->nullable();
            $table->decimal('montant', 12, 2);
            $table->decimal('commission', 12, 2)->default(0);
            $table->string('devise', 3);
            $table->string('telephone', 20);
            $table->json('corps')->nullable();
            $table->string('mtn_statut', 30)->nullable();
            $table->string('mtn_transaction_id')->nullable();
            $table->string('message')->nullable();
            $table->timestamp('verifie_le')->nullable();
            $table->timestamp('finalise_le')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions_mtn');
    }
};
