<?php

namespace App\Enums;

/**
 * The roles a user account can have. Stored in the `users.role` column.
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Customer = 'customer';

    /**
     * The named route of the dashboard this role lands on after login.
     */
    public function dashboardRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.dashboard',
            self::Customer => 'user.dashboard',
        };
    }

    /**
     * The named route of this role's profile page.
     */
    public function profileRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.profile',
            self::Customer => 'user.profile',
        };
    }

    /**
     * The URL path prefix that belongs to this role's area.
     */
    public function pathPrefix(): string
    {
        return match ($this) {
            self::Admin => 'admin',
            self::Customer => 'user',
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
