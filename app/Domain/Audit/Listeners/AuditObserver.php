<?php

declare(strict_types=1);

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Services\AuditTrail;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Records changes to the models the panel manages (operators, games, limits, users,
 * roles…), but only those made by someone signed in: the game and wallet flows that
 * also touch some of these models (a seed revealed by the crash loop, a webhook
 * delivered by the queue) run without a user and are not panel actions.
 */
final class AuditObserver
{
    public function __construct(private readonly AuditTrail $trail) {}

    public function created(Model $model): void
    {
        $this->recordIfPanel('created', $model);
    }

    public function updated(Model $model): void
    {
        $this->recordIfPanel('updated', $model);
    }

    public function deleted(Model $model): void
    {
        $this->recordIfPanel('deleted', $model);
    }

    public function restored(Model $model): void
    {
        $this->recordIfPanel('restored', $model);
    }

    public function forceDeleted(Model $model): void
    {
        $this->recordIfPanel('force_deleted', $model);
    }

    private function recordIfPanel(string $action, Model $model): void
    {
        if (auth()->user() instanceof User) {
            $this->trail->recordModel($action, $model);
        }
    }
}
