<?php

namespace App\Enums;

/**
 * What an AI (Gemini) request was made for. Used for usage/cost reporting.
 */
enum AiFeature: string
{
    case Summary = 'summary';
    case Flashcards = 'flashcards';
    case Quiz = 'quiz';
    case TopicExtraction = 'topic_extraction';
    /** `php artisan studymate:ai-check` (no user). */
    case HealthCheck = 'health_check';
}
