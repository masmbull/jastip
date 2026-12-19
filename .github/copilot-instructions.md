# GitHub Copilot instructions

<!-- keep-it-out-of-git:start -->
## Keepit (required follow-up)

Bootstrap may be incomplete if this repo already had AGENTS/CI/gitleaks.

1. Read `.agents/keep-it-out-of-git.POST_INSTALL.md` and
   `.agents/keep-it-out-of-git.INSTALL.json` first.
2. Do not assume every guard file was written — check INSTALL.json written vs skipped.
3. Complete project-specific setup: private storage path, path-script regexes,
   gitleaks, CI wiring into *existing* workflows if present, safe-demo-data for
   seeders and any source that hardcodes DB-bound emails/names.
4. Skills live under `.agents/skills/` (sensitive-data-git, safe-demo-data,
   sensitive-path-guard, gitleaks-guard, server-credentials). Read those SKILL.md
   files when relevant.
5. Ask before overwriting human-tuned AGENTS/CI/gitleaks.
6. **User-private keys:** never search/open/print `id_ed25519`, `.pub`, `.ssh/`,
   `*.ppk`, `*.pem`, live `.env`, or cloud cred JSON. Keep PPK/PEM outside
   the repo; deploy auth stays in GitHub Actions secrets.
7. **Server credentials:** never hardcode VPS/server passwords, private keys,
   tokens, or DB credentials in source/config/deployment files. Reference approved
   secret names only; never echo or pass values as CLI arguments.
<!-- keep-it-out-of-git:end -->

