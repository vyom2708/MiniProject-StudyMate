<?php

namespace App\Services\Ai\Generators;

use App\Enums\QuizDifficulty;
use App\Exceptions\Ai\AiException;
use App\Exceptions\Ai\AiMalformedOutputException;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\MaterialInput;
use App\Services\Ai\Prompts\QuizPrompt;
use Random\Randomizer;

/**
 * Questions of one quiz. For long materials the requested count is spread
 * over the chunks by length, then merged. The options of every question are
 * shuffled here, so the position of the answer never follows the AI's habits.
 */
class QuizGenerator
{
    public function __construct(private readonly AiClient $ai) {}

    public function estimateCalls(MaterialInput $input): int
    {
        return $input->chunkCount();
    }

    /**
     * @param  list<string>  $topics
     * @return array{questions: list<array{text: string, options: list<string>, correct_index: int, explanation: string, difficulty: string, topic: string}>, meta: GenerationMeta}
     *
     * @throws AiException
     */
    public function generate(Material $material, User $user, MaterialInput $input, int $count, QuizDifficulty $difficulty, array $topics, ?string $onlyTopic = null): array
    {
        $meta = new GenerationMeta($input);
        $groups = [];

        foreach ($input->distribute($count) as $i => $share) {
            if ($share === 0) {
                continue;
            }

            // Limited to one topic, some parts may have nothing to ask about:
            // let the others make up for them.
            if ($onlyTopic !== null) {
                $share = min($count, $share * 2);
            }

            $prompt = $input->isChunked()
                ? new QuizPrompt($material->title, $material->subject, $input->chunks[$i], $share, $difficulty, $topics, $onlyTopic, $i + 1, $input->chunkCount())
                : new QuizPrompt($material->title, $material->subject, $input->chunks[$i], $share, $difficulty, $topics, $onlyTopic);

            $groups[] = $meta->add($this->ai->run($prompt, $user, $material))->data['questions'];
        }

        $questions = $this->merge($groups, $count);

        if ($questions === []) {
            throw new AiMalformedOutputException(
                'The AI found nothing to ask about this topic in the material. Try another topic.',
                'No questions in any part.',
            );
        }

        return ['questions' => array_map($this->shuffleOptions(...), $questions), 'meta' => $meta];
    }

    /**
     * Remove questions repeated across parts, then trim to $count by taking
     * from the largest part first, so every part stays represented.
     *
     * @param  list<list<array<string, mixed>>>  $groups
     * @return list<array<string, mixed>>
     */
    private function merge(array $groups, int $count): array
    {
        $seen = [];

        foreach ($groups as &$group) {
            $group = array_values(array_filter($group, function (array $question) use (&$seen) {
                $key = QuizPrompt::duplicateKey($question['text']);
                $isNew = ! isset($seen[$key]);
                $seen[$key] = true;

                return $isNew;
            }));
        }
        unset($group);

        while (($sizes = array_map('count', $groups)) !== [] && array_sum($sizes) > $count) {
            array_pop($groups[array_search(max($sizes), $sizes, true)]);
        }

        return array_merge(...$groups);
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>
     */
    private function shuffleOptions(array $question): array
    {
        $order = (new Randomizer)->shuffleArray(array_keys($question['options']));

        return [
            'options' => array_map(fn (int $i) => $question['options'][$i], $order),
            'correct_index' => array_search($question['correct_index'], $order, true),
        ] + $question;
    }
}
