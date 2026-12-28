<?php

namespace App\Enums;

/**
 * Explainable, rule-based mastery level of a topic for one student.
 * The thresholds that map accuracy to a level live in the adaptive engine
 * (later milestone); this enum only names the levels.
 */
enum MasteryLevel: string
{
    case Weak = 'weak';
    case Moderate = 'moderate';
    case Strong = 'strong';
}
