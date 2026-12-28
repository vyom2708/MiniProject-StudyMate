<?php

namespace App\Policies;

use App\Models\Quiz;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * A quiz belongs to one student. Everyone else gets a 404, exactly like a
 * quiz that does not exist.
 */
class QuizPolicy
{
    public function view(User $user, Quiz $quiz): Response
    {
        return $this->owner($user, $quiz);
    }

    public function update(User $user, Quiz $quiz): Response
    {
        return $this->owner($user, $quiz);
    }

    public function delete(User $user, Quiz $quiz): Response
    {
        return $this->owner($user, $quiz);
    }

    public function attempt(User $user, Quiz $quiz): Response
    {
        return $this->owner($user, $quiz);
    }

    private function owner(User $user, Quiz $quiz): Response
    {
        return $quiz->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
