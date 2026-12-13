<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_published_results')) {
            Schema::create('web_published_results', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
                $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
                $table->boolean('is_published')->default(false)->index();
                $table->timestamp('published_at')->nullable();
                $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('unpublished_at')->nullable();
                $table->foreignId('unpublished_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('publish_note', 255)->nullable();
                $table->timestamps();

                $table->unique(['exam_id', 'class_id'], 'web_published_results_exam_class_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_published_results');
    }
};
