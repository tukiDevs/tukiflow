#!/bin/bash
#
# Package a distributable .zip for TukiFlow.
# Run `npm run build` manually before running this script.
#
# Usage:  ./build-zip.sh
# Output: tukiflow-direct-checkout-woocommerce-{version}.zip in the plugin root.

set -euo pipefail

SOURCE_MAIN_FILE="tukiflow-direct-checkout-woocommerce.php"
RELEASE_SLUG="tukiflow-direct-checkout-woocommerce"
PLUGIN_DIR="$(cd "$(dirname "$0")" && pwd)"
DIST_DIR="$PLUGIN_DIR/.build-tmp"
STAGE_DIR="$DIST_DIR/$RELEASE_SLUG"

# Read version from the main plugin file header.
VERSION=$(grep -m1 "Version:" "$PLUGIN_DIR/$SOURCE_MAIN_FILE" | sed 's/.*Version:[[:space:]]*//' | tr -d '[:space:]')

if [ -z "$VERSION" ]; then
	echo "Error: Could not read version from $SOURCE_MAIN_FILE"
	exit 1
fi

ZIP_NAME="${RELEASE_SLUG}-${VERSION}.zip"
ZIP_PATH="$PLUGIN_DIR/$ZIP_NAME"

echo "==> Packaging $RELEASE_SLUG v$VERSION"

# Step 1: Clean previous dist.
rm -rf "$DIST_DIR"
mkdir -p "$STAGE_DIR"
rm -f "$ZIP_PATH"

# Step 2: Sync files, excluding everything in .distignore.
echo "==> Packaging files..."
rsync -a \
	--exclude-from="$PLUGIN_DIR/.distignore" \
	--exclude=".build-tmp/" \
	--exclude="*.zip" \
	"$PLUGIN_DIR/" "$STAGE_DIR/"

# Step 3: Create the zip.
echo "==> Creating $ZIP_NAME..."
cd "$DIST_DIR"
zip -rq "$ZIP_PATH" "$RELEASE_SLUG"

# Step 4: Clean up temp directory.
rm -rf "$DIST_DIR"

SIZE=$(du -h "$ZIP_PATH" | cut -f1 | xargs)
echo "==> Done! $ZIP_NAME ($SIZE)"
