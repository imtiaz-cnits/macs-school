<?php

namespace App\Listeners;

use App\Events\UserSessionTerminated;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

class AuthActivitySubscriber
{
    public function __construct(
        protected ActivityLogger $logger
    ) {
    }

    public function handleLogin(Login $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        if (!$user || $user->suspended_at !== null) {
            return;
        }

        $this->logger->logAuth(
            'auth.login',
            $user,
            "User signed in ({$user->email})",
            ['guard' => (string) ($event->guard ?: 'web')]
        );
    }

    public function handleLogout(Logout $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        if (!$user) {
            return;
        }

        $this->logger->logAuth(
            'auth.logout',
            $user,
            "User signed out ({$user->email})",
            ['guard' => (string) ($event->guard ?: 'web')]
        );
    }

    public function handleFailed(Failed $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        $credentials = is_array($event->credentials) ? $event->credentials : [];

        // Strictly capture ONLY attempted identifier — NEVER password or credentials
        $attempted = null;
        foreach (['email', 'login', 'username'] as $field) {
            if (!empty($credentials[$field]) && is_string($credentials[$field])) {
                $attempted = trim($credentials[$field]);
                break;
            }
        }

        $label = $attempted ?: ($user?->email ?: 'unknown');

        $this->logger->logAuth(
            'auth.login_failed',
            $user,
            "Failed sign-in attempt for {$label}",
            [
                'attempted_email' => $attempted,
                'guard'           => (string) ($event->guard ?: 'web'),
            ]
        );
    }

    public function handleLockout(Lockout $event): void
    {
        $attempted = null;
        if (isset($event->request)) {
            $raw = $event->request->input('email') ?? $event->request->input('login');
            $attempted = is_string($raw) ? trim($raw) : null;
        }

        $this->logger->logAuth(
            'auth.lockout',
            null,
            'Login rate-limit lockout triggered' . ($attempted ? " for {$attempted}" : ''),
            ['attempted_email' => $attempted]
        );
    }

    public function handleSessionTerminated(UserSessionTerminated $event): void
    {
        $isSuspended = $event->reason === UserSessionTerminated::REASON_SUSPENDED;
        $eventType = $isSuspended ? 'auth.session_suspended' : 'auth.session_expired';

        $description = match ($event->reason) {
            UserSessionTerminated::REASON_ABSOLUTE_TIMEOUT => "Session expired after 12-hour absolute cap ({$event->user->email})",
            UserSessionTerminated::REASON_IDLE_TIMEOUT     => "Session expired after 2-hour inactivity timeout ({$event->user->email})",
            UserSessionTerminated::REASON_SUSPENDED        => "Active session terminated because account was suspended ({$event->user->email})",
            default                                        => "Session terminated ({$event->reason})",
        };

        $this->logger->logAuth(
            $eventType,
            $event->user,
            $description,
            ['reason' => $event->reason],
            $event->ipAddress,
            $event->userAgent
        );
    }

    /**
     * Register the listeners for the subscriber.
     *
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class                 => 'handleLogin',
            Logout::class                => 'handleLogout',
            Failed::class                => 'handleFailed',
            Lockout::class               => 'handleLockout',
            UserSessionTerminated::class => 'handleSessionTerminated',
        ];
    }
}
