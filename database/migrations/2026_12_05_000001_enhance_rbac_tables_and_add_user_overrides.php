<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('roles')) {
            Schema::table('roles', function (Blueprint $table): void {
                if (!Schema::hasColumn('roles', 'hierarchy_level')) {
                    $table->unsignedTinyInteger('hierarchy_level')->default(10)->after('slug');
                }
                if (!Schema::hasColumn('roles', 'is_system')) {
                    $table->boolean('is_system')->default(false)->after('hierarchy_level');
                }
                if (!Schema::hasColumn('roles', 'description')) {
                    $table->string('description', 255)->nullable()->after('is_system');
                }
            });
        }

        if (Schema::hasTable('privileges')) {
            Schema::table('privileges', function (Blueprint $table): void {
                if (!Schema::hasColumn('privileges', 'module')) {
                    $table->string('module', 64)->default('General')->after('description')->index('privileges_module_index');
                }
                if (!Schema::hasColumn('privileges', 'submenu')) {
                    $table->string('submenu', 64)->nullable()->after('module');
                }
                if (!Schema::hasColumn('privileges', 'action')) {
                    $table->string('action', 64)->nullable()->after('submenu');
                }
                if (!Schema::hasColumn('privileges', 'sort_order')) {
                    $table->unsignedInteger('sort_order')->default(0)->after('action');
                }
            });
        }

        if (!Schema::hasTable('user_privilege_overrides')) {
            Schema::create('user_privilege_overrides', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('privilege_id')->constrained('privileges')->cascadeOnDelete();
                $table->enum('effect', ['allow', 'deny']);
                $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'privilege_id'], 'upo_user_privilege_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_privilege_overrides');

        if (Schema::hasTable('privileges')) {
            Schema::table('privileges', function (Blueprint $table): void {
                if (Schema::hasColumn('privileges', 'module')) {
                    $table->dropIndex('privileges_module_index');
                }
                $cols = array_values(array_filter(
                    ['module', 'submenu', 'action', 'sort_order'],
                    static fn (string $col): bool => Schema::hasColumn('privileges', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }

        if (Schema::hasTable('roles')) {
            Schema::table('roles', function (Blueprint $table): void {
                $cols = array_values(array_filter(
                    ['hierarchy_level', 'is_system', 'description'],
                    static fn (string $col): bool => Schema::hasColumn('roles', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
