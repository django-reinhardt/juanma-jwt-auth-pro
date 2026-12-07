#!/bin/sh
# Build plugin distribution archive for WordPress.org using WP-CLI dist-archive

set -e

echo "==> Removing symlink if it exists..."
if [ -L "vendor/wp-rest-auth/auth-toolkit" ]; then
    rm -f vendor/wp-rest-auth/auth-toolkit
    echo "Symlink removed"
fi

echo "==> Installing production dependencies from composer.lock..."
if [ ! -f composer.lock ]; then
    echo "Error: composer.lock is missing. Refusing to resolve floating versions."
    exit 1
fi
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

echo "==> Checking for zip utility..."
if ! command -v zip > /dev/null 2>&1; then
    echo "Error: zip utility is not installed."
    echo "Please install it first by running:"
    echo "  docker exec -u root \$(docker ps -qf 'name=tests-cli') apk add --no-cache zip"
    exit 1
fi

echo "==> Installing WP-CLI dist-archive command..."
cd /tmp && wp package install wp-cli/dist-archive-command:@stable 2>/dev/null || true

echo "==> Creating distribution archive..."
cd /var/www/html/wp-content/plugins/juanma-jwt-auth-pro

# Extract version from main plugin file
VERSION=$(grep -E "^\s*\*\s*Version:" juanma-jwt-auth-pro.php | sed -E 's/.*Version:\s*([0-9.]+).*/\1/')
if [ -z "$VERSION" ]; then
    VERSION="${1:-1.0.0}"
fi

# Convert dots to hyphens for filename
VERSION_HYPHENATED=$(echo "$VERSION" | tr '.' '-')
OUTPUT_FILE="build/juanma-jwt-auth-pro-${VERSION_HYPHENATED}.zip"

# Create build directory and remove old archive
mkdir -p build
rm -f "${OUTPUT_FILE}"

wp dist-archive . "${OUTPUT_FILE}" --skip-plugins

echo "==> Build complete: ${OUTPUT_FILE}"
ls -lh "${OUTPUT_FILE}"
