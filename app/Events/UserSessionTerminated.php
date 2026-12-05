<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserSessionTerminated
{
    use Dispatchable;
    use SerializesModels;

    public const REASON_ABSOLUTE_TIMEOUT = 'absolute_timeout';
    public const REASON_IDLE_TIMEOUT = 'idle_timeout';
    public const REASON_SUSPENDED = 'suspended';

    /**
     * Alias of $ipAddress for convenient listener consumption.
     */
    public ?string $ip;

    public function __construct(
        public readonly User $user,
        public readonly string $reason,
        public readonly ?string $ipAddress = null,
        public readonly ?string $userAgent = null,
    ) {
        $this->ip = $ipAddress;
    }
}
