<?php

namespace App\Policies;

use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Students can only read their own attempts (404 for anyone else's).
 */
class QuizAttemptPolicy
{
    public function view(User $user, QuizAttempt $attempt): Response
    {
        return $attempt->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
