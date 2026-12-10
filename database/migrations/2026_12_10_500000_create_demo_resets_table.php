<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jeton de la dernière réinitialisation de la démo par DEMO_RESET (voir demo:reset, docs/deploiement-render.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_resets', function (Blueprint $table) {
            $table->string('token', 100)->primary();
            $table->timestampTz('reset_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_resets');
    }
};
