<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Part de la consommation déclarée au-delà du stock de l'atelier : consommée sans sortie de stock. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_run_inputs', function (Blueprint $table) {
            $table->decimal('unissued_quantity', 14, 3)->default(0);   // incluse dans quantity
        });
    }

    public function down(): void
    {
        Schema::table('production_run_inputs', function (Blueprint $table) {
            $table->dropColumn('unissued_quantity');
        });
    }
};
