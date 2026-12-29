#!/usr/bin/env bash
# Installs WordPress and its PHPUnit test library for tests/bootstrap.php (CI).
#   bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]
set -euo pipefail
DB_NAME=${1:?db name}
DB_USER=${2:?db user}
DB_PASS=${3:?db password}
DB_HOST=${4:-localhost}
WP_VERSION=${5:-latest}
TMP=${TMPDIR:-/tmp}
WP_TESTS_DIR=${WP_TESTS_DIR:-$TMP/wordpress-tests-lib}
WP_CORE_DIR=${WP_CORE_DIR:-$TMP/wordpress}

if [ "$WP_VERSION" = latest ]; then
  # The answer is one line of JSON, newest offer first: take the first
  # "version", not (as a greedy .* would) the last, oldest one.
  WP_VERSION=$(curl -fsSL https://api.wordpress.org/core/version-check/1.7/ | grep -o '"version":"[^"]*"' | head -1 | cut -d'"' -f4)
fi
TAG="tags/$WP_VERSION"

mkdir -p "$WP_CORE_DIR"
curl -fsSL "https://wordpress.org/wordpress-$WP_VERSION.tar.gz" | tar -xz --strip-components=1 -C "$WP_CORE_DIR"

mkdir -p "$WP_TESTS_DIR"
svn export --quiet --force "https://develop.svn.wordpress.org/$TAG/tests/phpunit/includes/" "$WP_TESTS_DIR/includes"
svn export --quiet --force "https://develop.svn.wordpress.org/$TAG/tests/phpunit/data/" "$WP_TESTS_DIR/data"
curl -fsSL "https://develop.svn.wordpress.org/$TAG/wp-tests-config-sample.php" -o "$WP_TESTS_DIR/wp-tests-config.php"
sed -i "s:dirname( __FILE__ ) . '/src/':'$WP_CORE_DIR/':" "$WP_TESTS_DIR/wp-tests-config.php"
sed -i "s:__DIR__ . '/src/':'$WP_CORE_DIR/':" "$WP_TESTS_DIR/wp-tests-config.php"
sed -i "s/youremptytestdbnamehere/$DB_NAME/; s/yourusernamehere/$DB_USER/; s/yourpasswordhere/$DB_PASS/; s|localhost|$DB_HOST|" "$WP_TESTS_DIR/wp-tests-config.php"

mysqladmin create "$DB_NAME" --user="$DB_USER" --password="$DB_PASS" --host="$DB_HOST" --protocol=tcp || true
echo "WordPress $WP_VERSION and its tests in $WP_CORE_DIR, $WP_TESTS_DIR"
