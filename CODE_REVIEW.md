# Code Review Standards

These standards apply to every pull request into `main`. Reviewers use them as a checklist; authors use them before asking for review.

**Stack:** PHP 8.4 (Apache, Alpine) · MariaDB 11.8 via `controller/MysqliDb.php` and the `Entity` models in `model/` · jQuery/AdminLTE frontend (`js/`, vendored libraries in `components/`) · nginx reverse proxy (HTTP/2 + HTTP/3) · Docker Compose · cron loop (`cron.php`, `cron-subscriptions.php`).

> **Note on Go:** this repository has **no Go code**. The backend practices below are written for the PHP backend that exists. If a Go service is ever added, apply the same principles with `gofmt`, `go vet`, `golangci-lint` and `go test -race` added to CI for it.

## Severity labels for review comments

| Prefix | Meaning | Blocks merge? |
|---|---|---|
| `blocker:` | Bug, security hole, data loss, broken deploy | Yes |
| `major:` | Should be fixed in this PR | Yes, unless agreed otherwise |
| `minor:` / `nit:` | Style, naming, small cleanups | No |
| `question:` | Reviewer needs to understand | Until answered |

---

## 1. Code quality and maintainability

- One concern per PR. Unrelated refactors go in a separate PR.
- Follow the existing structure: page (`*.php` at root) → AJAX handler (`ajax/`) → model (`model/`) → `MysqliDb`. Device/API endpoints live in `services/`.
- Put business logic in `model/` classes, not in page templates or AJAX handlers.
- Reuse existing helpers (`includes/functions.php`, `Setting::get`, `__()`) instead of copying logic.
- No dead code, commented-out blocks or debug output (`var_dump`, `print_r`, `error_log` left over from debugging).
- New UI or error text goes through `__()` with a key in `resources/lang/English.php`.
- Type declarations on new functions and methods (parameters and return types).
- PHPStan must pass; **new code must not add baseline entries** (`phpstan-baseline.neon` only shrinks).

## 2. Security review requirements

Every PR touching request handling gets a security pass. Check:

**Authentication and authorization**
- `ajax/` handlers include `includes/ajax_protect.php` and `includes/login.php`.
- Admin actions check `$_SESSION["isAdmin"]` **server-side** (hiding a button is not authorization).
- Objects loaded by an ID from the request are scoped to the owner: `$obj->setUserID($_SESSION["userID"])` before `read()`, unless admin. This is the most common bug class here (IDOR).
- `services/` endpoints authenticate with the API key (`includes/get-user.php`) or the device (`androidId` + `userId`) before doing anything.
- Never trust client-supplied identity headers (`Client-IP`, `X-Forwarded-For`); use `getUserIpAddress()`.

**Injection and output**
- SQL: only bound parameters via `where()`, `rawQuery($sql, $params)`. Column names / ORDER BY from input must be whitelisted.
- HTML: escape everything from users, devices or received SMS with `htmlentities($v, ENT_QUOTES)`, including values in attributes and inside `onclick`/JS strings.
- File paths: `basename()` plus an allow-list; never build an include/require path from request data.
- Shell: avoid; if unavoidable use `escapeshellarg`.

**Secrets and data**
- No secrets in code, fixtures, logs or error messages. Config comes from environment variables via `docker/entrypoint.sh`.
- Do not serialize whole `User`/`Device` objects to clients without checking which fields leave the server (`jsonSerialize`, `toPublicArray`).
- Uploads: extension allow-list, no `.php`/`.html`/`.svg`; served from `uploads/` which never executes PHP.

**Outbound requests**
- Webhooks and provider calls: timeout set, TLS verified, no requests to internal hosts.

## 3. PHP backend best practices

- `declare` types on new code; prefer `===` comparisons.
- Throw exceptions for errors in models; catch them at the endpoint boundary and return the standard JSON error shape.
- Do not suppress errors with `@` except where a failure is expected and handled.
- Keep endpoints thin: validate input → call model → format response.
- Use `DateTime` with the configured `TIMEZONE`; store times consistently.
- No new global state; use `Setting::get()` for configuration stored in the DB.
- Composer: add a dependency only when it is clearly worth it; commit `composer.lock`; `composer audit` must pass.

