#!/usr/bin/env bash
#
# Bump the plugin version everywhere it is written.
#
# Usage:
#   bin/bump-version.sh                 # asks: 1) major 2) minor 3) patch, or type a version
#   bin/bump-version.sh patch           # also: major, minor, or an exact version like 1.2.3
#   bin/bump-version.sh --yes patch     # no confirmation prompt (used by the Release workflow)
#   bin/bump-version.sh --print-next minor   # print the resulting version, change nothing
#
# Updates the plugin header Version and NLWP_VERSION (newsletter-wp-plugin.php),
# the Stable tag (readme.txt) and Project-Id-Version (languages/*.pot).

set -euo pipefail

cd "$(dirname "$0")/.."

PLUGIN_FILE="newsletter-wp-plugin.php"
README_FILE="readme.txt"
POT_FILE="languages/newsletter-wp-plugin.pot"
SEMVER='^[0-9]+\.[0-9]+\.[0-9]+$'

assume_yes=0
print_only=0
while [[ $# -gt 0 ]]; do
	case "$1" in
		-y | --yes) assume_yes=1 ;;
		--print-next) print_only=1 ;;
		-*) echo "Error: unknown option '$1'." >&2; exit 1 ;;
		*) break ;;
	esac
	shift
done

die() {
	echo "Error: $*" >&2
	exit 1
}

current="$(sed -nE "s/^define\( 'NLWP_VERSION', '([^']+)' \);$/\1/p" "$PLUGIN_FILE")"
[[ "$current" =~ $SEMVER ]] || die "could not read NLWP_VERSION as X.Y.Z from $PLUGIN_FILE (got '$current')."

header="$(sed -nE 's/^ \* Version: *(.+)$/\1/p' "$PLUGIN_FILE")"
stable="$(sed -nE 's/^Stable tag: *(.+)$/\1/p' "$README_FILE")"
pot="$(sed -nE 's/^"Project-Id-Version: Newsletter Publisher ([^\\]+)\\n"$/\1/p' "$POT_FILE")"
for pair in "plugin header Version:$header" "readme Stable tag:$stable" "pot Project-Id-Version:$pot"; do
	if [[ "${pair##*:}" != "$current" ]]; then
		echo "Warning: ${pair%:*} is '${pair##*:}', NLWP_VERSION is '$current'. Both will be set to the new version." >&2
	fi
done

IFS=. read -r major minor patch <<<"$current"
next_major="$((major + 1)).0.0"
next_minor="$major.$((minor + 1)).0"
next_patch="$major.$minor.$((patch + 1))"

# Turn a choice (1-3, major/minor/patch or X.Y.Z) into a version, or nothing.
resolve() {
	case "$1" in
		1 | major) echo "$next_major" ;;
		2 | minor) echo "$next_minor" ;;
		3 | patch) echo "$next_patch" ;;
		*) [[ "$1" =~ $SEMVER ]] && echo "$1" ;;
	esac
	return 0
}

if [[ $# -gt 0 ]]; then
	new="$(resolve "$1")"
	[[ -n "$new" ]] || die "'$1' is not major, minor, patch or a version like 1.2.3."
else
	echo "Current version: $current"
	echo "  1) major  $next_major"
	echo "  2) minor  $next_minor"
	echo "  3) patch  $next_patch"
	while true; do
		read -r -p "Choose 1-3 or type a version: " choice || die "no input."
		new="$(resolve "$choice")"
		[[ -n "$new" ]] && break
		echo "Enter 1, 2, 3 or a version like 1.2.3."
	done
fi

[[ "$new" != "$current" ]] || die "the version is already $current."

if [[ $print_only -eq 1 ]]; then
	echo "$new"
	exit 0
fi

if [[ $assume_yes -eq 0 ]]; then
	read -r -p "Bump $current → $new? [y/N] " answer || answer=""
	[[ "$answer" =~ ^[Yy]$ ]] || {
		echo "Nothing changed."
		exit 0
	}
fi

sed -i -E \
	-e "s/^define\( 'NLWP_VERSION', '[^']+' \);$/define( 'NLWP_VERSION', '$new' );/" \
	-e "s/^( \* Version: *).+$/\1$new/" \
	"$PLUGIN_FILE"
sed -i -E "s/^(Stable tag: *).+$/\1$new/" "$README_FILE"
sed -i -E "s/^(\"Project-Id-Version: Newsletter Publisher )[^\\\\]+(\\\\n\")$/\1$new\2/" "$POT_FILE"

check() {
	grep -qF -- "$2" "$1" || die "$1 was not updated (expected: $2)."
}
check "$PLUGIN_FILE" "define( 'NLWP_VERSION', '$new' );"
check "$PLUGIN_FILE" " * Version: $new"
check "$README_FILE" "Stable tag: $new"
check "$POT_FILE" "\"Project-Id-Version: Newsletter Publisher $new\\n\""

echo "Version set to $new in $PLUGIN_FILE, $README_FILE and $POT_FILE."
if ! grep -qxF "= $new =" "$README_FILE"; then
	echo "Reminder: add a '= $new =' section to the changelog in $README_FILE."
fi
echo "Next: commit, then tag the commit with: git tag v$new"
