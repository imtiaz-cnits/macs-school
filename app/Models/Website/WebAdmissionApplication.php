<?php

namespace App\Models\Website;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolated public online admission submission (`web_admission_applications`).
 *
 * Intentionally does NOT use `LogsUserActivity` so unauthenticated public form
 * submissions never pollute staff `user_activity_logs`. Admin staff actions
 * (status updates, deletions) log explicitly via `ActivityLogger`.
 */
class WebAdmissionApplication extends Model
{
    public const STATUS_PENDING     = 'pending';
    public const STATUS_CONTACTED   = 'contacted';
    public const STATUS_SHORTLISTED = 'shortlisted';
    public const STATUS_ADMITTED    = 'admitted';
    public const STATUS_REJECTED    = 'rejected';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_CONTACTED,
        self::STATUS_SHORTLISTED,
        self::STATUS_ADMITTED,
        self::STATUS_REJECTED,
    ];

    /** @var array<string, array{label: string, color: string}> */
    public const STATUS_META = [
        self::STATUS_PENDING     => ['label' => 'Pending Review', 'color' => 'amber'],
        self::STATUS_CONTACTED   => ['label' => 'Contacted',      'color' => 'sky'],
        self::STATUS_SHORTLISTED => ['label' => 'Shortlisted',    'color' => 'indigo'],
        self::STATUS_ADMITTED    => ['label' => 'Admitted',       'color' => 'emerald'],
        self::STATUS_REJECTED    => ['label' => 'Rejected',       'color' => 'rose'],
    ];

    /** @var array<string, array{en: string, bn: string}> */
    public const CLASS_OPTIONS = [
        'play'     => ['en' => 'Play',     'bn' => 'প্লে'],
        'nursery'  => ['en' => 'Nursery',  'bn' => 'নার্সারি'],
        'class-1'  => ['en' => 'Class 1',  'bn' => 'প্রথম শ্রেণি (১ম)'],
        'class-2'  => ['en' => 'Class 2',  'bn' => 'দ্বিতীয় শ্রেণি (২য়)'],
        'class-3'  => ['en' => 'Class 3',  'bn' => 'তৃতীয় শ্রেণি (৩য়)'],
        'class-4'  => ['en' => 'Class 4',  'bn' => 'চতুর্থ শ্রেণি (৪র্থ)'],
        'class-5'  => ['en' => 'Class 5',  'bn' => 'পঞ্চম শ্রেণি (৫ম)'],
        'class-6'  => ['en' => 'Class 6',  'bn' => 'ষষ্ঠ শ্রেণি (৬ষ্ঠ)'],
        'class-7'  => ['en' => 'Class 7',  'bn' => 'সপ্তম শ্রেণি (৭ম)'],
        'class-8'  => ['en' => 'Class 8',  'bn' => 'অষ্টম শ্রেণি (৮ম)'],
        'class-9'  => ['en' => 'Class 9',  'bn' => 'নবম শ্রেণি (৯ম)'],
        'class-10' => ['en' => 'Class 10', 'bn' => 'দশম শ্রেণি (১০ম)'],
    ];

    /** @var array<string, array{en: string, bn: string}> */
    public const SHIFT_OPTIONS = [
        'morning' => ['en' => 'Morning Shift', 'bn' => 'প্রভাতী শিফট (Morning)'],
        'day'     => ['en' => 'Day Shift',     'bn' => 'দিবা শিফট (Day)'],
        'any'     => ['en' => 'Any Shift',     'bn' => 'যেকোনো শিফট'],
    ];

    /** @var list<string> */
    public const GENDERS = ['Male', 'Female', 'Other'];

    /** @var list<string> */
    public const RELIGIONS = ['Islam', 'Hinduism', 'Christianity', 'Buddhism', 'Other'];

    /** @var list<string> */
    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    protected $table = 'web_admission_applications';

    /** @var list<string> */
    protected $fillable = [
        'tracking_id',
        'session_year',
        'target_class',
        'target_class_label',
        'preferred_shift',
        'student_name_en',
        'student_name_bn',
        'date_of_birth',
        'gender',
        'religion',
        'blood_group',
        'birth_certificate_no',
        'previous_school',
        'previous_class',
        'father_name',
        'father_occupation',
        'father_mobile',
        'mother_name',
        'mother_occupation',
        'mother_mobile',
        'guardian_mobile',
        'guardian_email',
        'present_address',
        'permanent_address',
        'photo_path',
        'photo_name',
        'photo_size_bytes',
        'document_path',
        'document_name',
        'document_size_bytes',
        'applicant_note',
        'status',
        'admin_notes',
        'reviewed_by',
        'reviewed_at',
        'submitted_ip_hash',
        'submitted_locale',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'date_of_birth'       => 'date',
        'photo_size_bytes'    => 'integer',
        'document_size_bytes' => 'integer',
        'reviewed_at'         => 'datetime',
    ];

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_META[$this->status]['label'] ?? ucfirst((string) $this->status);
    }

    public function shiftLabel(): string
    {
        return self::SHIFT_OPTIONS[$this->preferred_shift]['en'] ?? 'Any Shift';
    }

    public function formattedPhotoSize(): ?string
    {
        return self::formatBytes($this->photo_size_bytes);
    }

    public function formattedDocumentSize(): ?string
    {
        return self::formatBytes($this->document_size_bytes);
    }

    public function maskedGuardianMobile(): string
    {
        $raw = (string) $this->guardian_mobile;
        if (strlen($raw) < 7) {
            return $raw;
        }

        return substr($raw, 0, 3) . '****' . substr($raw, -4);
    }

    private static function formatBytes(?int $bytes): ?string
    {
        if ($bytes === null || $bytes <= 0) {
            return null;
        }

        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }

        if ($bytes >= 1024) {
            return (int) round($bytes / 1024) . ' KB';
        }

        return $bytes . ' B';
    }
}
