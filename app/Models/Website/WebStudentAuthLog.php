<?php

namespace App\Models\Website;

use App\Models\Student;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebStudentAuthLog extends Model
{
    public const EVENT_LOGIN_SUCCESS   = 'login_success';
    public const EVENT_LOGIN_FAILED    = 'login_failed';
    public const EVENT_LOGIN_LOCKED    = 'login_locked';
    public const EVENT_LOGOUT          = 'logout';
    public const EVENT_SESSION_EXPIRED = 'session_expired';

    public $timestamps = false;

    protected $table = 'web_student_auth_logs';

    /** @var list<string> */
    protected $fillable = [
        'student_id',
        'attempted_identity_hash',
        'event_type',
        'ip_hash',
        'created_at',
    ];

    /** @var array<string, string> */
    protected $casts = [
        'student_id' => 'integer',
        'created_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }
}
