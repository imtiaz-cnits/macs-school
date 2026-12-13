<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_admission_applications')) {
            Schema::create('web_admission_applications', function (Blueprint $table): void {
                $table->id();
                $table->string('tracking_id', 32)->unique();
                $table->string('session_year', 20)->index();
                $table->string('target_class', 40)->index();
                $table->string('target_class_label', 80);
                $table->string('preferred_shift', 20)->default('any');

                // Student Details
                $table->string('student_name_en', 150);
                $table->string('student_name_bn', 150)->nullable();
                $table->date('date_of_birth');
                $table->string('gender', 20);
                $table->string('religion', 40)->nullable();
                $table->string('blood_group', 10)->nullable();
                $table->string('birth_certificate_no', 40)->nullable();
                $table->string('previous_school', 180)->nullable();
                $table->string('previous_class', 60)->nullable();

                // Parents & Guardian Details
                $table->string('father_name', 150);
                $table->string('father_occupation', 120)->nullable();
                $table->string('father_mobile', 25)->nullable();
                $table->string('mother_name', 150);
                $table->string('mother_occupation', 120)->nullable();
                $table->string('mother_mobile', 25)->nullable();
                $table->string('guardian_mobile', 25)->index();
                $table->string('guardian_email', 150)->nullable();

                // Address Details
                $table->string('present_address', 400);
                $table->string('permanent_address', 400)->nullable();

                // Private Isolated Attachments (local disk, NEVER public)
                $table->string('photo_path', 255)->nullable();
                $table->string('photo_name', 200)->nullable();
                $table->unsignedInteger('photo_size_bytes')->nullable();
                $table->string('document_path', 255)->nullable();
                $table->string('document_name', 200)->nullable();
                $table->unsignedInteger('document_size_bytes')->nullable();

                $table->text('applicant_note')->nullable();

                // ERP Staff Review Workflow
                $table->string('status', 30)->default('pending')->index();
                $table->text('admin_notes')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();

                // Privacy-preserving submission metadata
                $table->string('submitted_ip_hash', 64)->nullable()->index();
                $table->string('submitted_locale', 8)->default('bn');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_admission_applications');
    }
};
