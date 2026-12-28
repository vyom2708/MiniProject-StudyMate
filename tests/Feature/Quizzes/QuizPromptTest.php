<?php

namespace Tests\Feature\Quizzes;

use App\Enums\QuizDifficulty;
use App\Exceptions\Ai\AiMalformedOutputException;
use App\Services\Ai\Prompts\QuizPrompt;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesGemini;
use Tests\TestCase;

/**
 * Strict validation of the AI's questions.
 */
class QuizPromptTest extends TestCase
{
    use FakesGemini;

    private function prompt(QuizDifficulty $difficulty = QuizDifficulty::Mixed, ?string $only = null, int $count = 5): QuizPrompt
    {
        return new QuizPrompt('Notes', 'Biology', 'Text', $count, $difficulty, ['Cells', 'Osmosis'], $only);
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>}>
     */
    public static function brokenQuestions(): array
    {
        return [
            'three options' => [fn ($q) => ['options' => ['a', 'b', 'c']] + $q],
            'five options' => [fn ($q) => ['options' => ['a', 'b', 'c', 'd', 'e']] + $q],
            'duplicate options' => [fn ($q) => ['options' => ['a', 'b', ' b ', 'd']] + $q],
            'empty option' => [fn ($q) => ['options' => ['a', 'b', ' ', 'd']] + $q],
            'option is not text' => [fn ($q) => ['options' => ['a', 'b', 3, 'd']] + $q],
            'index too high' => [fn ($q) => ['correct_index' => 4] + $q],
            'negative index' => [fn ($q) => ['correct_index' => -1] + $q],
            'index is text' => [fn ($q) => ['correct_index' => '1'] + $q],
            'no index' => [fn ($q) => array_diff_key($q, ['correct_index' => 1])],
            'empty question' => [fn ($q) => ['text' => ''] + $q],
            'no explanation' => [fn ($q) => ['explanation' => null] + $q],
            'unknown difficulty' => [fn ($q) => ['difficulty' => 'mixed'] + $q],
            'empty topic' => [fn ($q) => ['topic' => ''] + $q],
        ];
    }

    #[DataProvider('brokenQuestions')]
    public function test_rejects_broken_questions(Closure $break): void
    {
        $payload = $this->quizPayload(5, ['Cells']);
        $payload['questions'][3] = $break($payload['questions'][3]);

        $this->expectException(AiMalformedOutputException::class);
        $this->prompt()->validate($payload);
    }

    public function test_rejects_wrong_counts_and_shapes(): void
    {
        foreach ([[], ['questions' => []], ['questions' => 'none'], ['questions' => ['text']], $this->quizPayload(11, ['Cells'])] as $payload) {
            try {
                $this->prompt()->validate($payload);
                $this->fail('Accepted: '.json_encode($payload));
            } catch (AiMalformedOutputException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_drops_duplicate_questions_and_trims_extras(): void
    {
        $payload = $this->quizPayload(7, ['Cells']);
        $payload['questions'][1]['text'] = '  question 1:   WHICH statement is true ';

        $questions = $this->prompt()->validate($payload)['questions'];

        $this->assertCount(5, $questions);
        $this->assertCount(5, array_unique(array_column($questions, 'text')));
    }

    public function test_options_that_differ_only_in_case_are_different_answers(): void
    {
        $payload = $this->quizPayload(1, ['Cells']);
        $payload['questions'][0]['options'] = ['TT', 'Tt', 'tt', 'tT'];

        $this->assertSame(['TT', 'Tt', 'tt', 'tT'], $this->prompt()->validate($payload)['questions'][0]['options']);
    }

    public function test_letter_labels_are_removed_only_when_all_options_have_them(): void
    {
        $payload = $this->quizPayload(2, ['Cells']);
        $payload['questions'][0]['options'] = ['A) Water', 'B) Salt', 'C) Sugar', 'D) Air'];
        $payload['questions'][1]['options'] = ['A. baumannii', 'E. coli', 'S. aureus', 'B. subtilis'];

        $questions = $this->prompt()->validate($payload)['questions'];

        $this->assertSame(['Water', 'Salt', 'Sugar', 'Air'], $questions[0]['options']);
        $this->assertSame(['A. baumannii', 'E. coli', 'S. aureus', 'B. subtilis'], $questions[1]['options']);
    }

    public function test_difficulty_and_topic_must_match_the_request(): void
    {
        $this->assertCount(5, $this->prompt(QuizDifficulty::Hard, 'Osmosis')->validate($this->quizPayload(5, ['osmosis'], 'hard'))['questions']);

        foreach ([[['Osmosis'], 'easy'], [['Cells'], 'hard']] as [$topics, $difficulty]) {
            try {
                $this->prompt(QuizDifficulty::Hard, 'Osmosis')->validate($this->quizPayload(5, $topics, $difficulty));
                $this->fail('Accepted a wrong topic or difficulty.');
            } catch (AiMalformedOutputException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_large_quizzes_get_a_larger_output_budget(): void
    {
        config(['studymate.ai.max_output_tokens' => 8192]);

        $this->assertSame(8192, $this->prompt(count: 5)->maxOutputTokens());
        $this->assertGreaterThan(12000, $this->prompt(count: 30)->maxOutputTokens());
    }
}
