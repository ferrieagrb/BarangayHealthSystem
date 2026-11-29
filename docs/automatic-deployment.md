# Automatic deployment to Hostinger

The workflow in `.github/workflows/deploy.yml` deploys pushes and merges to `main` only when the repository variable `AUTO_DEPLOY_ENABLED` equals `true`. Feature branch pushes do not deploy. Until that variable is enabled, merging the workflow cannot change the live website.

## One-time setup

1. Install GitHub CLI if needed: `winget install --id GitHub.cli --exact`. Reopen PowerShell, then run `gh auth login` with a repository administrator account. If GitHub requests it, authorize workflow/repository access.
2. The project-specific SSH public key must already be authorized in Hostinger. This workspace uses the private key at `$env:USERPROFILE\.ssh\barangay_health_deploy`. Do not commit or paste it into chat.
3. From this repository, run `powershell -ExecutionPolicy Bypass -File scripts/deployment/setup-github-secrets.ps1`. This saves `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_PRIVATE_KEY`, and the previously verified `SSH_KNOWN_HOSTS` as GitHub Actions secrets. It leaves deployment disabled. No private key is printed.
4. Commit the workflow and deployment scripts and merge them into `main`.
5. When deployment is approved, run the setup script with `-Enable`. Future merges to `main` will then deploy automatically. To deploy the current `main`, use GitHub **Actions > Deploy main to Hostinger > Run workflow**, selecting `main`.

GitHub documentation: [repository secrets](https://docs.github.com/en/actions/how-tos/write-workflows/choose-what-workflows-do/use-secrets), [workflow triggers](https://docs.github.com/en/actions/reference/workflows-and-actions/workflow-syntax).

## What a deployment does

- Builds Vite assets on the GitHub runner with Node 22; the hosting server does not need Node/npm.
- Uses strict SSH host verification and the exact triggering commit. Concurrent deployments are serialized on GitHub and locked on the server.
- Requires the existing server checkout at `/home/u595702707/domains/bheams.com/public_html` to be on `main`, with no edits to tracked files. GitHub must be reachable from the hosting account and `origin` must point to this public repository.
- Stops before maintenance if an unknown untracked PHP migration exists on the server, or if maintenance mode is already enabled. This hosting account currently has an untracked `database/migrations/2026_05_15_055109_create_vaccinations_table.php`; review and reconcile that file before enabling the first deployment. Do not delete it or run it blindly.
- Saves the environment, tracked application files, previous frontend build, and a MySQL snapshot under `/home/u595702707/private-backups` before changing application files or running migrations.
- Temporarily puts Laravel in maintenance mode. Earlier manually uploaded files that would collide with new tracked files are moved into the private backup; other untracked server files are retained.
- Fast-forwards the server checkout, installs locked production Composer dependencies, installs the built frontend, runs pending migrations, refreshes Laravel configuration/routes/views, and brings the site back online.
- Checks the public login page after deployment. The deployed SHA is recorded at `storage/app/deployed-commit`.

The live `.env`, SSH keys, and uploaded files are never copied from GitHub. The workflow does not run `git reset --hard`, `git clean`, `migrate:fresh`, or database seeding. Keep migrations backward compatible and review them before merging to `main`.

## Failure and recovery

Read the failed step in GitHub Actions. Preflight failures leave the website running. A failure after maintenance mode starts leaves it in maintenance mode rather than serving a partially updated application. The log names the backup directory and previous commit.

Restore the backed-up application/frontend and matching Composer dependencies, or fix and finish the failed deployment, then run `php artisan up`. Database restoration is a separate reviewed action: do not automatically overwrite newer citizen or health records with a backup. A failed HTTP check after the application is back online reports failure without automatically changing files again. Backups and uploaded build archives require periodic retention management.

To stop future automatic deployments, set the repository variable `AUTO_DEPLOY_ENABLED` to `false` in GitHub **Settings > Secrets and variables > Actions > Variables**.
