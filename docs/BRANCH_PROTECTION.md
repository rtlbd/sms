# Branch Protection Setup for `main`

Branch protection **cannot be configured from files in the repository**. A repository admin has to set it up once in GitHub. As of this writing, `main` has **no protection**, so anyone with write access can push to it directly or force-push over it.

Choose **one** of the two methods below: a ruleset (recommended) or a classic branch protection rule.

## Required status checks

These are the CI job names from `.github/workflows/ci.yml`. A check only shows up in the GitHub search box after it has run once (open any PR first).

| Status check | Workflow job |
|---|---|
| `PHP lint & Composer` | `php` |
| `Lint (workflows, shell, Dockerfile)` | `lint` |
| `Frontend (JS syntax & Yarn lockfile)` | `frontend` |
| `Docker build & smoke` | `docker` |

> If a job is renamed in the workflow, update the required checks too. Otherwise PRs wait forever for a check that never reports.

## Option A: Repository ruleset (recommended)

**Settings → Rules → Rulesets → New ruleset → New branch ruleset**

1. **Ruleset name:** `main protection`  ·  **Enforcement status:** `Active`
2. **Bypass list:** leave empty, or add only *Repository admin* with "For pull requests only" (emergency use).
3. **Target branches:** *Add target → Include default branch*.
4. Enable these rules:

| Rule | Setting | Purpose |
|---|---|---|
| **Restrict deletions** | on | `main` cannot be deleted |
| **Require linear history** | on | Squash/rebase merges only |
| **Require a pull request before merging** | on | No direct pushes |
| ↳ Required approvals | `1` | At least one approval |
| ↳ Dismiss stale pull request approvals when new commits are pushed | on | Re-review after changes |
| ↳ Require review from Code Owners | on | Uses `.github/CODEOWNERS` |
| ↳ Require approval of the most recent reviewable push | on | Author can't self-approve the last push |
| ↳ Require conversation resolution before merging | on | All review threads resolved |
| ↳ Allowed merge methods | `Squash` | Clean history |
| **Require status checks to pass** | on | CI must be green |
| ↳ Require branches to be up to date before merging | on | Tested against latest `main` |
| ↳ Status checks | the 4 checks above | |
| **Block force pushes** | on | History cannot be rewritten |

5. **Create**.

## Option B: Classic branch protection rule

**Settings → Branches → Add classic branch protection rule** → *Branch name pattern:* `main`

- [x] Require a pull request before merging
  - [x] Require approvals: **1**
  - [x] Dismiss stale pull request approvals when new commits are pushed
  - [x] Require review from Code Owners
  - [x] Require approval of the most recent reviewable push
- [x] Require status checks to pass before merging
  - [x] Require branches to be up to date before merging
  - Add the 4 status checks listed above
- [x] Require conversation resolution before merging
- [x] Require linear history
- [x] Do not allow bypassing the above settings *(prevents accidental direct pushes by admins too)*
- Allow force pushes: **off**
- Allow deletions: **off**

**Save changes**.

## Option C: GitHub CLI (admin token required)

The same classic rule via the API, for an admin running it from their own machine:

```bash
gh api -X PUT repos/rtlbd/sms/branches/main/protection --input - <<'EOF'
{
  "required_status_checks": {
    "strict": true,
    "contexts": [
      "PHP lint & Composer",
      "Lint (workflows, shell, Dockerfile)",
      "Frontend (JS syntax & Yarn lockfile)",
      "Docker build & smoke"
    ]
  },
  "enforce_admins": true,
  "required_pull_request_reviews": {
    "required_approving_review_count": 1,
    "dismiss_stale_reviews": true,
    "require_code_owner_reviews": true,
    "require_last_push_approval": true
  },
  "restrictions": null,
  "required_linear_history": true,
  "allow_force_pushes": false,
  "allow_deletions": false,
  "required_conversation_resolution": true
}
EOF
```

## Other recommended repository settings

| Where | Setting | Why |
|---|---|---|
| Settings → General → Pull Requests | Allow **squash merging** only; *Default to PR title*; **Automatically delete head branches** | Matches CONTRIBUTING.md |
| Settings → General → Pull Requests | **Always suggest updating pull request branches** | Works with "up to date" requirement |
| Settings → Actions → General → Workflow permissions | **Read repository contents and packages permissions**; do **not** allow Actions to create/approve PRs | Least privilege (the workflow also sets `permissions: contents: read`) |
| Settings → Actions → General → Fork pull request workflows | **Require approval for first-time contributors** (or all outside collaborators) | Public repo: untrusted code runs only after a maintainer looks |
| Settings → Code security | Enable **Dependency graph**, **Dependabot alerts**, **Dependabot security updates** | `.github/dependabot.yml` handles version updates |
| Settings → Code security | Enable **Secret scanning** and **Push protection** (free for public repos) | Blocks committing keys/passwords |
| Settings → Code security | Enable **Private vulnerability reporting** | Referenced in CONTRIBUTING.md |
| Settings → Collaborators and teams | Create a `maintainers` team and use it in `.github/CODEOWNERS` | Reviews don't depend on one person |

## Verify it works

1. Try `git push origin main` from a clone: it must be **rejected**.
2. Open a test PR: the 4 checks appear as **Required**, and **Merge** stays disabled until they pass and one code owner approves.
3. Leave a review comment: merge stays blocked until the conversation is resolved.
