<!--
Thanks for the PR! Fill in every section. Write "N/A" (with a reason) rather than deleting one.
Review standards: CODE_REVIEW.md · Workflow: CONTRIBUTING.md
-->

## Summary and Purpose

<!-- What does this PR do, and why is it needed? One short paragraph. -->

## Type of Change

<!-- Tick all that apply. -->

- [ ] Bug fix (non-breaking change that fixes an issue)
- [ ] New feature (non-breaking change that adds functionality)
- [ ] Breaking change (existing behaviour, API, device app or data changes)
- [ ] Security fix
- [ ] Performance improvement
- [ ] Refactor (no functional change)
- [ ] Dependency update
- [ ] Infrastructure / Docker / CI
- [ ] Documentation only

## Changes Made

<!-- Bullet list of the notable changes, grouped by area (ajax/, services/, model/, docker/, nginx, ...). -->

-

## Related Issues

<!-- "Closes #123", "Refs #456", or "None". -->

## Testing and Validation

<!-- How did you verify this? Paste commands and results. -->

- [ ] CI is green (PHP lint & Composer, PHPStan, Lint, Frontend, Docker build & smoke)
- [ ] Tested locally with `make up` against a database copy
- [ ] Tested the affected UI pages as an **admin** and as a **normal user**
- [ ] Tested affected API / device endpoints (`services/*`) with `curl` or the Android app
- [ ] Added or updated CI smoke checks for the changed behaviour (if applicable)

**Steps to reproduce / verify:**

1.

## Security Checklist

- [ ] Every new or changed `ajax/` endpoint includes `includes/ajax_protect.php` and `includes/login.php`
- [ ] Admin-only actions check `$_SESSION["isAdmin"]` on the server
- [ ] Records loaded by ID are scoped to the current user (`setUserID(...)`) unless the user is an admin (no IDOR)
- [ ] `services/` endpoints authenticate (API key or device) before reading or changing data
- [ ] All user / device / SMS data printed into HTML is escaped (`htmlentities($v, ENT_QUOTES)`)
- [ ] All SQL uses bound parameters (`where()`, `rawQuery($sql, $params)`); no request data concatenated into SQL
- [ ] File uploads: extension allow-list, stored outside executable paths, no path traversal (`basename`)
- [ ] No secrets, keys, real phone numbers or customer data in code, logs, fixtures or screenshots
- [ ] Outbound HTTP (webhooks, providers) has a timeout and verifies TLS

## Database Changes and Migration

- [ ] No database changes
- [ ] Schema change added to `docker/migrate.php` (idempotent: checks before it alters)
- [ ] Migration is backward compatible with the previous app version (safe to roll back the code)
- [ ] Tested on a copy of production data; large-table changes reviewed for locking time

<!-- Describe tables/columns changed and any data backfill. -->

## API Compatibility and Breaking Changes

- [ ] No change to `services/*` requests or responses (Android app and API clients unaffected)
- [ ] Response fields only **added**, none removed or renamed
- [ ] Breaking change: described below with the migration path for API clients / app version

<!-- Which endpoints, which fields, which app versions are affected? -->

## Performance Impact

- [ ] No expected impact
- [ ] Queries on large tables (`Message`, `Contact`) use indexes and are paginated / limited
- [ ] No new per-message loops doing queries or HTTP calls (N+1)
- [ ] Cron (`cron.php`) run time checked for the expected message volume

<!-- Numbers if you measured anything. -->

## Deployment Requirements

- [ ] None beyond `make up`
- [ ] New / changed environment variables (documented in `.env.example` and README)
- [ ] Container rebuild required (`docker compose up -d --build`)
- [ ] nginx config change (`docker/nginx/default.conf`)
- [ ] Manual step (describe below)

## Rollback Considerations

<!-- How do we undo this if it goes wrong? Redeploy previous image? Is the DB change reversible?
Is a backup needed first (`make backup`)? -->

## Developer Checklist

- [ ] Branch name and commit messages follow CONTRIBUTING.md
- [ ] Self-reviewed the full diff; removed debug output and commented-out code
- [ ] Small, focused PR (one concern)
- [ ] No new PHPStan baseline entries for new code
- [ ] README / `.env.example` / docs updated where behaviour or setup changed
- [ ] Language strings added to `resources/lang/English.php` for new UI / error text
