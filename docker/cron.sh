#!/bin/sh
set -eu

INTERVAL="${CRON_INTERVAL:-60}"

echo "Starting SMS cron loop (every ${INTERVAL}s)..."

run_job() {
    script="$1"
    # Hide PHP fatals from repeated empty-schema noise; still report failures.
    if ! output="$(php "$script" 2>&1)"; then
        echo "${script##*/} failed at $(date -u +%Y-%m-%dT%H:%M:%SZ)"
        echo "$output" | tail -n 20
        return 1
    fi
    return 0
}

touch /tmp/sms-cron-heartbeat

while true; do
    run_job /var/www/html/cron.php || true
    run_job /var/www/html/cron-subscriptions.php || true
    touch /tmp/sms-cron-heartbeat
    sleep "$INTERVAL"
done
