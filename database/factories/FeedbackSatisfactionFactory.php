<?php

namespace Database\Factories;

use App\Models\FeedbackSatisfaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeedbackSatisfaction> */
class FeedbackSatisfactionFactory extends Factory
{
    protected $model = FeedbackSatisfaction::class;

    public function definition(): array
    {
        return [
            'score'        => 8,
            'device_token' => bin2hex(random_bytes(16)),
        ];
    }
}
