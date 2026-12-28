<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A material is visible and editable only by the student who owns it.
 * Everyone else gets a 404, exactly like a material that does not exist,
 * so ids of other students' materials reveal nothing.
 */
class MaterialPolicy
{
    public function view(User $user, Material $material): Response
    {
        return $this->owner($user, $material);
    }

    public function update(User $user, Material $material): Response
    {
        return $this->owner($user, $material);
    }

    public function delete(User $user, Material $material): Response
    {
        return $this->owner($user, $material);
    }

    public function download(User $user, Material $material): Response
    {
        return $this->owner($user, $material);
    }

    private function owner(User $user, Material $material): Response
    {
        return $material->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
