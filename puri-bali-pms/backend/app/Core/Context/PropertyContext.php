<?php

namespace App\Core\Context;

use App\Modules\Property\Models\Property;

class PropertyContext
{
    private ?Property $property = null;
    private ?string $roleCode = null;
    /** @var string[] */
    private array $permissions = [];

    public function set(Property $property, string $roleCode, array $permissions): void
    {
        $this->property = $property;
        $this->roleCode = $roleCode;
        $this->permissions = $permissions;
    }

    public function property(): ?Property
    {
        return $this->property;
    }

    public function propertyId(): ?string
    {
        return $this->property?->id;
    }

    public function roleCode(): ?string
    {
        return $this->roleCode;
    }

    public function hasPermission(string $permission): bool
    {
        return in_array('*', $this->permissions, true) || in_array($permission, $this->permissions, true);
    }

    public function permissions(): array
    {
        return $this->permissions;
    }
}