## 4. API validation and error handling

- Validate **every** input: presence, type (`ctype_digit`, `filter_var`), length, allowed values. Reject unknown enum values (e.g. message status).
- `services/` responses keep the existing envelope:
  `{"success": bool, "data": ..., "error": {"code": int, "message": string} | null}`.
- Use the right HTTP status for auth failures (`401`/`403`) where the endpoint already does; never return `success: true` when nothing was done unless that is the documented behaviour.
- Error messages must not leak internals (SQL, file paths, stack traces) to clients. Log details server-side.
- `ajax/` handlers return `{"result": ...}` or `{"error": ...}` as the existing frontend expects.

## 5. Database query and transaction safety

- Multi-row or multi-table writes run in a transaction (`startTransaction()` / `commit()`), with rollback on exception.
- Do external side effects (FCM push, webhooks, emails, Telegram) **after** commit, and make them safe to retry.
- Avoid check-then-act races on balances and statuses; prefer a single conditional `UPDATE ... WHERE status = ?` / credit decrement in SQL.
- Queries on `Message`, `Contact`, `ApiUsage` must be indexed and limited/paginated.
- Schema changes go in `docker/migrate.php`, are **idempotent** (check before altering), and stay compatible with the previous app version for rollback.

## 6. Concurrency and race conditions

PHP requests run in parallel and the cron container runs alongside the web app. Check:
- Two requests (or a request and cron) updating the same message/user at once: is the outcome still correct?
- Status transitions are validated (e.g. `report-status.php` only allows valid transitions), so retries and duplicates are harmless.
- Cron jobs are idempotent and do not double-send if a run is slow; long work uses a lock (`GET_LOCK` or `flock`) if it can overlap.
- Client retries (Android app, API clients) must not create duplicate messages or double-charge credits.

## 7. Performance and resource usage

- No N+1 patterns: no query or HTTP call per message in a loop when a batch query works.
- Memory: do not load unbounded result sets (`read_all` without limits) on large tables.
- Keep request work under the nginx proxy timeout (120 s); move slow work (bulk sends, webhooks, emails) to the job queue / cron.
- Static assets go through nginx (gzip/brotli); do not add large new frontend libraries without need.

## 8. Logging and monitoring

- Use `error_log()` for server-side errors; logs go to container stdout/stderr (`make log`).
- Log enough context to debug (IDs, status, provider response code), **never** secrets, API keys, passwords, session tokens or message bodies with personal data.
- Health endpoints (`/health`, `/nginx-health`) must stay fast and must not require auth; extend `services/health.php` if a new hard dependency is added.
- Telegram notifications (`model/Telegram.php`) are best-effort and must never break the main request.

## 9. Backward compatibility

- The Android device app and third-party API clients cannot be updated in lockstep. `services/*` changes must be backward compatible: add fields, do not rename/remove them, do not require new parameters without a fallback.
- DB migrations must work with both the old and the new code during a rolling deploy / rollback.
- Changed environment variables keep a safe default or fail fast at startup with a clear message (see `docker/entrypoint.sh`).
- Breaking changes need the **Breaking change** box in the PR template, a migration note and explicit approval.

## 10. Production readiness

A PR is mergeable only when:
- [ ] All required CI checks pass (see CONTRIBUTING.md → Merge requirements).
- [ ] At least one approving review, all conversations resolved.
- [ ] Security checklist in the PR template is honestly filled in.
- [ ] Deployment and rollback steps are written down for anything beyond `make up`.
- [ ] Config/secrets changes are documented in `.env.example` and README.
- [ ] No new PHPStan baseline entries, no new `composer audit` / `yarn audit` findings.
- [ ] For risky changes: tested on a staging stack with a copy of production data and the Android app.

## Reviewer workflow

1. Read the PR description first; ask if the purpose is unclear.
2. Check CI results; do not review a red PR in depth.
3. Review the security-sensitive files first (`ajax/`, `services/`, `includes/`, `model/User.php`, `docker/`, nginx config).
4. Run it locally when the change is non-trivial (`make up`).
5. Approve only when you would be comfortable deploying it yourself.
