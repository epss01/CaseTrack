<?php

namespace App\Policies;

use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;

class CaseModelPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(...Role::CASE_HANDLING);
    }

    public function viewAny(User $user): bool
    {
        return $user->hasRole(...Role::CASE_HANDLING);
    }

    public function view(User $user, CaseModel $case): bool
    {
        return $user->isSupervisor() || $this->isAssignedTo($user, $case);
    }

    public function update(User $user, CaseModel $case): bool
    {
        return $user->isSupervisor() || $this->isAssignedTo($user, $case);
    }

    public function delete(User $user, CaseModel $case): bool
    {
        return $user->isSupervisor();
    }

    public function reassign(User $user, CaseModel $case): bool
    {
        return $user->isSupervisor();
    }

    public function changeClosure(User $user, CaseModel $case): bool
    {
        return $this->isAssignedTo($user, $case);
    }

    protected function isAssignedTo(User $user, CaseModel $case): bool
    {
        return $user->isInvestigator() && $case->investigator_id === $user->id;
    }
}
