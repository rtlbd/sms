# Contributing

How we work on the SMS Gateway. Read this together with [CODE_REVIEW.md](CODE_REVIEW.md).

`main` is the production branch. Nothing is pushed to it directly: every change goes through a pull request, CI and review.

## Branch naming

```
<type>/<short-description>
```

| Type | Use for | Example |
|---|---|---|
| `feat/` | New functionality | `feat/bulk-sms-scheduler` |
| `fix/` | Bug fixes | `fix/report-status-transitions` |
| `security/` | Security fixes | `security/escape-message-number` |
| `perf/` | Performance work | `perf/message-search-index` |
| `refactor/` | No behaviour change | `refactor/split-user-model` |
| `chore/` | Dependencies, tooling | `chore/update-guzzle` |
| `ci/` | Workflows | `ci/add-phpstan` |
| `docs/` | Documentation only | `docs/http3-setup` |
| `hotfix/` | Urgent production fix | `hotfix/cron-crash` |

Lowercase, hyphen-separated, short. Branches created by Dependabot keep their own prefix (`dependabot/…`).

## Commit messages

We use [Conventional Commits](https://www.conventionalcommits.org/):

```
<type>(<optional scope>): <summary in imperative mood, ≤ 72 chars>

<optional body: what and why, wrapped at 72 chars>

<optional footer: Closes #123, BREAKING CHANGE: ...>
```

- Types: `feat`, `fix`, `security`, `perf`, `refactor`, `chore`, `ci`, `docs`, `test`, `build`.
- Scopes (optional): `api`, `ajax`, `ui`, `model`, `db`, `cron`, `docker`, `nginx`, `deps`.
- Breaking changes: add `!` after the type (`feat(api)!: ...`) **and** a `BREAKING CHANGE:` footer.

Examples:

```
fix(api): only allow valid status transitions in report-status
security(ajax): scope remove-messages to the current user
chore(deps): update phpmailer to 7.5
```

## Development workflow

1. **Sync** `main` and branch from it:
   ```bash
   git switch main && git pull
   git switch -c fix/short-description
   ```
2. **Run the stack locally** (see README for `.env` and certificates):
   ```bash
   make up
   make log SERVICES=app
   ```
   Use a copy of the database (`docker/mysql/init/` or `make restore`), never production data on a laptop without need.
3. **Make the change**, small and focused. Schema changes go in `docker/migrate.php` (idempotent).
4. **Check locally** before pushing (same checks as CI):
   ```bash
   # PHP syntax
   find ajax includes model controller services webhooks docker packages -name '*.php' -print0 | xargs -0 -n1 php -l
   find . -maxdepth 1 -name '*.php' -print0 | xargs -0 -n1 php -l
   # Dependencies
   composer validate --no-check-publish && composer audit --no-dev --locked
   # Static analysis (PHPStan phar or: composer global require phpstan/phpstan)
   phpstan analyse
   # Shell / Dockerfile / workflows
   shellcheck docker/*.sh && hadolint Dockerfile && actionlint
   # Frontend
   for f in js/*.js; do node --check "$f"; done
   ```
   `pip install actionlint-py shellcheck-py hadolint-bin` installs the three linters.
5. **Push** and open a pull request.

## Creating a pull request

1. Open the PR against `main`. The description is pre-filled from `.github/pull_request_template.md`. Fill in **every** section (write "N/A" with a reason instead of deleting).
2. Title in Conventional Commit form: `fix(api): ...`.
3. Keep it reviewable: aim for under ~400 changed lines; split bigger work.
4. Open as **Draft** while work is in progress; mark **Ready for review** when CI is green.
5. Code owners (`.github/CODEOWNERS`) are requested automatically.

## Testing requirements

The project has no unit-test suite yet; its automated testing is the CI pipeline below plus manual checks.

| Check (CI job) | What it verifies |
|---|---|
| **PHP lint & Composer** | `php -l` on all PHP, `composer validate`, `composer audit` (fails on any advisory), PHPStan |
| **Lint (workflows, shell, Dockerfile)** | actionlint, shellcheck, hadolint, no whitespace errors / conflict markers in the PR diff |
| **Frontend (JS syntax & Yarn lockfile)** | `node --check` on `js/`, `yarn.lock` in sync with `package.json`, `yarn audit` (high+) |
| **Docker build & smoke** | Builds the image, starts db + app + nginx + cron, checks health, API auth, HTTP/2 + real HTTP/3, blocked paths, cookie flags, refusal of default secrets |

On top of CI, the author must:
- Exercise the changed pages as an **admin** and as a **normal user**.
- For `services/*` changes, call the endpoint with `curl` (and the Android app when device endpoints change).
- For security fixes, show the exploit no longer works (and, where practical, add a smoke step to the Docker CI job so it stays fixed).
- When you add automated tests (e.g. PHPUnit), wire them into the **PHP lint & Composer** job.

## Code review process

- At least **one approval** from a code owner is required; security-sensitive changes (`ajax/`, `services/`, `includes/`, `model/User.php`, `docker/`, nginx) should get a careful second look.
- Reviewers follow [CODE_REVIEW.md](CODE_REVIEW.md) and label comments `blocker:` / `major:` / `minor:` / `nit:` / `question:`.
- Authors respond to every comment: fix it, or explain why not. The reviewer resolves the conversation.
- New commits after approval dismiss the approval (branch protection); ask again for review.
- Aim to give a first review within one working day.

## Merge requirements

A PR can be merged into `main` only when:

1. All required status checks pass:
   - `PHP lint & Composer`
   - `Lint (workflows, shell, Dockerfile)`
   - `Frontend (JS syntax & Yarn lockfile)`
   - `Docker build & smoke`
2. At least one approving review (code owner), no outstanding change requests.
3. All review conversations are resolved.
4. The branch is up to date with `main`.

Merge with **Squash and merge**; the squash commit title is the PR title (Conventional Commit form). Delete the branch afterwards.

Merging does not deploy anything. To ship, cut a release from `main` (`git tag -a v1.2.3 -m v1.2.3 && git push origin v1.2.3`, Semantic Versioning: breaking → major, feature → minor, fix → patch). CI publishes the image `ghcr.io/rtlbd/sms:1.2.3` (and `latest`). On the server set `SMS_IMAGE_TAG=1.2.3` in `.env` and run `make up` (take `make backup` first if the release changes the database), then watch `make log` and `/health`.

## Hotfixes

Same rules, faster: branch `hotfix/...` from `main`, minimal change, PR with the **Rollback Considerations** section filled in, one approval, all checks green. Admin bypass of branch protection is for emergencies only and must be followed by a normal PR review afterwards.

## Security issues

Do **not** open a public issue for a vulnerability (this repository is public). Report it privately to the maintainers (GitHub → Security → *Report a vulnerability*, once private vulnerability reporting is enabled), and fix it in a `security/` branch.
