#!/usr/bin/env bash
#
# Run the PHPUnit suite in Docker against a throwaway test database.
#
# Usage:
#   bin/test.sh                      # latest WordPress
#   bin/test.sh --filter EmailRenderer
#   WP_VERSION=6.4 bin/test.sh       # test against a specific WordPress version

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

export NLWP_UID="${NLWP_UID:-$(id -u)}"
export NLWP_GID="${NLWP_GID:-$(id -g)}"
WP_VERSION="${WP_VERSION:-latest}"

if [ "$WP_VERSION" = "latest" ]; then
	WP_CONSTRAINT="*"
else
	WP_CONSTRAINT="${WP_VERSION}.*"
fi

cleanup() {
	docker compose --profile test rm -sf test-db >/dev/null 2>&1 || true
}
trap cleanup EXIT

docker compose --profile test run --rm --build \
	-e WP_CONSTRAINT="$WP_CONSTRAINT" \
	-e COMPOSER_CACHE_DIR=/app/tmp/composer-cache \
	phpunit sh -c '
		set -e
		# Pin WordPress for this run only; composer.json is restored afterwards.
		cp composer.json /tmp/composer.json.orig
		trap "cp /tmp/composer.json.orig composer.json" EXIT
		composer require --dev --no-update --no-interaction --quiet \
			"johnpbloch/wordpress-core:$WP_CONSTRAINT" "wp-phpunit/wp-phpunit:$WP_CONSTRAINT"
		composer update --no-interaction --no-progress --quiet
		php -r '"'"'include "vendor/johnpbloch/wordpress-core/wp-includes/version.php"; echo "Testing against WordPress $wp_version\n";'"'"'
		vendor/bin/phpunit "$@"
	' phpunit "$@"
