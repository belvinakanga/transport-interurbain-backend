<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'activité : qui a fait quoi, quand, sur quelle agence.
 *
 * Écrit par App\Observers\JournalObserver et les écouteurs de connexion.
 * Lignes jamais modifiées. Aucune valeur sensible (mot de passe, clé, jeton).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_activites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('role', 20)->nullable();
            $table->foreignId('agence_id')->nullable()->index();
            $table->string('action', 40)->index();
            $table->string('sujet_type', 40)->nullable();
            $table->unsignedBigInteger('sujet_id')->nullable();
            $table->string('description');
            $table->json('changements')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['sujet_type', 'sujet_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_activites');
    }
};
