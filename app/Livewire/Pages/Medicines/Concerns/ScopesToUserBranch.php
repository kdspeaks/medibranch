<?php

namespace App\Livewire\Pages\Medicines\Concerns;

trait ScopesToUserBranch
{
    /**
     * The branch this table may show, re-checked on every request so a tampered
     * `branchId` can never widen a non-super-admin's scope. Null means all branches.
     */
    protected function scopedBranchId(): ?int
    {
        $user = auth()->user();

        return $user ? $user->resolveBranchScope($this->branchId) : 0;
    }
}
