<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionName::cases() as $permissionName) {
            Permission::findOrCreate($permissionName->value, 'web');
        }

        foreach (RoleName::cases() as $roleName) {
            Role::findOrCreate($roleName->value, 'web');
        }

        $this->syncRolePermissions(RoleName::SUPER_ADMIN, PermissionName::cases());
        $this->syncRolePermissions(RoleName::ADMIN, [
            ...PermissionName::platformAdmin(),
            PermissionName::ADMIN_OVERRIDE_CERTIFICATION,
        ]);
        $this->syncRolePermissions(RoleName::FACULTY, [
            ...PermissionName::faculty(),
            PermissionName::CERTIFICATIONS_OVERRIDE,
        ]);
        $this->syncRolePermissions(RoleName::STUDENT, [
            ...PermissionName::student(),
            PermissionName::CERTIFICATIONS_SIGN,
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param array<int, PermissionName> $permissionNames
     */
    private function syncRolePermissions(RoleName $roleName, array $permissionNames): void
    {
        Role::findByName($roleName->value, 'web')->syncPermissions(
            array_map(
                static fn (PermissionName $permissionName): string => $permissionName->value,
                $permissionNames,
            ),
        );
    }
}
