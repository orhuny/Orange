<?php

declare(strict_types=1);

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Services\AuditTrail;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;

/** Panel sign-ins, sign-outs and failed sign-ins, in the audit log. */
final class RecordSignIns
{
    public function __construct(private readonly AuditTrail $trail) {}

    public function onLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->trail->record('signed_in', $event->user, actor: $event->user);
        }
    }

    public function onLogout(Logout $event): void
    {
        if ($event->user instanceof User) {
            $this->trail->record('signed_out', $event->user, actor: $event->user);
        }
    }

    /** The address that was tried (never the password); the user, when it is one. */
    public function onFailed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;
        $email = is_string($email) ? mb_substr($email, 0, 255) : null;
        $user = $event->user instanceof User ? $event->user : null;

        $this->trail->record(
            'sign_in_failed',
            $user,
            actorName: $email,
            target: $user === null ? ['type' => 'User', 'id' => null, 'label' => $email] : null,
        );
    }
}
