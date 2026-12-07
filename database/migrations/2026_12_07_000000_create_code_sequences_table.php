<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Dernier numéro attribué par préfixe de code (voir Shared\Application\CodeGenerator). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('code_sequences', function (Blueprint $table) {
            $table->string('prefix', 30)->primary();   // PF-, MP-, SITE-, SITE-01-E, BL-2026-…
            $table->integer('last_value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('code_sequences');
    }
};
