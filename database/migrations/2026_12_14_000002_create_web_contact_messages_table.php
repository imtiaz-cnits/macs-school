<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_contact_messages')) {
            Schema::create('web_contact_messages', function (Blueprint $table): void {
                $table->id();
                $table->string('reference_id', 32)->unique();
                $table->string('full_name', 150);
                $table->string('mobile', 25)->index();
                $table->string('email', 150)->nullable();
                $table->string('department', 40)->index();
                $table->string('department_label', 120);
                $table->date('preferred_visit_date')->nullable();
                $table->text('message');

                // ERP Staff Triage Workflow
                $table->string('status', 30)->default('new')->index();
                $table->text('admin_notes')->nullable();
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('handled_at')->nullable();

                // Privacy-preserving submission metadata
                $table->string('submitted_ip_hash', 64)->nullable()->index();
                $table->string('submitted_locale', 8)->default('bn');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_contact_messages');
    }
};
