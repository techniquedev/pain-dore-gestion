<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Site : événements écrits dans la même transaction que les données métier.
        Schema::create('sync_outbox', function (Blueprint $table) {
            $table->uuidPrimary();                       // UUIDv7 => ordre chronologique d'envoi
            $table->uuid('site_id')->nullable();
            $table->string('type', 100);                 // inventory.movement.recorded
            $table->string('entity', 100);
            $table->uuid('entity_id');
            $table->integer('entity_version');
            $table->json('payload');
            $table->smallInteger('schema_version');
            $table->dateTime('created_at', 6);
            $table->dateTime('sent_at', 6)->nullable();  // NULL = non confirmé par le central
            $table->integer('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->index(['sent_at', 'id']);
        });

        // Central : déduplication. Un id déjà présent = événement ignoré.
        Schema::create('sync_inbox', function (Blueprint $table) {
            $table->uuid('event_id')->primary();
            $table->uuid('site_id')->index();
            $table->string('type', 100);
            $table->dateTime('received_at', 6);
        });

        // Central : journal numéroté des changements à redistribuer (pull).
        Schema::create('sync_changes', function (Blueprint $table) {
            $table->bigIncrements('server_seq');
            $table->uuid('event_id')->unique();
            $table->uuid('target_site_id')->nullable()->index(); // NULL = tous les sites
            $table->string('type', 100);
            $table->string('entity', 100);
            $table->uuid('entity_id');
            $table->integer('entity_version');
            $table->json('payload');
            $table->dateTime('created_at', 6);
        });

        // Site : dernier server_seq reçu du central.
        Schema::create('sync_cursors', function (Blueprint $table) {
            $table->string('stream', 50)->primary();     // 'central'
            $table->bigInteger('last_server_seq')->default(0);
            $table->dateTime('last_pulled_at', 6)->nullable();
            $table->dateTime('last_pushed_at', 6)->nullable();
        });

        // Central : conflits de version sur les référentiels, tranchés par un administrateur.
        Schema::create('sync_conflicts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('event_id')->unique();
            $table->uuid('site_id')->index();
            $table->string('entity', 100);
            $table->uuid('entity_id');
            $table->integer('base_version');     // version sur laquelle le site a modifié
            $table->integer('central_version');
            $table->json('site_payload');
            $table->json('central_payload');
            $table->string('status', 20)->default('open');
            $table->uuid('resolved_by')->nullable();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE sync_conflicts ADD CONSTRAINT chk_conflicts_status CHECK (status IN ('open', 'kept_central', 'applied_site'))");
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
