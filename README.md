# Lead Engine

Reads inquiries sent to a property management company, works out what each person needs, matches them to available homes, and drafts a reply. Staff approve every reply before it goes out.

Built with Laravel 13, n8n and the Laravel AI SDK. Northgate Rentals, its listings and all sample leads are fictional.

![Lead list](docs/leads.png)
![Reviewing a reply](docs/review.png)

## How it works

```mermaid
flowchart LR
    form[Inquiry form<br>n8n] --> api[Intake API]
    api --> dup{Open lead from<br>same person?}
    dup -- yes --> attach[Attach as follow-up]
    dup -- no --> qualify[Qualify<br>AI or rules]
    qualify -- unsure --> person[Staff choose<br>the team]
    person --> match
    qualify -- confident --> match[Match homes,<br>score, draft reply]
    match --> crm[CRM sync]
    match --> approve{Staff approve?}
    approve -- yes --> send[Send reply<br>n8n]
```

Laravel owns the data and every decision. n8n handles the edges: the form, outgoing email, the weekday digest, and reporting workflow failures back to the dashboard.

## Run it

```bash
cp .env.example .env
docker compose run --rm --no-deps app php artisan key:generate --show   # paste into APP_KEY
docker compose up -d
```

The first start takes about a minute while n8n imports its workflows.

| | |
|---|---|
| Inquiry form | http://localhost:5678/form/inquiry |
| Dashboard | http://localhost:8000 (`demo@northgate.test` / `password`) |
| Sent email | http://localhost:8025 |

Replace the `change-me` values in `.env` before exposing any of this.

To run only the app: `composer setup`, then `php artisan serve` and `php artisan queue:work`.

### Turn on AI

Without AI, the app uses keyword rules and reply templates. To use a model, set `AI_ENABLED=true`, `AI_PROVIDER` and `AI_MODEL`. Ollama runs locally for free; OpenAI, Anthropic and Gemini need a key. Gemini has a free tier, but check its data terms before sending it real customer messages.

On a rate-limited plan, add `--delay=5` when running `leads:evaluate`.

### Connect a CRM

| | HubSpot | GoHighLevel |
|---|---|---|
| `CRM_DRIVER` | `hubspot` | `gohighlevel` |
| Token | `HUBSPOT_TOKEN`, with read and write access to contacts and deals | `GHL_TOKEN`, a private integration token with write access to contacts, and read and write access to opportunities |
| Also set | Nothing for the default pipeline | `GHL_LOCATION_ID`, `GHL_PIPELINE_ID`, `GHL_STAGE_ID` |

`php artisan crm:check` tests the connection and lists the pipeline and stage IDs. Add `--sync` to create a sample contact and deal, twice, and confirm the second run reuses the same deal.

Other CRMs can be added by implementing `App\Contracts\CrmGateway`.

## Design decisions

**The model extracts, code decides.** AI turns a message into facts. Matching, scoring and routing are ordinary code, so staff can see why a lead ranked where it did.

**Extracted facts are checked against the message.** If the model returns a budget or city the sender never wrote, it is dropped. Drafts that quote a price or listing we didn't supply are replaced with a template.

**An AI outage doesn't stop intake.** Errors and invalid output fall back to rules and templates, and the lead's history records it.

**Emergencies have a second check.** A pattern check for gas, flooding, fire and similar runs alongside the model, and either one can mark a lead urgent. It also runs on follow-ups, so "now it's flooding" escalates the original.

**Follow-ups only attach to open leads.** Once we have replied, a new message is a new conversation. Treating it as a duplicate would hide it.

**Timeouts are not retried.** If n8n doesn't confirm in time, the email may already have been sent. The lead goes back to staff instead of risking a second email. Refused connections and server errors are retried.

**Scores ignore personal characteristics.** Housing has fair housing rules, so scoring uses only budget, timing, bedrooms, contact details and availability. A test covers this.

## Accuracy

`php artisan leads:evaluate` scores a qualifier against 40 labelled messages in `database/evals/leads.json`, including vague, bilingual and prompt injection examples.

| Field | Rules | Gemini 3.5 Flash-Lite |
|---|---|---|
| Intent | 85% | 100% |
| Budget | 92.5% | 100% |
| Bedrooms | 97.5% | 100% |
| City | 100% | 97.5% |
| Timing | 97.5% | 77.5% |
| Urgent | 97.5% | 97.5% |

The model is better at what people mean and worse at timing. Seven of its nine timing misses are repair requests it called immediate, where the labels say unknown. Timing doesn't affect how repairs are routed, so the prompt was left alone rather than tuned to this set.

The messages are synthetic and two rule bugs were fixed after the first rules run, so treat this as a baseline, not a forecast. The model column is one run at about 0.9 seconds per message. Run `--driver=ai` to score another model.

## Tests

```bash
composer check   # formatting, static analysis, tests
```

## Limits

- HubSpot and GoHighLevel have both been checked with `crm:check --sync`: HubSpot on a live account, GoHighLevel on a sandbox account.
- The Docker setup uses SQLite and PHP's built-in server, which suit a demo. Use PostgreSQL and a real web server in production.
- Everyone who can sign in can approve replies. There are no roles.
