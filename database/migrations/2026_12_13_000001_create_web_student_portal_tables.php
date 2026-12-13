<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_student_sessions')) {
            Schema::create('web_student_sessions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->char('token_hash', 64)->unique();
                $table->char('ip_hash', 64)->nullable();
                $table->char('user_agent_hash', 64)->nullable();
                $table->timestamp('last_used_at')->nullable()->index();
                $table->timestamp('expires_at')->index();
                $table->timestamp('revoked_at')->nullable()->index();
                $table->timestamps();

                $table->index(['student_id', 'revoked_at', 'expires_at'], 'web_student_sessions_active_lookup_idx');
            });
        }

        if (!Schema::hasTable('web_student_auth_logs')) {
            Schema::create('web_student_auth_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
                $table->char('attempted_identity_hash', 64)->index();
                $table->string('event_type', 32)->index(); // login_success|login_failed|login_locked|logout|session_expired
                $table->char('ip_hash', 64)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_student_auth_logs');
        Schema::dropIfExists('web_student_sessions');
    }
};
