<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('web_notices')) {
            Schema::create('web_notices', function (Blueprint $table): void {
                $table->id();
                $table->string('memo_no', 100)->unique();
                $table->string('title_bn', 255);
                $table->string('title_en', 255);
                $table->string('category', 32)->index(); // important|holiday|exam|others
                $table->date('notice_date')->index();
                $table->string('issued_by_bn', 180);
                $table->string('issued_by_en', 180);
                $table->string('target_audience_bn', 180);
                $table->string('target_audience_en', 180);
                $table->text('summary_bn');
                $table->text('summary_en');
                $table->json('details_json')->nullable();
                $table->string('attachment_path', 255)->nullable();
                $table->string('attachment_name', 255)->nullable();
                $table->unsignedBigInteger('attachment_size_bytes')->nullable();
                $table->boolean('is_pinned')->default(false)->index();
                $table->boolean('is_urgent')->default(false);
                $table->string('status', 24)->default('draft')->index(); // draft|published|archived
                $table->timestamp('published_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'is_pinned', 'notice_date'], 'web_notices_public_sort_idx');
            });
        }

        if (!Schema::hasTable('web_events')) {
            Schema::create('web_events', function (Blueprint $table): void {
                $table->id();
                $table->string('slug', 190)->unique();
                $table->date('event_date')->index();
                $table->string('tag_bn', 100);
                $table->string('tag_en', 100);
                $table->string('tag_tone', 32)->default('emerald');
                $table->string('date_box_tone', 32)->default('emerald');
                $table->string('title_bn', 255);
                $table->string('title_en', 255);
                $table->string('subtitle_bn', 255);
                $table->string('subtitle_en', 255);
                $table->string('modal_title_bn', 255)->nullable();
                $table->string('modal_title_en', 255)->nullable();
                $table->text('modal_body_bn');
                $table->text('modal_body_en');
                $table->string('banner_path', 255)->nullable();
                $table->string('status', 24)->default('draft')->index(); // draft|published|archived
                $table->timestamp('published_at')->nullable();
                $table->integer('sort_order')->default(0)->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'sort_order', 'event_date'], 'web_events_public_sort_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_events');
        Schema::dropIfExists('web_notices');
    }
};
