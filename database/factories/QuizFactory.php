<?php

namespace Database\Factories;

use App\Enums\AiGenerationStatus;
use App\Enums\QuizDifficulty;
use App\Models\Material;
use App\Models\Question;
use App\Models\Quiz;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quiz>
 */
class QuizFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'material_id' => fn (array $attributes) => Material::factory()->ready()->state(['user_id' => $attributes['user_id']]),
            'title' => rtrim(fake()->sentence(3), '.').' quiz',
            'difficulty' => fake()->randomElement(QuizDifficulty::cases()),
            'question_count' => 5,
            'requested_count' => 5,
            'status' => AiGenerationStatus::Ready,
            'generated_at' => now(),
        ];
    }

    /**
     * With $count real questions (option 0 is correct, one topic each time).
     */
    public function withQuestions(int $count = 5, ?Topic $topic = null, int $correctIndex = 0): static
    {
        return $this->state(fn () => ['question_count' => $count, 'requested_count' => $count])
            ->afterCreating(function (Quiz $quiz) use ($count, $topic, $correctIndex) {
                foreach (range(1, $count) as $i) {
                    Question::factory()->for($quiz)->create([
                        'topic_id' => $topic?->id,
                        'position' => $i,
                        'correct_index' => $correctIndex,
                    ]);
                }
            });
    }

    public function generating(): static
    {
        return $this->state(fn () => ['status' => AiGenerationStatus::Generating, 'question_count' => 0, 'generated_at' => null]);
    }

    public function failed(string $code = 'provider_unavailable', string $message = 'The AI service is not available right now.'): static
    {
        return $this->state(fn () => [
            'status' => AiGenerationStatus::Failed,
            'question_count' => 0,
            'error_code' => $code,
            'error_message' => $message,
            'generated_at' => null,
        ]);
    }

    /** A cross-material revision quiz. */
    public function revision(): static
    {
        return $this->state(fn () => ['material_id' => null]);
    }
}
