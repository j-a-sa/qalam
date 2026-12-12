<?php

namespace Database\Factories;

use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Post>
 */
class PostFactory extends Factory
{
    protected $model = Post::class;

    public function definition(): array
    {
        return [
            'type' => Post::TYPE_POST,
            'locale' => 'ar',
            'title' => 'مقالة تجريبية '.fake()->unique()->numberBetween(1, 99999),
            'excerpt' => 'ملخص قصير',
            'content' => [
                'type' => 'doc',
                'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'مرحباً بالعالم']]],
                ],
            ],
            'status' => Post::DRAFT,
        ];
    }

    public function page(): static
    {
        return $this->state(['type' => Post::TYPE_PAGE]);
    }

    public function published(): static
    {
        return $this->state(['status' => Post::PUBLISHED, 'published_at' => now()->subMinute()]);
    }
}
