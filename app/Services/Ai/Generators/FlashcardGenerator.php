<?php

namespace App\Services\Ai\Generators;

use App\Exceptions\Ai\AiException;
use App\Models\Material;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\MaterialInput;
use App\Services\Ai\Prompts\FlashcardsPrompt;

/**
 * Flashcards for a material, tagged with its topics. For long materials the
 * requested count is spread over the chunks by length, then merged.
 */
class FlashcardGenerator
{
    public function __construct(private readonly AiClient $ai) {}

    public function estimateCalls(MaterialInput $input): int
    {
        return $input->chunkCount();
    }

    /**
     * @param  list<string>  $topics
     * @return array{cards: list<array{front: string, back: string, topic: ?string}>, meta: GenerationMeta}
     *
     * @throws AiException
     */
    public function generate(Material $material, User $user, MaterialInput $input, int $count, array $topics): array
    {
        $meta = new GenerationMeta($input);
        $cards = [];

        foreach ($input->distribute($count) as $i => $share) {
            if ($share === 0) {
                continue;
            }

            $prompt = $input->isChunked()
                ? new FlashcardsPrompt($material->title, $material->subject, $input->chunks[$i], $share, $topics, $i + 1, $input->chunkCount())
                : new FlashcardsPrompt($material->title, $material->subject, $input->chunks[$i], $share, $topics);

            array_push($cards, ...$meta->add($this->ai->run($prompt, $user, $material))->data['flashcards']);
        }

        $seen = [];
        $unique = [];
        foreach ($cards as $card) {
            $key = mb_strtolower($card['front']);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $unique[] = $card;
            }
        }

        return ['cards' => array_slice($unique, 0, $count), 'meta' => $meta];
    }
}
