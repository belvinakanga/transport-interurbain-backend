<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compte marchand MTN MoMo de chaque agence (option 3).
 *
 * Les clés sont chiffrées par le modèle (cast « encrypted ») : la colonne
 * ne contient jamais de valeur lisible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agence_comptes_mtn', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agence_id')->unique();
            $table->string('numero_marchand', 20)->nullable();
            $table->text('subscription_key');
            $table->text('api_user');
            $table->text('api_key');
            $table->boolean('actif')->default(false);
            $table->timestamp('verifie_le')->nullable();
            $table->string('derniere_erreur')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agence_comptes_mtn');
    }
};
