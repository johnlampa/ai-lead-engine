<?php

namespace App\Providers;

use App\Contracts\CrmGateway;
use App\Contracts\LeadQualifier;
use App\Contracts\ReplySender;
use App\Contracts\ReplyWriter;
use App\Services\Crm\GoHighLevelCrm;
use App\Services\Crm\HubSpotCrm;
use App\Services\Crm\SandboxCrm;
use App\Services\Qualification\FallbackQualifier;
use App\Services\Qualification\RuleBasedQualifier;
use App\Services\Replies\AiReplyWriter;
use App\Services\Replies\MailReplySender;
use App\Services\Replies\N8nReplySender;
use App\Services\Replies\TemplateReplyWriter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LeadQualifier::class, fn ($app) => $app->make(
            config('leads.ai.enabled') ? FallbackQualifier::class : RuleBasedQualifier::class
        ));

        $this->app->bind(ReplyWriter::class, fn ($app) => $app->make(
            config('leads.ai.enabled') ? AiReplyWriter::class : TemplateReplyWriter::class
        ));

        $this->app->bind(CrmGateway::class, fn () => match (config('leads.crm.driver')) {
            'sandbox' => new SandboxCrm,
            'gohighlevel' => new GoHighLevelCrm(config('leads.crm.gohighlevel')),
            'hubspot' => new HubSpotCrm(config('leads.crm.hubspot')),
            default => throw new InvalidArgumentException('Unknown CRM driver: '.config('leads.crm.driver')),
        });

        $this->app->bind(ReplySender::class, fn () => match (config('leads.replies.driver')) {
            'mail' => new MailReplySender,
            'n8n' => new N8nReplySender(config('leads.replies.n8n')),
            default => throw new InvalidArgumentException('Unknown reply driver: '.config('leads.replies.driver')),
        });
    }

    public function boot(): void
    {
        RateLimiter::for('intake', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
