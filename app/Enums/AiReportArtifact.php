<?php

namespace App\Enums;

/**
 * What a student can report as wrong AI output (POST /ai/report).
 * artifact_id is the id of a summary, a single flashcard, a topic or a quiz
 * question.
 */
enum AiReportArtifact: string
{
    case Summary = 'summary';
    case Flashcard = 'flashcard';
    case Topic = 'topic';
    case Question = 'question';
}
