<?php

namespace App\Console\Commands;

use App\Models\MealPoll;
use App\Services\MealPollService;
use Illuminate\Console\Command;
use Throwable;

class LockMealPollCommand extends Command
{
    protected $signature = 'meal:lock {meal_type : Meal slot to lock (lunch or dinner)} {--date= : Optional poll date (YYYY-MM-DD)}';

    protected $description = 'Lock lunch or dinner meal poll entries and summarize headcount';

    public function handle(MealPollService $mealPollService): int
    {
        $rawType = strtolower(trim((string) $this->argument('meal_type')));

        $mealType = match ($rawType) {
            'lunch', '1'  => MealPoll::MEAL_TYPE_LUNCH,
            'dinner', '2' => MealPoll::MEAL_TYPE_DINNER,
            default       => null,
        };

        if ($mealType === null) {
            $this->error('Invalid meal_type. Use "lunch" or "dinner".');
            return self::INVALID;
        }

        $pollDate = trim((string) ($this->option('date') ?? ''));
        if ($pollDate === '') {
            $pollDate = $mealPollService->getTodayDate();
        }

        try {
            $result = $mealPollService->lockMealPoll($pollDate, $mealType, null);

            $this->info(
                sprintf(
                    '%s poll locked for %s. Newly locked: %d | Eating: %d | Out: %d | Fasting: %d | Pending: %d',
                    $result['meal_label'],
                    $result['poll_date'],
                    $result['newly_locked'],
                    $result['eating'],
                    $result['out'],
                    $result['fasting'],
                    $result['pending']
                )
            );

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            return self::FAILURE;
        }
    }
}
