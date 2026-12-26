<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('web_events')) {
            Schema::table('web_events', function (Blueprint $table): void {
                if (!Schema::hasColumn('web_events', 'event_time')) {
                    $table->string('event_time', 60)->nullable()->after('event_date');
                }
                if (!Schema::hasColumn('web_events', 'location_bn')) {
                    $table->string('location_bn', 255)->nullable()->after('subtitle_en');
                }
                if (!Schema::hasColumn('web_events', 'location_en')) {
                    $table->string('location_en', 255)->nullable()->after('location_bn');
                }
                if (!Schema::hasColumn('web_events', 'show_in_gallery')) {
                    $table->boolean('show_in_gallery')->default(true)->after('banner_path');
                }
            });
        }

        if (!Schema::hasTable('web_event_media')) {
            Schema::create('web_event_media', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('web_event_id')->constrained('web_events')->cascadeOnDelete();
                $table->string('media_type', 16)->default('photo'); // photo|video
                $table->string('file_path', 255)->nullable();
                $table->string('thumbnail_path', 255)->nullable();
                $table->string('video_url', 500)->nullable();
                $table->string('title_bn', 255)->nullable();
                $table->string('title_en', 255)->nullable();
                $table->text('description_bn')->nullable();
                $table->text('description_en')->nullable();
                $table->string('event_tag_bn', 100)->nullable();
                $table->string('event_tag_en', 100)->nullable();
                $table->date('slide_date')->nullable();
                $table->string('slide_time', 60)->nullable();
                $table->string('duration', 40)->nullable();
                $table->integer('sort_order')->default(0);
                $table->timestamps();

                $table->index(['web_event_id', 'sort_order', 'id'], 'web_event_media_event_order_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('web_event_media');

        if (Schema::hasTable('web_events')) {
            Schema::table('web_events', function (Blueprint $table): void {
                $cols = array_values(array_filter(
                    ['event_time', 'location_bn', 'location_en', 'show_in_gallery'],
                    static fn (string $col): bool => Schema::hasColumn('web_events', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
