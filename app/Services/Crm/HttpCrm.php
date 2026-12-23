<?php

namespace App\Services\Crm;

use App\Contracts\CrmGateway;
use App\Exceptions\CrmRejected;
use Illuminate\Http\Client\Response;

abstract class HttpCrm implements CrmGateway
{
    abstract protected function name(): string;

    /** @return list<array{pipeline: string, pipeline_id: string, stage: string, stage_id: string}> */
    abstract public function stages(): array;

    /** Temporary failures throw a retryable exception. Anything else the CRM refuses is final. */
    protected function check(Response $response): Response
    {
        $retryable = $response->serverError() || in_array($response->status(), [408, 429], true);

        if ($response->failed() && ! $retryable) {
            $message = $response->json('message', 'no details');

            throw new CrmRejected("{$this->name()} returned {$response->status()}: ".(is_array($message) ? implode(' ', $message) : $message));
        }

        return $response->throw();
    }
}
