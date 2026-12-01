<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sites', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('timezone', 64)->default('Africa/Porto-Novo');
            $table->string('token_hash')->nullable();       // jeton site <-> central (haché)
            $table->dateTime('last_synced_at', 6)->nullable();
            $table->commonColumns(siteScoped: false, softDeletes: true);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('name', 100)->unique();          // ex. inventory.movement.create
            $table->string('label');
            $table->commonColumns(siteScoped: false);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('code', 50)->unique();           // director, manager, cashier... (Permissions::defaultRoles)
            $table->string('label');
            $table->commonColumns(siteScoped: false, softDeletes: true);
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->uuidRef('role_id');
            $table->uuidRef('permission_id');
            $table->primary(['role_id', 'permission_id']);
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
        });

        Schema::create('user_site_roles', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->uuidRef('user_id');
            $table->uuidRef('role_id');
            $table->commonColumns(siteScoped: true);
            $table->unique(['user_id', 'site_id']);         // un rôle par site
            $table->foreign('user_id')->references('id')->on('users');
            $table->foreign('role_id')->references('id')->on('roles');
            $table->foreign('site_id')->references('id')->on('sites');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->binary('site_id', 16, fixed: true)->nullable()->index();
            $table->binary('user_id', 16, fixed: true)->nullable();
            $table->string('action', 100);                  // ex. catalog.product.updated
            $table->string('entity', 100);
            $table->binary('entity_id', 16, fixed: true);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->dateTime('created_at', 6);
            $table->index(['entity', 'entity_id']);
        });

        // Variante Sanctum : tokenable_id en CHAR(36) (Laravel y écrit la clé en chaîne).
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->string('tokenable_type');
            $table->char('tokenable_id', 36);
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->index(['tokenable_type', 'tokenable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('user_site_roles');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('sites');
    }
};
