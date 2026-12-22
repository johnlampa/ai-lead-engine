#!/bin/sh
# First run: boot n8n once so it creates its encryption key, import everything, then start normally.
set -eu

marker=/home/node/.n8n/.workflows-imported

if [ ! -f "$marker" ]; then
    : "${INTAKE_TOKEN:?}" "${N8N_WEBHOOK_TOKEN:?}"

    n8n start &
    pid=$!
    tries=0
    until wget -qO- http://127.0.0.1:5678/healthz/readiness >/dev/null 2>&1; do
        tries=$((tries + 1))
        kill -0 "$pid" 2>/dev/null && [ "$tries" -lt 90 ] || { echo "n8n did not become ready"; exit 1; }
        sleep 1
    done
    kill "$pid"
    wait "$pid" || true

    credentials=$(mktemp)
    trap 'rm -f "$credentials"' EXIT
    cat > "$credentials" <<JSON
[
  {"id": "leadEngineApi000", "name": "Lead engine API", "type": "httpBearerAuth", "data": {"token": "$INTAKE_TOKEN"}},
  {"id": "replyWebhook0000", "name": "Reply webhook token", "type": "httpHeaderAuth", "data": {"name": "X-Webhook-Token", "value": "$N8N_WEBHOOK_TOKEN"}},
  {"id": "outgoingMail0000", "name": "Outgoing mail", "type": "smtp", "data": {"host": "${SMTP_HOST:-mailpit}", "port": ${SMTP_PORT:-1025}, "secure": false, "disableStartTls": true}}
]
JSON
    n8n import:credentials --input="$credentials"
    rm -f "$credentials"
    n8n import:workflow --separate --input=/setup/workflows

    for id in leadErrors000000 leadIntake000000 sendReply0000000 dailyDigest00000; do
        n8n publish:workflow --id="$id"
    done

    touch "$marker"
fi

exec n8n start
