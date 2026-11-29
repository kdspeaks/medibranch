<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function branches()
    {
        return $this->belongsToMany(Branch::class)->withTimestamps();
    }

    public function canAccessBranch(int $branchId): bool
    {
        if ($this->hasRole('Super Admin')) {
            return true;
        }

        return $this->branches()->whereKey($branchId)->exists();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin');
    }

    /**
     * @return Collection<int, int>
     */
    public function activeBranchIds(): Collection
    {
        return $this->branches()->where('is_active', true)->pluck('branches.id');
    }

    public function canAccessActiveBranch(?int $branchId): bool
    {
        if ($branchId === null) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return Branch::whereKey($branchId)->exists();
        }

        return $this->activeBranchIds()->contains($branchId);
    }

    /**
     * Resolve the branch a branch-scoped view may filter by.
     *
     * Null (all branches) is only ever returned for super admins. Other users get the
     * requested branch when it is one of their active branches, otherwise their first
     * active branch, or 0 (matches nothing) when they have none.
     */
    public function resolveBranchScope(?int $requestedBranchId): ?int
    {
        if ($this->isSuperAdmin()) {
            return $requestedBranchId;
        }

        $branchIds = $this->activeBranchIds();

        if ($requestedBranchId !== null && $branchIds->contains($requestedBranchId)) {
            return $requestedBranchId;
        }

        return $branchIds->first() ?? 0;
    }
}
