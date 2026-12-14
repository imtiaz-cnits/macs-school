<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Protected Default Super Admin (Developer)
    |--------------------------------------------------------------------------
    |
    | This account is immune to deletion, suspension, email alteration by
    | others, password modification by others, and removal of the super-admin
    | role across Model, Service, Controller, and UI layers.
    |
    */
    'protected_super_admin_email' => env('RBAC_PROTECTED_SUPER_ADMIN_EMAIL', 'imtiaz@macsschool.edu.bd'),

    /*
    |--------------------------------------------------------------------------
    | Canonical Role Hierarchy (6 Tiers)
    |--------------------------------------------------------------------------
    |
    | Legacy `editor` and `user` roles remain untouched in `roles` with
    | `is_system = false` and `hierarchy_level = 10` for backward compatibility.
    |
    */
    'roles' => [
        'super-admin' => [
            'name'            => 'Super Admin',
            'slug'            => 'super-admin',
            'hierarchy_level' => 100,
            'is_system'       => true,
            'description'     => 'Developer — unrestricted system authority, immune to lockout, sole access to User Activity Logs.',
        ],
        'admin' => [
            'name'            => 'Admin',
            'slug'            => 'admin',
            'hierarchy_level' => 80,
            'is_system'       => true,
            'description'     => 'Full school administrative access; manages lower-tier users/roles within own permissions.',
        ],
        'principal' => [
            'name'            => 'Principal',
            'slug'            => 'principal',
            'hierarchy_level' => 70,
            'is_system'       => true,
            'description'     => 'School Principal with full institutional administrative access; managed by Admin/Super Admin and oversees lower-tier staff roles.',
        ],
        'account-manager' => [
            'name'            => 'Account Manager',
            'slug'            => 'account-manager',
            'hierarchy_level' => 50,
            'is_system'       => true,
            'description'     => 'Accounts & Finance specialist covering fee collection, setups, expenses, payables, and financial reports.',
        ],
        'office-assistant' => [
            'name'            => 'Office Assistant',
            'slug'            => 'office-assistant',
            'hierarchy_level' => 40,
            'is_system'       => true,
            'description'     => 'Front-office academic & administrative operations including admissions, attendance, exams logistics, SMS, and stock.',
        ],
        'teacher' => [
            'name'            => 'Teacher and Staffs',
            'slug'            => 'teacher',
            'hierarchy_level' => 20,
            'is_system'       => true,
            'description'     => 'Classroom teachers & staff with attendance, marks entry, and read-only routine/student access.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Session & Registration Security Constants (Enforced in Phase 3)
    |--------------------------------------------------------------------------
    */
    'session' => [
        'absolute_lifetime_seconds' => (int) env('RBAC_SESSION_ABSOLUTE_SECONDS', 43200), // 12 hours
        'idle_lifetime_seconds'     => (int) env('RBAC_SESSION_IDLE_SECONDS', 7200),      // 2 hours
        'idle_ignored_paths'        => [
            'ajax/attendance/device-status',
        ],
        'remember_me_enabled'       => (bool) env('TYRO_LOGIN_REMEMBER_ME', false),
        'registration_enabled'      => (bool) env('TYRO_LOGIN_REGISTRATION_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Immutable Activity Log Configuration
    |--------------------------------------------------------------------------
    */
    'activity_log' => [
        'redacted_fields' => [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'updated_at',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Granular Menu -> Submenu -> Feature Permission Catalog
    |--------------------------------------------------------------------------
    |
    | Note: User Activity Logs are hard-gated to `super-admin` only and are
    | intentionally excluded from this assignable catalog.
    |
    */
    'permissions' => [
        // 1. Dashboard
        ['slug' => 'dashboard.view',          'name' => 'View Dashboard',              'module' => 'Dashboard', 'submenu' => 'Dashboard',     'action' => 'View', 'sort_order' => 10, 'default_roles' => ['admin', 'principal', 'account-manager', 'office-assistant', 'teacher']],
        ['slug' => 'dashboard.device_status', 'name' => 'View Biometric Device Badge', 'module' => 'Dashboard', 'submenu' => 'Topbar Device', 'action' => 'View', 'sort_order' => 20, 'default_roles' => ['admin', 'principal', 'office-assistant']],

        // 2. Student Management
        ['slug' => 'students.view',               'name' => 'View Students List & Profile',     'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'View',    'sort_order' => 100, 'default_roles' => ['admin', 'principal', 'account-manager', 'office-assistant', 'teacher']],
        ['slug' => 'students.create',             'name' => 'Admit New Students',               'module' => 'Student Management', 'submenu' => 'Add New Students',     'action' => 'Create',  'sort_order' => 110, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'students.edit',               'name' => 'Edit Student Profile',             'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Edit',    'sort_order' => 120, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'students.delete',             'name' => 'Delete Student Record',            'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Delete',  'sort_order' => 130, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'students.export',             'name' => 'Export Students (Excel/PDF)',      'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Export',  'sort_order' => 140, 'default_roles' => ['admin', 'principal', 'account-manager', 'office-assistant']],
        ['slug' => 'students.rfid_sync',          'name' => 'RFID Card & Biometric Sync',       'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Sync',    'sort_order' => 150, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'students.custom_fees',        'name' => 'Manage Student Custom Fees',       'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Manage',  'sort_order' => 160, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'students.status_manage',      'name' => 'Discontinue / Reactivate Student', 'module' => 'Student Management', 'submenu' => 'Students Lists',       'action' => 'Manage',  'sort_order' => 170, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'attendance.view',             'name' => 'View Daily Student Attendance',    'module' => 'Student Management', 'submenu' => 'Attendance',           'action' => 'View',    'sort_order' => 180, 'default_roles' => ['admin', 'principal', 'office-assistant', 'teacher']],
        ['slug' => 'attendance.sync',             'name' => 'Sync Student Biometric Device',    'module' => 'Student Management', 'submenu' => 'Attendance',           'action' => 'Sync',    'sort_order' => 190, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'attendance.report.view',      'name' => 'View Attendance Report',           'module' => 'Student Management', 'submenu' => 'Attendance Report',    'action' => 'View',    'sort_order' => 200, 'default_roles' => ['admin', 'principal', 'office-assistant', 'teacher']],
        ['slug' => 'attendance.report.export',    'name' => 'Export Attendance Report',         'module' => 'Student Management', 'submenu' => 'Attendance Report',    'action' => 'Export',  'sort_order' => 210, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'attendance.schedules.manage', 'name' => 'Manage Attendance Schedules',      'module' => 'Student Management', 'submenu' => 'Attendance Schedules', 'action' => 'Manage',  'sort_order' => 220, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'id_cards.manage',             'name' => 'Generate Student ID Cards',        'module' => 'Student Management', 'submenu' => 'ID Card Generation',   'action' => 'Manage',  'sort_order' => 230, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'students.promotion',          'name' => 'Promote Students to Next Class',   'module' => 'Student Management', 'submenu' => 'Student Promotion',    'action' => 'Manage',  'sort_order' => 240, 'default_roles' => ['admin', 'principal']],

        // 3. Exam Management
        ['slug' => 'exams.view',            'name' => 'View Exams List',            'module' => 'Exam Management', 'submenu' => 'Exam List',        'action' => 'View',   'sort_order' => 300, 'default_roles' => ['admin', 'principal', 'office-assistant', 'teacher']],
        ['slug' => 'exams.manage',          'name' => 'Create & Delete Exams',      'module' => 'Exam Management', 'submenu' => 'Exam List',        'action' => 'Manage', 'sort_order' => 310, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'exam_routine.view',     'name' => 'View & Print Exam Routine',  'module' => 'Exam Management', 'submenu' => 'Exam Routine',     'action' => 'View',   'sort_order' => 320, 'default_roles' => ['admin', 'principal', 'office-assistant', 'teacher']],
        ['slug' => 'exam_routine.manage',   'name' => 'Manage Exam Routine',        'module' => 'Exam Management', 'submenu' => 'Exam Routine',     'action' => 'Manage', 'sort_order' => 330, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'exam_schedules.view',   'name' => 'View Exam Setup Schedules',  'module' => 'Exam Management', 'submenu' => 'Exam Setup',       'action' => 'View',   'sort_order' => 340, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'exam_schedules.manage', 'name' => 'Manage Exam Setup Schedules','module' => 'Exam Management', 'submenu' => 'Exam Setup',       'action' => 'Manage', 'sort_order' => 350, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'admit_cards.manage',    'name' => 'Generate Admit Cards',       'module' => 'Exam Management', 'submenu' => 'Admit Card',       'action' => 'Manage', 'sort_order' => 360, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'seat_plans.manage',     'name' => 'Generate Exam Seat Plans',   'module' => 'Exam Management', 'submenu' => 'Seat Plan',        'action' => 'Manage', 'sort_order' => 370, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'marks.entry',           'name' => 'Enter & Update Exam Marks',  'module' => 'Exam Management', 'submenu' => 'Marks Entry',      'action' => 'Manage', 'sort_order' => 380, 'default_roles' => ['admin', 'principal', 'teacher']],
        ['slug' => 'results.view',          'name' => 'Generate Results & Marksheets','module' => 'Exam Management', 'submenu' => 'Results',        'action' => 'View',   'sort_order' => 390, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'tabulation.view',       'name' => 'Generate Tabulation Sheet',  'module' => 'Exam Management', 'submenu' => 'Tabulation Sheet', 'action' => 'View',   'sort_order' => 400, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'certificates.manage',   'name' => 'Generate Certificates',      'module' => 'Exam Management', 'submenu' => 'Certificates',     'action' => 'Manage', 'sort_order' => 410, 'default_roles' => ['admin', 'principal', 'office-assistant']],

        // 4. Staff Management
        ['slug' => 'teachers.view',         'name' => 'View Teachers & Staff List', 'module' => 'Staff Management', 'submenu' => 'Teachers List',    'action' => 'View',   'sort_order' => 500, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'teachers.create',       'name' => 'Add New Teacher / Staff',    'module' => 'Staff Management', 'submenu' => 'Add Teacher',      'action' => 'Create', 'sort_order' => 510, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'teachers.edit',         'name' => 'Edit Teacher & Push Device', 'module' => 'Staff Management', 'submenu' => 'Teachers List',    'action' => 'Edit',   'sort_order' => 520, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'teachers.delete',       'name' => 'Delete Teacher Record',      'module' => 'Staff Management', 'submenu' => 'Teachers List',    'action' => 'Delete', 'sort_order' => 530, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'staff_attendance.view', 'name' => 'View Staff Attendance',      'module' => 'Staff Management', 'submenu' => 'Staff Attendance', 'action' => 'View',   'sort_order' => 540, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'staff_attendance.sync', 'name' => 'Sync Staff Biometric Log',   'module' => 'Staff Management', 'submenu' => 'Staff Attendance', 'action' => 'Sync',   'sort_order' => 550, 'default_roles' => ['admin', 'principal', 'office-assistant']],

        // 5. SMS Management
        ['slug' => 'sms.notice.view', 'name' => 'View Notice SMS & Schedules', 'module' => 'SMS Management', 'submenu' => 'Notice SMS', 'action' => 'View', 'sort_order' => 600, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'sms.notice.send', 'name' => 'Send & Schedule Notice SMS',  'module' => 'SMS Management', 'submenu' => 'Notice SMS', 'action' => 'Send', 'sort_order' => 610, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'sms.result.send', 'name' => 'Send Result SMS',             'module' => 'SMS Management', 'submenu' => 'Result SMS', 'action' => 'Send', 'sort_order' => 620, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'sms.report.view', 'name' => 'View & Print SMS Report',     'module' => 'SMS Management', 'submenu' => 'SMS Report', 'action' => 'View', 'sort_order' => 630, 'default_roles' => ['admin', 'principal', 'office-assistant']],

        // 6. Academic Setup
        ['slug' => 'academic.classes.view',    'name' => 'View Class List',           'module' => 'Academic Setup', 'submenu' => 'Class List',    'action' => 'View',   'sort_order' => 700, 'default_roles' => ['admin', 'principal', 'account-manager', 'office-assistant', 'teacher']],
        ['slug' => 'academic.classes.manage',  'name' => 'Manage Classes',            'module' => 'Academic Setup', 'submenu' => 'Class List',    'action' => 'Manage', 'sort_order' => 710, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.routine.view',    'name' => 'View & Print Class Routine','module' => 'Academic Setup', 'submenu' => 'Class Routine', 'action' => 'View',   'sort_order' => 720, 'default_roles' => ['admin', 'principal', 'office-assistant', 'teacher']],
        ['slug' => 'academic.routine.manage',  'name' => 'Manage Class Routine',      'module' => 'Academic Setup', 'submenu' => 'Class Routine', 'action' => 'Manage', 'sort_order' => 730, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.sections.manage', 'name' => 'Manage Sections',           'module' => 'Academic Setup', 'submenu' => 'Sections',      'action' => 'Manage', 'sort_order' => 740, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.shifts.manage',   'name' => 'Manage Shifts',             'module' => 'Academic Setup', 'submenu' => 'Shifts',        'action' => 'Manage', 'sort_order' => 750, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.sessions.view',   'name' => 'View Academic Sessions',    'module' => 'Academic Setup', 'submenu' => 'Sessions',      'action' => 'View',   'sort_order' => 760, 'default_roles' => ['admin', 'principal', 'account-manager', 'office-assistant']],
        ['slug' => 'academic.sessions.manage', 'name' => 'Manage Sessions & Annual Fees', 'module' => 'Academic Setup', 'submenu' => 'Sessions',  'action' => 'Manage', 'sort_order' => 770, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.branches.manage', 'name' => 'Manage Branches',           'module' => 'Academic Setup', 'submenu' => 'Branches',      'action' => 'Manage', 'sort_order' => 780, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.subjects.manage', 'name' => 'Manage Subjects',           'module' => 'Academic Setup', 'submenu' => 'Subjects',      'action' => 'Manage', 'sort_order' => 790, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'academic.grades.manage',   'name' => 'Manage Grade Scales',       'module' => 'Academic Setup', 'submenu' => 'Grades',        'action' => 'Manage', 'sort_order' => 800, 'default_roles' => ['admin', 'principal']],

        // 7. Accounts & Finance
        ['slug' => 'fees.collection.view',           'name' => 'View Fee Collection & Student Dues',   'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'View',    'sort_order' => 900,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.collection.collect',        'name' => 'Collect Fees & Print POS Receipts',    'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'Collect', 'sort_order' => 910,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.invoice.adjust',            'name' => 'Adjust Invoice Fees & Inline Custom',  'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'Adjust',  'sort_order' => 920,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.invoice.fine_manage',       'name' => 'Add / Waive Late Fines',               'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'Manage',  'sort_order' => 930,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.invoice.restore',           'name' => 'Restore Cancelled Invoices',           'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'Restore', 'sort_order' => 940,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.discount.grant',            'name' => 'Grant Admission Fee Discounts',        'module' => 'Accounts & Finance', 'submenu' => 'Collect Fees',         'action' => 'Grant',   'sort_order' => 950,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.payments.view',             'name' => 'View Receipts List & Reprint POS',     'module' => 'Accounts & Finance', 'submenu' => 'Receipts List',        'action' => 'View',    'sort_order' => 960,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.payments.reverse',          'name' => 'Reverse / Void Collected Payments',    'module' => 'Accounts & Finance', 'submenu' => 'Receipts List',        'action' => 'Reverse', 'sort_order' => 970,  'default_roles' => ['admin', 'principal']],
        ['slug' => 'fees.categories.manage',         'name' => 'Manage Fee Categories',                'module' => 'Accounts & Finance', 'submenu' => 'Fee Categories',       'action' => 'Manage',  'sort_order' => 980,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.setup.view',                'name' => 'View Class-wise Fee Setup',            'module' => 'Accounts & Finance', 'submenu' => 'Fee Setup',            'action' => 'View',    'sort_order' => 990,  'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.setup.manage',              'name' => 'Manage Fee Setup, Clone & Matrix',     'module' => 'Accounts & Finance', 'submenu' => 'Fee Setup',            'action' => 'Manage',  'sort_order' => 1000, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.invoices.generate',         'name' => 'Generate Monthly & Admission Invoices','module' => 'Accounts & Finance', 'submenu' => 'Generate Invoices',    'action' => 'Generate','sort_order' => 1010, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'fees.admission_structures.manage','name' => 'Manage Admission Fee Structures',     'module' => 'Accounts & Finance', 'submenu' => 'Admission Structures', 'action' => 'Manage',  'sort_order' => 1020, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'expenses.view',                  'name' => 'View Expenses & Print Vouchers',       'module' => 'Accounts & Finance', 'submenu' => 'Expenses List',        'action' => 'View',    'sort_order' => 1030, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'expenses.create',                'name' => 'Create Expenses & Quick Vendors',      'module' => 'Accounts & Finance', 'submenu' => 'Expenses List',        'action' => 'Create',  'sort_order' => 1040, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'expenses.edit',                  'name' => 'Edit Expenses',                        'module' => 'Accounts & Finance', 'submenu' => 'Expenses List',        'action' => 'Edit',    'sort_order' => 1050, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'expenses.delete',                'name' => 'Delete Expenses',                      'module' => 'Accounts & Finance', 'submenu' => 'Expenses List',        'action' => 'Delete',  'sort_order' => 1060, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'expenses.categories.manage',     'name' => 'Manage Expense Categories',            'module' => 'Accounts & Finance', 'submenu' => 'Expense Categories',   'action' => 'Manage',  'sort_order' => 1070, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'payables.view',                  'name' => 'View Payables & Vendor Ledgers',       'module' => 'Accounts & Finance', 'submenu' => 'Payables & Due',       'action' => 'View',    'sort_order' => 1080, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'payables.manage',                'name' => 'Manage Vendor Opening Balances',       'module' => 'Accounts & Finance', 'submenu' => 'Payables & Due',       'action' => 'Manage',  'sort_order' => 1090, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'vendor_payments.view',           'name' => 'View Vendor Payments',                 'module' => 'Accounts & Finance', 'submenu' => 'Vendor Payments',      'action' => 'View',    'sort_order' => 1100, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'vendor_payments.create',         'name' => 'Record Vendor Payments',               'module' => 'Accounts & Finance', 'submenu' => 'Vendor Payments',      'action' => 'Create',  'sort_order' => 1110, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'reports.financial_statement.view','name' => 'View & Print Financial Statement',    'module' => 'Accounts & Finance', 'submenu' => 'Financial Statement',  'action' => 'View',    'sort_order' => 1120, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'reports.fee_collections.view',   'name' => 'View Fee Collections Report',          'module' => 'Accounts & Finance', 'submenu' => 'Fee Collections',      'action' => 'View',    'sort_order' => 1130, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'reports.category_summary.view',  'name' => 'View Category Summary Report',         'module' => 'Accounts & Finance', 'submenu' => 'Category Summary',     'action' => 'View',    'sort_order' => 1140, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'reports.class_wise.view',        'name' => 'View & Export Class-wise Financial Report', 'module' => 'Accounts & Finance', 'submenu' => 'Class-wise Report', 'action' => 'View',   'sort_order' => 1150, 'default_roles' => ['admin', 'principal', 'account-manager']],
        ['slug' => 'reports.admission.view',         'name' => 'View & Export Admission Reports',      'module' => 'Accounts & Finance', 'submenu' => 'Admission Reports',    'action' => 'View',    'sort_order' => 1160, 'default_roles' => ['admin', 'principal', 'account-manager']],

        // 8. Stock Inventory
        ['slug' => 'inventory.view',   'name' => 'View Stock Inventory & Logs',    'module' => 'Stock Inventory', 'submenu' => 'Stock Inventory', 'action' => 'View',   'sort_order' => 1200, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'inventory.manage', 'name' => 'Manage & Adjust Stock Inventory','module' => 'Stock Inventory', 'submenu' => 'Stock Inventory', 'action' => 'Manage', 'sort_order' => 1210, 'default_roles' => ['admin', 'principal', 'office-assistant']],

        // 9. Administration
        ['slug' => 'admin.users.view',    'name' => 'View Users List',                       'module' => 'Administration', 'submenu' => 'Users',            'action' => 'View',    'sort_order' => 1300, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'admin.users.manage',  'name' => 'Create/Edit Users & Manual Overrides',  'module' => 'Administration', 'submenu' => 'Users',            'action' => 'Manage',  'sort_order' => 1310, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'admin.users.suspend', 'name' => 'Suspend / Unsuspend Users',             'module' => 'Administration', 'submenu' => 'Users',            'action' => 'Suspend', 'sort_order' => 1320, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'admin.users.delete',  'name' => 'Delete Lower-Tier Users',               'module' => 'Administration', 'submenu' => 'Users',            'action' => 'Delete',  'sort_order' => 1330, 'default_roles' => []],
        ['slug' => 'admin.roles.view',    'name' => 'View Roles & Permission Matrix',        'module' => 'Administration', 'submenu' => 'Roles & Access',   'action' => 'View',    'sort_order' => 1340, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'admin.roles.manage',  'name' => 'Manage Role Permissions Matrix',        'module' => 'Administration', 'submenu' => 'Roles & Access',   'action' => 'Manage',  'sort_order' => 1350, 'default_roles' => ['admin', 'principal']],

        // 10. Website Management (Isolated Public Website CMS)
        ['slug' => 'website.notices.view',     'name' => 'View Website Notices',              'module' => 'Website Management', 'submenu' => 'Notices',           'action' => 'View',       'sort_order' => 1400, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.notices.manage',   'name' => 'Manage & Publish Website Notices',  'module' => 'Website Management', 'submenu' => 'Notices',           'action' => 'Manage',     'sort_order' => 1410, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.events.view',      'name' => 'View Website News & Events',        'module' => 'Website Management', 'submenu' => 'News & Events',     'action' => 'View',       'sort_order' => 1420, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.events.manage',    'name' => 'Manage & Publish News & Events',    'module' => 'Website Management', 'submenu' => 'News & Events',     'action' => 'Manage',     'sort_order' => 1430, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.cache.revalidate', 'name' => 'Trigger Public Website Cache Sync', 'module' => 'Website Management', 'submenu' => 'Website Sync',      'action' => 'Revalidate', 'sort_order' => 1440, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'website.results.view',     'name' => 'View Published Portal Results',     'module' => 'Website Management', 'submenu' => 'Published Results', 'action' => 'View',       'sort_order' => 1450, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.results.manage',   'name' => 'Publish & Unpublish Portal Results','module' => 'Website Management', 'submenu' => 'Published Results', 'action' => 'Manage',     'sort_order' => 1460, 'default_roles' => ['admin', 'principal']],
        ['slug' => 'website.admissions.view',  'name' => 'View Online Admission Applications','module' => 'Website Management', 'submenu' => 'Online Admissions', 'action' => 'View',       'sort_order' => 1470, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.admissions.manage','name' => 'Review & Manage Online Admissions', 'module' => 'Website Management', 'submenu' => 'Online Admissions', 'action' => 'Manage',     'sort_order' => 1480, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.contact.view',     'name' => 'View Website Contact Messages',     'module' => 'Website Management', 'submenu' => 'Contact Messages',  'action' => 'View',       'sort_order' => 1490, 'default_roles' => ['admin', 'principal', 'office-assistant']],
        ['slug' => 'website.contact.manage',   'name' => 'Review & Manage Contact Messages',  'module' => 'Website Management', 'submenu' => 'Contact Messages',  'action' => 'Manage',     'sort_order' => 1500, 'default_roles' => ['admin', 'principal', 'office-assistant']],
    ],

    /*
    |--------------------------------------------------------------------------
    | Legacy Unseeded Fallback Map (ONLY when `privileges` table has 0 rows)
    |--------------------------------------------------------------------------
    |
    | Preserves 100% backward compatibility for existing RefreshDatabase
    | PHPUnit tests that assign `super-admin`, `admin`, or `editor` without
    | running RbacCatalogSeeder. Never active when privileges are seeded.
    |
    */
    'legacy_editor_permissions' => [
        'dashboard.view',
        'students.view',
        'students.create',
        'students.edit',
        'students.delete',
        'students.export',
        'students.rfid_sync',
        'students.custom_fees',
        'students.status_manage',
        'students.promotion',
        'fees.invoice.restore',
        'teachers.view',
        'teachers.create',
        'teachers.edit',
        'teachers.delete',
        'academic.classes.view',
        'academic.classes.manage',
        'academic.sections.manage',
        'academic.shifts.manage',
        'academic.sessions.view',
        'academic.sessions.manage',
        'academic.branches.manage',
    ],
];
