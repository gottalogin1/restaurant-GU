#!/usr/bin/env bash
# Updates the live site in one step: the server's `make update` (docs/deployment.md §3).
# Run it on the server itself, as root or as the user that owns this folder:
#
#   bash /home/eatguam/restaurant-gu/bin/update-live.sh
#
# Steps:
#   1. git pull the latest main into this folder and list the new commits.
#   2. bin/deploy.sh production, when the newest commit is not live yet: backup, copy the
#      plugin and theme, upgrade tables, flush caches, preflight, smoke test.
#   3. bin/update-plugins.sh: updates the other plugins from wordpress.org (not WooCommerce).
#
# Needs deploy/production.env with DEPLOY_SSH=local (copy deploy/example.env).

set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SELF="$ROOT/bin/update-live.sh"
OWNER="$(stat -c %U "$ROOT")"

# git and WP-CLI must run as the user that owns the code and the site: WP-CLI refuses root,
# and git refuses a folder that another user owns.
if [ "$(id -u)" -eq 0 ]; then
	if [ "$OWNER" = root ]; then
		echo "$ROOT belongs to root. Run this as the site user that owns the WordPress files."
		exit 1
	fi
	exec runuser -l "$OWNER" -c "bash $(printf %q "$SELF")"
fi

cd "$ROOT"
ENV_FILE="$ROOT/deploy/production.env"
if [ ! -f "$ENV_FILE" ]; then
	echo "No $ENV_FILE. Copy deploy/example.env to it and fill it in (docs/deployment.md §1)."
	exit 1
fi
# shellcheck disable=SC1090
. "$ENV_FILE"
if [ "${DEPLOY_SSH:-}" != local ]; then
	echo "Run this on the server itself (DEPLOY_SSH=local in $ENV_FILE)."
	echo "From another computer, use bin/deploy.sh production."
	exit 1
fi
: "${DEPLOY_PATH:?Set DEPLOY_PATH in $ENV_FILE}"
DEPLOY_BACKUP_DIR="${DEPLOY_BACKUP_DIR:-$DEPLOY_PATH/../deploy-backups}"

printf '\n==> Getting the latest code\n'
script_before="$(git hash-object "$SELF")"
# Set when the previous version of this script started this one, so the list of new commits
# still starts from where the folder was.
head_before="${UPDATE_LIVE_FROM:-$(git rev-parse HEAD)}"
git switch -q main
git pull -q --ff-only origin main
if [ "$(git hash-object "$SELF")" != "$script_before" ]; then
	# This script itself changed: start the new version (its pull finds nothing new).
	UPDATE_LIVE_FROM="$head_before" exec bash "$SELF"
fi
if [ "$(git rev-parse HEAD)" = "$head_before" ]; then
	echo "No new commits."
else
	git log --oneline --first-parent "$head_before..HEAD"
fi

# Written only after a deploy that finished, so a stopped deploy is tried again next time.
LIVE_FILE="$DEPLOY_BACKUP_DIR/live-commit"
if [ "$(cat "$LIVE_FILE" 2>/dev/null || true)" = "$(git rev-parse HEAD)" ]; then
	printf '\n==> The site already runs commit %s, so there is nothing to deploy\n' "$(git rev-parse --short HEAD)"
elif bin/deploy.sh production; then
	git rev-parse HEAD > "$LIVE_FILE"
else
	echo
	echo "The deploy stopped, so the other plugins were not updated. Read the error above."
	exit 1
fi

printf '\n==> Other plugins\n'
cd "$DEPLOY_PATH"
sh "$ROOT/bin/update-plugins.sh"

printf '\n==> Update finished\n'
