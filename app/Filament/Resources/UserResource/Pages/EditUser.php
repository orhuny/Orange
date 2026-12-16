<?php

declare(strict_types=1);

namespace App\Filament\Resources\UserResource\Pages;

use App\Domain\Audit\Services\AuditTrail;
use App\Filament\Resources\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Spatie\Permission\PermissionRegistrar;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /** @var list<string> */
    private array $rolesBefore = [];

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function beforeSave(): void
    {
        $this->rolesBefore = AuditTrail::namesOf($this->getRecord(), 'roles');
    }

    protected function afterSave(): void
    {
        app(AuditTrail::class)->recordAccess($this->getRecord(), 'roles', $this->rolesBefore, AuditTrail::namesOf($this->getRecord(), 'roles'));

        // Roles are synced through the relationship, bypassing spatie's cache flush.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
