<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_activity_logs')) {
            Schema::create('user_activity_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_name_snapshot', 150)->nullable();
                $table->string('actor_email_snapshot', 191)->nullable();
                $table->string('actor_role_snapshot', 150)->nullable();
                $table->foreignId('impersonator_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('event_type', 64);
                $table->string('module', 64);
                $table->string('subject_type', 191)->nullable();
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('subject_label', 191)->nullable();
                $table->string('description', 500);
                $table->json('old_values')->nullable();
                $table->json('new_values')->nullable();
                $table->json('changed_fields')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 512)->nullable();
                $table->string('request_method', 10)->nullable();
                $table->string('request_url', 500)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index('created_at', 'ual_created_idx');
                $table->index(['actor_user_id', 'created_at'], 'ual_actor_created_idx');
                $table->index(['event_type', 'created_at'], 'ual_event_created_idx');
                $table->index(['module', 'created_at'], 'ual_module_created_idx');
                $table->index(['subject_type', 'subject_id'], 'ual_subject_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_activity_logs');
    }
};
