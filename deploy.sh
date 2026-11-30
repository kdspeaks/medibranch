#!/usr/bin/env bash
#
# In-place deploy for a CloudPanel site. Run it on the server from the app root:
#
#   bash deploy.sh
#
# GitHub Actions runs it over SSH after CI passes on master (see DEPLOY.md).
# Set PHP_BIN when the site's PHP version is not the server default, e.g.
#   PHP_BIN=php8.3 bash deploy.sh
#
set -euo pipefail

PHP_BIN="${PHP_BIN:-php}"
BRANCH="${DEPLOY_BRANCH:-master}"

artisan() { "$PHP_BIN" artisan "$@"; }

main() {
    cd "$(dirname "$0")"

    if [ ! -f .env ]; then
        echo "Missing .env. Copy .env.example, fill it in and run '$PHP_BIN artisan key:generate' first." >&2
        exit 1
    fi

    local composer_bin
    composer_bin="$(command -v composer)"

    echo "==> Deploying $BRANCH ($(git rev-parse --short HEAD) -> origin/$BRANCH)"

    artisan down --retry=15 --refresh=15 || true
    trap 'echo "!! Deploy failed. The site stays in maintenance mode. Fix the problem, then run: bash deploy.sh (or $PHP_BIN artisan up)" >&2' ERR

    git fetch --prune origin "$BRANCH"
    git checkout -q "$BRANCH"
    git merge --ff-only "origin/$BRANCH"

    "$PHP_BIN" "$composer_bin" install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader

    artisan migrate --force
    artisan db:seed --class=RolesAndPermissionsSeeder --force

    [ -L public/storage ] || artisan storage:link

    artisan optimize:clear
    artisan optimize

    artisan up
    trap - ERR

    echo "==> Live at $(git rev-parse --short HEAD)"
}

# main is called on the last line, so bash parses the whole file first and
# git can safely replace this script during the merge step.
main "$@"
