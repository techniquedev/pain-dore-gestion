<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Site : événements écrits dans la même transaction que les données métier.
        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->uuidPrimary();                       // UUIDv7 => ordre chronologique d'envoi
            $table->binary('site_id', 16, fixed: true)->nullable();
            $table->string('type', 100);                 // inventory.movement.recorded
            $table->string('entity', 100);
            $table->binary('entity_id', 16, fixed: true);
            $table->unsignedInteger('entity_version');
            $table->json('payload');
            $table->unsignedSmallInteger('schema_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('sent_at', 6)->nullable();  // NULL = non confirmé par le central
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->index(['sent_at', 'id']);
        });

        // Central : déduplication. Un id déjà présent = événement ignoré.
        Schema::create('sync_inbox', function (Blueprint $table) {
            $table->binary('event_id', 16, fixed: true)->primary();
            $table->binary('site_id', 16, fixed: true)->index();
            $table->string('type', 100);
            $table->dateTime('received_at', 6);
        });

        // Central : journal numéroté des changements à redistribuer (pull).
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->bigIncrements('server_seq');
            $table->binary('event_id', 16, fixed: true)->unique();
            $table->binary('target_site_id', 16, fixed: true)->nullable()->index(); // NULL = tous les sites
            $table->string('type', 100);
            $table->string('entity', 100);
            $table->binary('entity_id', 16, fixed: true);
            $table->unsignedInteger('entity_version');
            $table->json('payload');
            $table->dateTime('created_at', 6);
        });

        // Site : dernier server_seq reçu du central.
        Schema::create('sync_cursors', function (Blueprint $table) {
            $table->string('stream', 50)->primary();     // 'central'
            $table->unsignedBigInteger('last_server_seq')->default(0);
            $table->dateTime('last_pulled_at', 6)->nullable();
            $table->dateTime('last_pushed_at', 6)->nullable();
        });

        // Central : conflits de version sur les référentiels, tranchés par un administrateur.
        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->binary('id', 16, fixed: true)->primary();
            $table->binary('event_id', 16, fixed: true)->unique();
            $table->binary('site_id', 16, fixed: true)->index();
            $table->string('entity', 100);
            $table->binary('entity_id', 16, fixed: true);
            $table->unsignedInteger('base_version');     // version sur laquelle le site a modifié
            $table->unsignedInteger('central_version');
            $table->json('site_payload');
            $table->json('central_payload');
            $table->enum('status', ['open', 'kept_central', 'applied_site'])->default('open');
            $table->binary('resolved_by', 16, fixed: true)->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_conflicts');
        Schema::dropIfExists('sync_cursors');
        Schema::dropIfExists('sync_changes');
        Schema::dropIfExists('sync_inbox');
        Schema::dropIfExists('sync_outbox');
    }
};
