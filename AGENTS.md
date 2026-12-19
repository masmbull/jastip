# Agent instructions

<!-- keep-it-out-of-git:start -->
## Keepit

People data and secrets do not belong in git. Demo seeders/fixtures may stay in
git only when fictional and environment-guarded.

### Agent: post-install setup required

`npx … init` / `update` is only a **bootstrap**. It may skip files that already
existed (unless `update` / `--force`). Before treating this pack as fully active,
the coding agent for **this repo** must complete project-specific setup:

1. Read `.agents/keep-it-out-of-git.POST_INSTALL.md` (written by the installer)
2. Audit what was installed vs skipped (AGENTS, gitleaks, CI, path script, skills)
3. Fill **This repo uses** private-storage path below for this stack
4. Wire guards into *this* project's real workflow (merge CI steps if the repo
   already has `ci-cd.yml` / `tests.yml` instead of relying only on a new workflow)
5. Adapt `scripts/check-sensitive-paths.sh` allow/block regexes to this tree
6. Apply `safe-demo-data` to seeders/factories and any committed source that
   supplies DB identities (fictional rows, production refuse, passwords +
   DB-bound emails/names from env/private storage — not hardcoded literals) —
   do not assume demo data was fixed by init
7. Read `.agents/skills/server-credentials/SKILL.md`; keep VPS/server passwords,
   private keys, tokens, and DB credentials out of source, deployment files, CI,
   containers, and docs. Reference approved secret names only.
8. Ask the human before overwriting existing AGENTS/CI/gitleaks they already tuned

### Private storage (not git)

- **This repo uses:** `storage/app/private/`
- Never force-add gitignored private storage
- Real dumps/imports stay local; use anonymized `Sample…` / `Test…` / Faker in tests

### Guards

- Path check: `bash scripts/check-sensitive-paths.sh` (Git Bash/WSL on Windows)
- Secret scan: gitleaks (see `gitleaks.toml` / CI) when present
- PPK/PEM files must stay entirely outside this repo, including ignored folders;
  add case-insensitive `.gitignore` patterns for both extensions as a backstop only
- Never commit SSH/VPS/deploy keys (`id_ed25519`, `.pub`, `.ssh/`) — use Actions secrets
- Never hardcode VPS/server passwords, private keys, tokens, or DB credentials in
  app/deploy files, CI, containers, or docs. Reference approved secret names;
  see `.agents/skills/server-credentials/SKILL.md`.
- **Agents must skip** user-private keys: do not search, open, or print
  `id_ed25519` / `.pub` / `.ssh/` / `*.ppk` / `*.pem` / live `.env` /
  cloud cred JSON. Point to Actions secret **names** only — never ask the user
  to paste private key material
- Skills: `.agents/skills/` (optional `.cursor/skills/`)

### Safe demo data

- Seeders/factories/fixtures: fictional only
- Demo seeders must refuse production
- Bootstrap passwords **and** DB-bound identities (emails/names that become DB
  rows or identify real accounts) from env/private storage — never hardcode
  live/ops values in committed source (path/gitleaks often miss plain emails)

Skill details: `.agents/skills/*/SKILL.md` and `templates.md`.
<!-- keep-it-out-of-git:end -->
