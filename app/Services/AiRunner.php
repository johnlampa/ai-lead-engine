<?php

namespace App\Services;

use App\Models\AiRun;
use App\Models\Lead;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;
use UnexpectedValueException;

class AiRunner
{
    /** Wrap public text so it cannot close its own delimiter and pose as instructions. */
    public static function quote(string $message): string
    {
        return "<message>\n".preg_replace('/<\s*\/?\s*message\s*>/i', '', $message)."\n</message>";
    }

    /** @return array<string, mixed> */
    public function run(Agent&HasStructuredOutput $agent, string $prompt, string $task, ?Lead $lead = null): array
    {
        $config = config('leads.ai');
        $startedAt = hrtime(true);

        $run = new AiRun([
            'lead_id' => $lead?->exists ? $lead->id : null,
            'task' => $task,
            'provider' => $config['provider'],
            'model' => $config['model'],
        ]);

        try {
            $response = $agent->prompt(
                $prompt,
                provider: $config['provider'],
                model: $config['model'],
                timeout: $config['timeout'],
            );

            if (! $response instanceof StructuredAgentResponse) {
                throw new UnexpectedValueException('The provider did not return structured output.');
            }

            $run->fill([
                'model' => $response->meta->model ?? $config['model'],
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
                'cost' => ($response->usage->inputTokens * $config['input_price']
                    + $response->usage->outputTokens * $config['output_price']) / 1_000_000,
            ]);

            return $response->toArray();
        } catch (Throwable $e) {
            $run->error = Str::limit($e->getMessage(), 490);

            throw $e;
        } finally {
            $run->latency_ms = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $run->save();
        }
    }
}
