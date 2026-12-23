<?php

namespace App\Console\Commands;

use App\Contracts\LeadQualifier;
use App\Data\Qualification;
use App\Models\Lead;
use App\Services\Qualification\AiQualifier;
use App\Services\Qualification\RuleBasedQualifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

class EvaluateQualifier extends Command
{
    protected $signature = 'leads:evaluate
        {--driver=rules : rules or ai}
        {--delay=0 : Seconds to wait between messages, for providers with low rate limits}
        {--min-intent= : Exit with an error if intent accuracy (0-100) falls below this}';

    protected $description = 'Score a qualifier against the labelled example messages';

    private const FIELDS = ['intent', 'budget', 'bedrooms', 'city', 'timeframe', 'urgent'];

    public function handle(): int
    {
        $qualifier = $this->qualifier();

        if ($qualifier === null) {
            $this->error('Driver must be "rules" or "ai".');

            return self::INVALID;
        }

        /** @var list<array{message: string, expected: array<string, mixed>}> $cases */
        $cases = File::json(database_path('evals/leads.json'), JSON_THROW_ON_ERROR);
        $correct = array_fill_keys(self::FIELDS, 0);
        $misses = [];
        $errors = 0;
        $confidentMistakes = 0;
        $elapsed = 0.0;

        foreach ($cases as $i => $case) {
            if ($i > 0) {
                usleep((int) ((float) $this->option('delay') * 1_000_000));
            }

            try {
                // Provider limits say nothing about accuracy, so wait them out.
                $result = retry([15_000, 30_000, 60_000], function () use ($qualifier, $case, &$elapsed) {
                    $startedAt = microtime(true);
                    $result = $qualifier->qualify(new Lead(['message' => $case['message'], 'name' => 'Test', 'email' => 'test@example.com']));
                    $elapsed += microtime(true) - $startedAt;

                    return $result;
                }, when: fn (Throwable $e) => $e instanceof RateLimitedException || $e instanceof ProviderOverloadedException);
            } catch (Throwable $e) {
                $errors++;
                $misses[] = [$i + 1, 'error', '', mb_strimwidth($e->getMessage(), 0, 60, '...')];

                continue;
            }

            foreach (self::FIELDS as $field) {
                $expected = $case['expected'][$field] ?? ($field === 'urgent' ? false : ($field === 'timeframe' ? 'unknown' : null));
                $actual = $this->value($result, $field);

                if ($actual === $expected) {
                    $correct[$field]++;

                    continue;
                }

                $misses[] = [$i + 1, $field, var_export($expected, true), var_export($actual, true)];

                if ($field === 'intent' && $result->confidence >= config('leads.review_threshold')) {
                    $confidentMistakes++;
                }
            }
        }

        $total = count($cases);
        $this->table(['Field', 'Correct', 'Accuracy'], array_map(
            fn (string $field) => [$field, "{$correct[$field]}/{$total}", round(100 * $correct[$field] / $total, 1).'%'],
            self::FIELDS,
        ));

        if ($misses) {
            $this->table(['Case', 'Field', 'Expected', 'Got'], $misses);
        }

        $this->line("Wrong intent that would skip human review: {$confidentMistakes}");
        $this->line("Errors: {$errors}");
        $this->line('Average time per message: '.round(1000 * $elapsed / max(1, $total - $errors)).' ms');

        if ($errors > 0) {
            $this->error('Some messages could not be scored, so these results are incomplete.');

            return self::FAILURE;
        }

        $minimum = $this->option('min-intent');

        return $minimum !== null && 100 * $correct['intent'] / $total < (float) $minimum ? self::FAILURE : self::SUCCESS;
    }

    private function qualifier(): ?LeadQualifier
    {
        return match ($this->option('driver')) {
            'rules' => app(RuleBasedQualifier::class),
            'ai' => app(AiQualifier::class),
            default => null,
        };
    }

    private function value(Qualification $result, string $field): mixed
    {
        $value = $result->{$field};

        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
