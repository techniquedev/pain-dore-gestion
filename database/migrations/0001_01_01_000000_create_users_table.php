<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remplace la migration users par défaut de Laravel : id UUIDv7 BINARY(16).
 * Les tables du framework (sessions) gardent user_id en CHAR(36) car Laravel
 * y écrit l'identifiant d'authentification sous forme de chaîne.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuidPrimary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 30)->nullable();
            $table->dateTime('email_verified_at', 6)->nullable();
            $table->string('password');                 // hash Argon2id, synchronisé vers les sites
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('failed_login_count')->default(0);
            $table->dateTime('locked_until', 6)->nullable();
            $table->rememberToken();
            $table->commonColumns(siteScoped: false, softDeletes: true);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->char('user_id', 36)->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
