<?php

namespace App\Enums;

/**
 * An AI-generated artifact of a material. Each has its own generation status
 * (ai_generations row): summary (with key points and key terms), the
 * flashcard set, and the extracted topics.
 */
enum AiArtifactType: string
{
    case Summary = 'summary';
    case Flashcards = 'flashcards';
    case Topics = 'topics';

    public function label(): string
    {
        return match ($this) {
            self::Summary => 'Summary',
            self::Flashcards => 'Flashcards',
            self::Topics => 'Topics',
        };
    }

    public function feature(): AiFeature
    {
        return match ($this) {
            self::Summary => AiFeature::Summary,
            self::Flashcards => AiFeature::Flashcards,
            self::Topics => AiFeature::TopicExtraction,
        };
    }
}
