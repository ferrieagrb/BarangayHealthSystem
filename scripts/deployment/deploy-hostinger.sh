#!/usr/bin/env bash
set -euo pipefail
umask 077

commit=${1:?Expected the GitHub commit SHA}
[[ "$commit" =~ ^[0-9a-f]{40}$ ]] || { echo 'Invalid commit SHA' >&2; exit 1; }

app_dir=/home/u595702707/domains/bheams.com/public_html
backup_root=/home/u595702707/private-backups
artifact=/home/u595702707/deploy-artifacts/$commit/frontend.tar.gz
cd "$app_dir"
[[ "$(pwd -P)" == "$app_dir" ]] || { echo 'Unexpected application path' >&2; exit 1; }
[[ -f .env && -f artisan && -f "$artifact" ]] || { echo 'Missing environment, artisan, or frontend build' >&2; exit 1; }
[[ ! -f storage/framework/down ]] || { echo 'Existing maintenance mode must be reviewed first' >&2; exit 1; }
for executable in git php composer flock tar; do command -v "$executable" > /dev/null; done
[[ "$(git branch --show-current)" == main ]] || { echo 'Server must be on main' >&2; exit 1; }

mkdir -p "$backup_root"
exec 9> "$backup_root/auto-deploy.lock"
flock -n 9 || { echo 'Another deployment is running' >&2; exit 1; }

# Never discard edits made directly on the server.
if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    echo 'Tracked server files have local edits. Review them before deploying.' >&2
    exit 1
fi

git fetch --no-tags origin main
git cat-file -e "$commit^{commit}"
git merge-base --is-ancestor "$commit" origin/main || { echo 'Commit is not on origin/main' >&2; exit 1; }
previous=$(git rev-parse HEAD)
git merge-base --is-ancestor "$previous" "$commit" || { echo 'Deployment must fast-forward the server' >&2; exit 1; }

# Unknown migrations left outside Git must not be run accidentally by migrate.
git ls-files --others --exclude-standard -z -- 'database/migrations/*.php' | while IFS= read -r -d '' file; do
    if ! git cat-file -e "$commit:$file" 2>/dev/null; then
        echo "Untracked migration needs review before deployment: $file" >&2
        exit 1
    fi
done

# Persistent configuration and user uploads must never be deployed from Git.
if [[ -n "$(git diff --name-only "$previous" "$commit" -- .env storage/app public/storage)" ]]; then
    echo 'The incoming commit changes protected configuration or uploads. Review it manually.' >&2
    exit 1
fi

backup=$backup_root/auto-deploy-$(date -u +%Y%m%d-%H%M%S)-${commit:0:12}
mkdir -p "$backup/untracked"
printf '%s\n' "$previous" > "$backup/previous-commit"
cp .env "$backup/environment"
git ls-files -z app bootstrap config database lang public resources routes artisan composer.json composer.lock |
    tar --null -T - -czf "$backup/source.tar.gz"
if [[ -d public/build ]]; then tar -czf "$backup/frontend.tar.gz" -C public build; fi

# Take a database snapshot before any migrations. Nothing is printed from .env.
BACKUP_PATH="$backup/database.sql" php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = Illuminate\Support\Facades\DB::connection();
$config = $connection->getConfig();
if ($config['driver'] !== 'mysql') { throw new RuntimeException('Expected MySQL'); }
$dsn = 'mysql:host='.$config['host'].';port='.($config['port'] ?? 3306).';dbname='.$connection->getDatabaseName();
$dump = new Ifsnop\Mysqldump\Mysqldump($dsn, $config['username'], $config['password'], [
    'single-transaction' => true, 'lock-tables' => false, 'add-locks' => false,
]);
$dump->start(getenv('BACKUP_PATH'));
chmod(getenv('BACKUP_PATH'), 0600);
echo "Database backup completed.\n";
PHP

maintenance=false
on_failure() {
    echo "Deployment failed. Backup: $backup; previous commit: $previous" >&2
    if [[ "$maintenance" == true ]]; then
        echo 'Maintenance mode remains enabled. Review the failure and restore or finish deployment before running php artisan up.' >&2
    fi
}
trap on_failure ERR

php artisan down --retry=60
maintenance=true

# Earlier manual uploads can collide with newly tracked files. Preserve each
# collision in the private backup before the fast-forward; leave other files alone.
git ls-files --others --exclude-standard -z | while IFS= read -r -d '' file; do
    if git cat-file -e "$commit:$file" 2>/dev/null; then
        case "$file" in
            .env|.env.*|storage/*|public/storage/*) echo "Protected collision: $file" >&2; exit 1 ;;
        esac
        mkdir -p "$backup/untracked/$(dirname "$file")"
        mv -- "$file" "$backup/untracked/$file"
    fi
done

# Keep private backup permissions separate from files served by the web server.
(umask 022; git merge --ff-only --no-edit "$commit")
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
(umask 022; tar -xzf "$artifact" -C public)
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan migrate --force
php artisan view:cache
printf '%s\n' "$commit" > storage/app/deployed-commit
php artisan up
maintenance=false
trap - ERR
printf 'Deployed %s. Backup: %s\n' "$commit" "$backup"
