<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('suspended')->default(false);
            $t->boolean('has_password')->default(true);
            $t->string('avatar')->nullable();
            $t->string('theme', 12)->default('system');
            $t->unsignedBigInteger('version')->default(1);
        });
        Schema::create('user_sessions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device');
            $t->boolean('persistent');
            $t->timestamp('created_at');
            $t->timestamp('last_used_at');
            $t->timestamp('expires_at')->index();
            $t->timestamp('revoked_at')->nullable();
            $t->index(['user_id', 'revoked_at']);
        });
        Schema::create('refresh_tokens', function (Blueprint $t) {
            $t->char('digest', 64)->primary();
            $t->foreignUuid('session_id')->constrained('user_sessions')->cascadeOnDelete();
            $t->timestamp('used_at')->nullable();
        });
        Schema::create('verification_challenges', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('email');
            $t->string('purpose', 24);
            $t->char('otp_hash', 64);
            $t->char('link_hash', 64)->unique();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('created_at');
            $t->unique(['user_id', 'purpose']);
        });
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('event', 64);
            $t->timestamp('created_at')->index();
            $t->index(['user_id', 'id']);
        });
        Schema::create('social_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('provider', 20);
            $t->string('subject');
            $t->unique(['provider', 'subject']);
            $t->unique(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        foreach (['social_accounts', 'activity_logs', 'verification_challenges', 'refresh_tokens', 'user_sessions'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['suspended', 'has_password', 'avatar', 'theme', 'version']));
    }
};
