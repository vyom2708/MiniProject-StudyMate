<?php

namespace Database\Factories;

use App\Enums\MaterialSource;
use App\Enums\MaterialStatus;
use App\Models\Material;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Material>
 */
class MaterialFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => rtrim(fake()->sentence(4), '.'),
            'subject' => fake()->randomElement(['Biology', 'Physics', 'Chemistry', 'History', 'Mathematics']),
            'source' => MaterialSource::Pdf,
            'file_path' => 'materials/'.fake()->uuid().'.pdf',
            'original_name' => fake()->slug(3).'.pdf',
            'mime' => 'application/pdf',
            'size' => fake()->numberBetween(10_000, 5_000_000),
            'extracted_text' => null,
            'status' => MaterialStatus::Uploaded,
            'error_message' => null,
            'processed_at' => null,
        ];
    }

    public function ready(): static
    {
        return $this->state(function () {
            $text = fake()->paragraphs(5, true);

            return [
                'status' => MaterialStatus::Ready,
                'extracted_text' => $text,
                'page_count' => 2,
                'word_count' => str_word_count($text),
                'char_count' => mb_strlen($text),
                'processed_at' => now(),
            ];
        });
    }

    public function processing(): static
    {
        return $this->state(fn () => ['status' => MaterialStatus::Processing]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => MaterialStatus::Failed,
            'error_message' => 'Could not extract text from the file.',
            'processed_at' => now(),
        ]);
    }

    public function plainText(): static
    {
        return $this->state(fn () => [
            'source' => MaterialSource::Paste,
            'file_path' => null,
            'original_name' => null,
            'mime' => 'text/plain',
            'size' => null,
            'page_count' => null,
        ]);
    }
}
