<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solde du crédit Tokende de l'agence (option 3).
 *
 * Valeur de lecture rapide : la source de vérité est le registre
 * agence_credit_mouvements, dont chaque ligne porte le solde après coup.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agences', function (Blueprint $table) {
            $table->decimal('credit_solde', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('agences', function (Blueprint $table) {
            $table->dropColumn('credit_solde');
        });
    }
};
