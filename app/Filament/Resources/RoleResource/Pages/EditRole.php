<?php

declare(strict_types=1);

namespace App\Filament\Resources\RoleResource\Pages;

use App\Domain\Audit\Services\AuditTrail;
use App\Filament\Resources\RoleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Spatie\Permission\PermissionRegistrar;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    /** @var list<string> */
    private array $permissionsBefore = [];

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function beforeSave(): void
    {
        $this->permissionsBefore = AuditTrail::namesOf($this->getRecord(), 'permissions');
    }

    protected function afterSave(): void
    {
        app(AuditTrail::class)->recordAccess($this->getRecord(), 'permissions', $this->permissionsBefore, AuditTrail::namesOf($this->getRecord(), 'permissions'));

        // Permissions are synced through the relationship, bypassing spatie's cache flush.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
