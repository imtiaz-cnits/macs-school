<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccessControlService;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillUserRolesCommand extends Command
{
    protected $signature = 'rbac:backfill-user-roles
        {--apply : Persist role adjustments to database (omit for read-only dry-run)}';

    protected $description = 'Audit and backfill canonical RBAC roles for protected Super Admin, Admin cleanup, and unassigned teachers/staff (dry-run by default).';

    public function handle(AccessControlService $accessControl): int
    {
        $apply = (bool) $this->option('apply');

        $superRole = Role::where('slug', 'super-admin')->first();
        $adminRole = Role::where('slug', 'admin')->first();
        $officeRole = Role::where('slug', 'office-assistant')->first();
        $teacherRole = Role::where('slug', 'teacher')->first();

        if (!$superRole || !$adminRole || !$officeRole || !$teacherRole) {
            $this->error('Canonical RBAC roles are missing. Please run `php artisan db:seed --class=RbacCatalogSeeder` first.');

            return self::FAILURE;
        }

        $protectedEmail = strtolower(trim((string) config('rbac.protected_super_admin_email', 'imtiaz@macsschool.edu.bd')));
        $legacyAdminEmail = 'admin@macsschool.edu.bd';

        $users = User::with(['roles', 'teacherProfile'])
            ->orderBy('id', 'asc')
            ->get();

        /** @var list<array{
         *     user: User,
         *     type: string,
         *     current_roles: string,
         *     action_label: string,
         *     target_role_slug: string,
         *     detail: string
         * }> $actions
         */
        $actions = [];
        $skipped = [];

        foreach ($users as $user) {
            $emailLower = strtolower(trim((string) $user->email));
            $roleSlugs = $user->roles->pluck('slug')->map(static fn ($s): string => (string) $s)->all();
            $currentDisplay = empty($roleSlugs) ? '(none)' : implode(', ', $roleSlugs);

            // 1. Protected Super Admin must always hold `super-admin`
            if ($emailLower === $protectedEmail) {
                if (!in_array('super-admin', $roleSlugs, true)) {
                    $actions[] = [
                        'user'             => $user,
                        'type'             => 'ensure_protected_super_admin',
                        'current_roles'    => $currentDisplay,
                        'action_label'     => 'ASSIGN super-admin',
                        'target_role_slug' => 'super-admin',
                        'detail'           => 'Protected default Super Admin',
                    ];
                }
                continue;
            }

            // 2. Downgrade admin@macsschool.edu.bd from super-admin -> admin
            if ($emailLower === $legacyAdminEmail && in_array('super-admin', $roleSlugs, true)) {
                $actions[] = [
                    'user'             => $user,
                    'type'             => 'downgrade_legacy_admin',
                    'current_roles'    => $currentDisplay,
                    'action_label'     => 'DOWNGRADE super-admin -> admin',
                    'target_role_slug' => 'admin',
                    'detail'           => 'Restrict Super Admin exclusively to protected developer account',
                ];
                continue;
            }

            // 3. Backfill unassigned users (0 roles) based on linked Teacher designation
            if (empty($roleSlugs)) {
                $teacher = $user->teacherProfile;
                if ($teacher) {
                    $designation = trim((string) ($teacher->designation ?? ''));
                    $isOfficeStaff = stripos($designation, 'office') !== false;

                    if ($isOfficeStaff) {
                        $actions[] = [
                            'user'             => $user,
                            'type'             => 'assign_office_assistant',
                            'current_roles'    => $currentDisplay,
                            'action_label'     => 'ASSIGN office-assistant',
                            'target_role_slug' => 'office-assistant',
                            'detail'           => "Linked staff ({$designation})",
                        ];
                    } else {
                        $actions[] = [
                            'user'             => $user,
                            'type'             => 'assign_teacher',
                            'current_roles'    => $currentDisplay,
                            'action_label'     => 'ASSIGN teacher',
                            'target_role_slug' => 'teacher',
                            'detail'           => "Linked teacher ({$designation})",
                        ];
                    }
                } else {
                    $skipped[] = [
                        'id'    => $user->id,
                        'name'  => $user->name,
                        'email' => $user->email,
                        'note'  => 'Skipped (manual review — 0 roles and no teacher profile)',
                    ];
                }
            }
        }

        $modeLabel = $apply ? 'APPLY' : 'DRY-RUN';
        $this->info("=== RBAC User Role Backfill [{$modeLabel}] ===");
        $this->line('Total Users Scanned: ' . $users->count());
        $this->line('Planned Role Adjustments: ' . count($actions));
        $this->line('Skipped (Manual Review): ' . count($skipped));

        if (!empty($actions)) {
            $tableRows = array_map(static fn (array $item): array => [
                $item['user']->id,
                $item['user']->name,
                $item['user']->email,
                $item['current_roles'],
                $item['action_label'],
                $item['detail'],
            ], $actions);

            $this->table(
                ['User ID', 'Name', 'Email', 'Current Roles', 'Action', 'Reason'],
                $tableRows
            );
        }

        if (!empty($skipped)) {
            $this->warn('Unlinked users with 0 roles (skipped for manual review):');
            $this->table(['User ID', 'Name', 'Email', 'Note'], $skipped);
        }

        if (!$apply) {
            $this->comment('DRY-RUN ONLY: 0 database writes performed. Re-run with `--apply` to persist.');

            return self::SUCCESS;
        }

        if (empty($actions)) {
            $this->info('No pending role adjustments required (0 database writes — already synchronized).');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($actions, $superRole, $adminRole, $officeRole, $teacherRole): void {
            foreach ($actions as $item) {
                /** @var User $user */
                $user = $item['user'];

                match ($item['type']) {
                    'ensure_protected_super_admin' => $user->roles()->syncWithoutDetaching([$superRole->getKey()]),
                    'downgrade_legacy_admin'       => (function () use ($user, $superRole, $adminRole): void {
                        $user->roles()->detach($superRole->getKey());
                        $user->roles()->syncWithoutDetaching([$adminRole->getKey()]);
                    })(),
                    'assign_office_assistant'      => $user->roles()->syncWithoutDetaching([$officeRole->getKey()]),
                    'assign_teacher'               => $user->roles()->syncWithoutDetaching([$teacherRole->getKey()]),
                    default                        => null,
                };
            }
        });

        $accessControl->forgetAllCache();
        $this->info('APPLIED: Successfully synchronized ' . count($actions) . ' user role assignment(s).');

        return self::SUCCESS;
    }
}
