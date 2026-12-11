#!/usr/bin/env bash
# Isolated Git repositories and fake hosting tools; never contacts the live site.
set -euo pipefail
source_script=$(cd "$(dirname "$0")/../.." && pwd)/scripts/deployment/deploy-hostinger.sh
test_root=$(mktemp -d)
trap 'rm -rf -- "$test_root"' EXIT
mkdir -p "$test_root/bin"
export PATH="$test_root/bin:$PATH"
export GIT_CONFIG_NOSYSTEM=1 GIT_CONFIG_GLOBAL=/dev/null
export GIT_AUTHOR_NAME=DeploymentTest GIT_AUTHOR_EMAIL=deployment@example.test
export GIT_COMMITTER_NAME=DeploymentTest GIT_COMMITTER_EMAIL=deployment@example.test

cat > "$test_root/bin/php" <<'STUB'
#!/usr/bin/env bash
set -eu
if [[ $# == 0 ]]; then
    cat > /dev/null
    printf 'test database backup\n' > "$BACKUP_PATH"
else
    printf '%s\n' "$*" >> "$TEST_COMMAND_LOG"
    [[ "$*" != 'artisan down --retry=60' ]] || touch .maintenance-test
    [[ "$*" != 'artisan up' ]] || rm -f .maintenance-test
    if [[ "${FAIL_MIGRATION:-false}" == true && "$*" == 'artisan migrate --force' ]]; then exit 19; fi
fi
STUB
printf '#!/usr/bin/env bash\nexit 0\n' > "$test_root/bin/composer"
# Git for Windows lacks flock; the hosting server has the real flock executable.
printf '#!/usr/bin/env bash\nexit 0\n' > "$test_root/bin/flock"
chmod +x "$test_root/bin/"*

setup_case() {
    case_dir=$test_root/$1
    mkdir -p "$case_dir"
    git init -q --bare "$case_dir/origin.git"
    git init -q -b main "$case_dir/author"
    (
        cd "$case_dir/author"
        mkdir -p app storage/app
        printf 'old\n' > app/version
        printf 'placeholder\n' > artisan
        printf '.env\n/storage/app/*\n/public/build/\n' > .gitignore
        printf '{}\n' > composer.json
        git add .
        git commit -qm initial
        git remote add origin "$case_dir/origin.git"
        git push -q origin main
    )
    git clone -q -b main "$case_dir/origin.git" "$case_dir/live"
    mkdir -p "$case_dir/live/storage/app/public" "$case_dir/backups" "$case_dir/build/build"
    printf 'keep-env\n' > "$case_dir/live/.env"
    printf 'keep-upload\n' > "$case_dir/live/storage/app/public/photo"
    printf 'built\n' > "$case_dir/build/build/manifest.json"
    export TEST_COMMAND_LOG=$case_dir/commands
    : > "$TEST_COMMAND_LOG"
    export FAIL_MIGRATION=false
}

prepare_commit() {
    (
        cd "$case_dir/author"
        printf 'new\n' > app/version
        mkdir -p public/css
        printf 'new-style\n' > public/css/new.css
        git add .
        git commit -qm update
        git push -q origin main
    )
    commit=$(git -C "$case_dir/author" rev-parse HEAD)
    mkdir -p "$case_dir/artifacts/$commit" "$case_dir/live/public/css"
    printf 'manual-style\n' > "$case_dir/live/public/css/new.css"
    tar -czf "$case_dir/artifacts/$commit/frontend.tar.gz" -C "$case_dir/build" build
    sed -e "s|^app_dir=.*|app_dir=$case_dir/live|" \
        -e "s|^backup_root=.*|backup_root=$case_dir/backups|" \
        -e "s|^artifact=/home/u595702707/deploy-artifacts/|artifact=$case_dir/artifacts/|" \
        "$source_script" > "$case_dir/deploy.sh"
}

expect_failure() {
    if bash "$case_dir/deploy.sh" "$1" > "$case_dir/output" 2>&1; then
        echo "Expected deployment to fail: $case_dir" >&2
        exit 1
    fi
}

setup_case success
prepare_commit
bash "$case_dir/deploy.sh" "$commit" > "$case_dir/output" 2>&1
[[ "$(git -C "$case_dir/live" rev-parse HEAD)" == "$commit" ]]
[[ "$(cat "$case_dir/live/.env")" == keep-env ]]
[[ "$(cat "$case_dir/live/storage/app/public/photo")" == keep-upload ]]
[[ "$(cat "$case_dir/live/public/css/new.css")" == new-style ]]
[[ "$(cat "$case_dir/live/storage/app/deployed-commit")" == "$commit" ]]
[[ ! -f "$case_dir/live/.maintenance-test" ]]
backup=$(find "$case_dir/backups" -mindepth 1 -maxdepth 1 -type d | head -n 1)
[[ -s "$backup/database.sql" && -s "$backup/source.tar.gz" ]]
[[ "$(cat "$backup/untracked/public/css/new.css")" == manual-style ]]
if [[ "$(uname -s)" == Linux ]]; then
    [[ "$(stat -c %a "$case_dir/live/public/css/new.css")" == 644 ]]
    [[ "$(stat -c %a "$case_dir/live/public/build/manifest.json")" == 644 ]]
    [[ "$(stat -c %a "$backup")" == 700 ]]
fi
echo 'PASS: fast-forward, frontend, private backups, untracked collision, environment and uploads'

setup_case dirty
prepare_commit
printf 'server-edit\n' > "$case_dir/live/app/version"
expect_failure "$commit"
grep -q 'local edits' "$case_dir/output"
[[ ! -s "$TEST_COMMAND_LOG" ]]
[[ "$(cat "$case_dir/live/app/version")" == server-edit ]]
echo 'PASS: tracked server edits are preserved and block deployment before maintenance'

setup_case divergent
prepare_commit
git -C "$case_dir/live" commit --allow-empty -qm server-only
expect_failure "$commit"
grep -q 'fast-forward' "$case_dir/output"
[[ ! -s "$TEST_COMMAND_LOG" ]]
echo 'PASS: divergent server history is refused'

setup_case protected
(
    cd "$case_dir/author"
    printf 'do-not-deploy\n' > .env
    git add -f .env
    git commit -qm protected
    git push -q origin main
)
prepare_commit
expect_failure "$commit"
grep -q 'protected configuration' "$case_dir/output"
[[ ! -s "$TEST_COMMAND_LOG" ]]
[[ "$(cat "$case_dir/live/.env")" == keep-env ]]
echo 'PASS: incoming environment changes are refused'

setup_case unknown_migration
prepare_commit
mkdir -p "$case_dir/live/database/migrations"
printf '<?php // unknown migration\n' > "$case_dir/live/database/migrations/manual.php"
expect_failure "$commit"
grep -q 'Untracked migration needs review' "$case_dir/output"
[[ ! -s "$TEST_COMMAND_LOG" ]]
echo 'PASS: unknown server migrations are refused before maintenance'

setup_case existing_maintenance
prepare_commit
mkdir -p "$case_dir/live/storage/framework"
printf '{}\n' > "$case_dir/live/storage/framework/down"
expect_failure "$commit"
grep -q 'Existing maintenance mode' "$case_dir/output"
[[ -f "$case_dir/live/storage/framework/down" && ! -s "$TEST_COMMAND_LOG" ]]
echo 'PASS: existing maintenance mode is preserved'

setup_case migration_failure
prepare_commit
export FAIL_MIGRATION=true
expect_failure "$commit"
[[ -f "$case_dir/live/.maintenance-test" ]]
[[ ! -f "$case_dir/live/storage/app/deployed-commit" ]]
grep -q 'Maintenance mode remains enabled' "$case_dir/output"
echo 'PASS: migration failure retains maintenance mode and reports recovery information'

expect_failure invalid-sha
grep -q 'Invalid commit SHA' "$case_dir/output"
echo 'PASS: malformed commit SHA is refused'
