<?php

namespace App\Models\Website;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Isolated public website contact inquiry (`web_contact_messages`).
 *
 * Intentionally does NOT use `LogsUserActivity` so unauthenticated public form
 * submissions never pollute staff `user_activity_logs`. Admin staff actions
 * log explicitly via `ActivityLogger`.
 */
class WebContactMessage extends Model
{
    public const STATUS_NEW         = 'new';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_REPLIED     = 'replied';
    public const STATUS_RESOLVED    = 'resolved';
    public const STATUS_ARCHIVED    = 'archived';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_IN_PROGRESS,
        self::STATUS_REPLIED,
        self::STATUS_RESOLVED,
        self::STATUS_ARCHIVED,
    ];

    /** @var array<string, array{label: string, color: string}> */
    public const STATUS_META = [
        self::STATUS_NEW         => ['label' => 'New Inquiry',  'color' => 'amber'],
        self::STATUS_IN_PROGRESS => ['label' => 'In Progress',  'color' => 'sky'],
        self::STATUS_REPLIED     => ['label' => 'Replied',      'color' => 'indigo'],
        self::STATUS_RESOLVED    => ['label' => 'Resolved',     'color' => 'emerald'],
        self::STATUS_ARCHIVED    => ['label' => 'Archived',     'color' => 'slate'],
    ];

    /** @var array<string, array{en: string, bn: string}> */
    public const DEPARTMENT_OPTIONS = [
        'admission'        => ['en' => 'Admission Inquiry (Play–Class 9)',  'bn' => 'ভর্তি সংক্রান্ত তথ্য (প্লে–৯ম শ্রেণি)'],
        'results'          => ['en' => 'Results, Marksheet & Exams',        'bn' => 'ফলাফল, মার্কশিট ও পরীক্ষা শাখা'],
        'principal-office' => ['en' => "Principal's Office & Administration", 'bn' => 'অধ্যক্ষের কার্যালয় ও প্রশাসন'],
        'guardian-desk'    => ['en' => 'Guardian Feedback & Grievance Desk', 'bn' => 'অভিভাবক পরামর্শ ও অভিযোগ ডেস্ক'],
        'fees-accounts'    => ['en' => 'Tuition Fees & Accounts Office',    'bn' => 'বেতন, ফি ও হিসাব শাখা'],
        'ict-portal'       => ['en' => 'ICT Cell & Portal Support',         'bn' => 'আইসিটি সেল ও অনলাইন পোর্টাল সহায়তা'],
    ];

    protected $table = 'web_contact_messages';

    /** @var list<string> */
    protected $fillable = [
        'reference_id',
        'full_name',
        'mobile',
        'email',
        'department',
        'department_label',
        'preferred_visit_date',
        'message',
        'status',
        'admin_notes',
        'handled_by',
        'handled_at',
        'submitted_ip_hash',
        'submitted_locale',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'preferred_visit_date' => 'date',
        'handled_at'           => 'datetime',
    ];

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_META[$this->status]['label'] ?? ucfirst((string) $this->status);
    }

    public function maskedMobile(): string
    {
        $raw = (string) $this->mobile;
        if (strlen($raw) < 7) {
            return $raw;
        }

        return substr($raw, 0, 3) . '****' . substr($raw, -4);
    }
}
