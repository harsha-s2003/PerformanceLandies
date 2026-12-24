<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * `role` is deliberately NOT fillable: it can only be changed through an
 * explicit assignment ($user->role = ...) or forceFill() in trusted code
 * (seeders, admin operations), never via mass assignment from a request.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Default attribute values, so a freshly created model has its role in
     * memory without being re-fetched from the database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'customer',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
        ];
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    public function isCustomer(): bool
    {
        return $this->hasRole(UserRole::Customer);
    }

    /**
     * Relative URL of the dashboard this user should land on.
     */
    public function dashboardUrl(): string
    {
        return route($this->role->dashboardRoute(), absolute: false);
    }

    /**
     * Relative URL of this user's profile page.
     */
    public function profileUrl(): string
    {
        return route($this->role->profileRoute(), absolute: false);
    }
}
