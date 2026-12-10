#!/usr/bin/env bash
# Build a local release, following the NoticiasUP versioned ZIP/folder workflow.
# This script does not upload files or change the running WordPress installation.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_SLUG="noticiasup-seo-geo"
DIST_DIR="$PLUGIN_DIR/../../dist"

usage() {
  echo "Usage: $0 [--output-dir DIRECTORY]"
  echo "Build a versioned plugin ZIP and matching unpacked folder."
  echo "Default output: wp-content/dist (two directories above this plugin)."
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --output-dir)
      if [[ $# -lt 2 || -z "$2" ]]; then
        echo "Error: --output-dir requires a directory." >&2
        exit 1
      fi
      DIST_DIR="$2"
      shift 2
      ;;
    -h|--help) usage; exit 0 ;;
    *) echo "Error: unknown argument: $1" >&2; usage >&2; exit 1 ;;
  esac
done

for command in php zip unzip; do
  command -v "$command" >/dev/null || { echo "Error: $command is required." >&2; exit 1; }
done

VERSION="$(sed -nE 's/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([^[:space:]]+)[[:space:]]*$/\1/p' "$PLUGIN_DIR/$PLUGIN_SLUG.php")"
RUNTIME_VERSION="$(sed -nE "s/^define\( 'NUPSG_VERSION', '([^']+)' \);$/\1/p" "$PLUGIN_DIR/$PLUGIN_SLUG.php")"
STABLE_VERSION="$(sed -nE 's/^Stable tag:[[:space:]]*([^[:space:]]+)[[:space:]]*$/\1/p' "$PLUGIN_DIR/readme.txt")"
if [[ ! "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ || "$VERSION" != "$RUNTIME_VERSION" || "$VERSION" != "$STABLE_VERSION" ]]; then
  echo "Error: plugin header, NUPSG_VERSION and readme.txt must have the same x.y.z version." >&2
  exit 1
fi

# Explicit release manifest: tests, dist archives, local configuration, editor
# files and unrelated plugins can never accidentally enter the package.
RELEASE_FILES=(
  "$PLUGIN_SLUG.php" "readme.txt" "README.md" "LICENSE"
  "includes/admin.php" "includes/analysis.php" "includes/frontend.php"
  "includes/geo-analysis.php" "includes/importer.php" "includes/meta.php"
  "includes/openseo.php" "includes/settings.php" "includes/social.php"
  "includes/sitemaps.php" "includes/help.php" "includes/previews.php"
  "assets/admin.css" "assets/admin.js" "assets/previews.js"
  "languages/noticiasup-seo-geo.pot"
  "languages/noticiasup-seo-geo-pt_PT.po" "languages/noticiasup-seo-geo-pt_PT.mo"
  "languages/README.md" "docs/technical-guide.md"
)
for file in "${RELEASE_FILES[@]}"; do
  if [[ ! -f "$PLUGIN_DIR/$file" || -L "$PLUGIN_DIR/$file" ]]; then
    echo "Error: required release file is missing or is a symlink: $file" >&2
    exit 1
  fi
  if [[ "$file" == *.php ]]; then php -l "$PLUGIN_DIR/$file" >/dev/null; fi
done

mkdir -p "$DIST_DIR"
DIST_DIR="$(cd "$DIST_DIR" && pwd)"
RELEASE_NAME="$PLUGIN_SLUG-$VERSION"
ZIP_PATH="$DIST_DIR/$RELEASE_NAME.zip"
UNPACKED_PATH="$DIST_DIR/$RELEASE_NAME"
if [[ -L "$ZIP_PATH" || ( -e "$ZIP_PATH" && ! -f "$ZIP_PATH" ) || -L "$UNPACKED_PATH" || ( -e "$UNPACKED_PATH" && ! -d "$UNPACKED_PATH" ) ]]; then
  echo "Error: release destinations must be ordinary files/directories, not symlinks." >&2
  exit 1
fi

STAGE_DIR="$(mktemp -d "$DIST_DIR/.$PLUGIN_SLUG-build.XXXXXX")"
trap 'rm -rf -- "$STAGE_DIR"' EXIT
mkdir -p "$STAGE_DIR/package/$PLUGIN_SLUG"
for file in "${RELEASE_FILES[@]}"; do
  mkdir -p "$STAGE_DIR/package/$PLUGIN_SLUG/$(dirname "$file")"
  cp "$PLUGIN_DIR/$file" "$STAGE_DIR/package/$PLUGIN_SLUG/$file"
done

echo "Building $RELEASE_NAME.zip..."
(
  cd "$STAGE_DIR/package"
  zip -q -r "$STAGE_DIR/release.zip" "$PLUGIN_SLUG"
)
unzip -tq "$STAGE_DIR/release.zip" >/dev/null
mkdir "$STAGE_DIR/unpacked"
unzip -q "$STAGE_DIR/release.zip" -d "$STAGE_DIR/unpacked"

# Replace only this version's generated artifacts after the new ZIP passes.
# Extracting the folder from the ZIP ensures both have identical contents and
# prevents files removed from the plugin surviving in a previous folder build.
if [[ -d "$UNPACKED_PATH" ]]; then rm -rf -- "$UNPACKED_PATH"; fi
mv "$STAGE_DIR/unpacked" "$UNPACKED_PATH"
mv -f "$STAGE_DIR/release.zip" "$ZIP_PATH"

echo "Done → $ZIP_PATH ($(du -h "$ZIP_PATH" | cut -f1))"
echo "     → $UNPACKED_PATH/"
