#!/usr/bin/env bash
#
# Print the changelog entries for one version from readme.txt.
#
# Usage:
#   bin/changelog.sh 0.3.1 [readme.txt]
#
# Prints the lines under "= 0.3.1 =" in the == Changelog == section, up to the
# next version or section heading. Exits with 1 if there is no such entry.

set -euo pipefail

version="${1:?Usage: bin/changelog.sh VERSION [readme.txt]}"
readme="${2:-$(dirname "$0")/../readme.txt}"

notes="$(awk -v heading="= $version =" '
	/^== / { in_log = ($0 == "== Changelog ==") ; if (found) exit ; next }
	in_log && /^= .* =$/ { if (found) exit ; found = ($0 == heading) ; next }
	found { print }
' "$readme" | sed -e '/./,$!d')"

# Drop trailing blank lines.
notes="$(printf '%s\n' "$notes" | sed -e ':a' -e '/^\n*$/{$d;N;ba' -e '}')"

if [[ -z "${notes//[[:space:]]/}" ]]; then
	echo "No changelog entry for $version in $readme (expected a '= $version =' section under == Changelog ==)." >&2
	exit 1
fi

printf '%s\n' "$notes"
