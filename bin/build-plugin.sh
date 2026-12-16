#!/bin/sh
# Build the WordPress.org zip for JuanMa JWT Auth Pro.
# Installs production dependencies from composer.lock, then packages the
# plugin directory with .distignore (the same rules wp dist-archive reads).

set -eu

ROOT=$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)
PLUGIN_DIR="$ROOT/plugin/juanma-jwt-auth-pro"
SLUG=juanma-jwt-auth-pro
OUT="$ROOT/build/${SLUG}.zip"

if [ -L "$PLUGIN_DIR/vendor/wp-rest-auth/auth-toolkit" ]; then
	rm -f "$PLUGIN_DIR/vendor/wp-rest-auth/auth-toolkit"
	echo "Removed toolkit symlink"
fi

if [ ! -f "$PLUGIN_DIR/composer.lock" ]; then
	echo "Error: composer.lock is missing. Refusing to resolve floating versions." >&2
	exit 1
fi

echo "==> Installing production dependencies from composer.lock..."
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --working-dir="$PLUGIN_DIR"

# symfony/polyfill-uuid bootstrap85.php uses a PHP 8.5 constant attribute.
# WordPress.org lints every PHP file in the zip with an older PHP. Rewrite
# those constants to define() after Strauss, keeping the prefixed names.
echo "==> Rewriting polyfill-uuid bootstrap85.php for older PHP..."
php "$ROOT/bin/rewrite-uuid-bootstrap85.php" --dir "$PLUGIN_DIR/vendor-prefixed"

echo "==> Creating distribution archive..."
mkdir -p "$ROOT/build"
rm -f "$OUT"
php "$ROOT/bin/package-plugin.php" --dir "$PLUGIN_DIR" --slug "$SLUG" --out "$OUT"
echo "ZIP=$OUT"

echo "==> Linting PHP files in the zip..."
php "$ROOT/bin/lint-dist-zip.php" --zip "$OUT"
