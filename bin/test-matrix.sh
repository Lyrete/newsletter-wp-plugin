#!/usr/bin/env bash
#
# Run the PHPUnit suite against several WordPress versions, one after another.
#
# Usage:
#   bin/test-matrix.sh                          # every minor version from 6.4 to 7.1
#   bin/test-matrix.sh 6.9 7.1                  # only these versions
#   bin/test-matrix.sh 6.4 7.1 -- --filter Updater
#
# Each version runs through bin/test.sh with WP_VERSION set. Full output goes
# to tmp/test-matrix/<version>.log; a summary is printed at the end. Exits 1
# if any version failed.

set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || exit 1

DEFAULT_VERSIONS=(6.4 6.5 6.6 6.7 6.8 6.9 7.0 7.1)
LOG_DIR="tmp/test-matrix"

versions=()
while [[ $# -gt 0 && "$1" != "--" ]]; do
	versions+=("$1")
	shift
done
[[ "${1:-}" == "--" ]] && shift
[[ ${#versions[@]} -gt 0 ]] || versions=("${DEFAULT_VERSIONS[@]}")

mkdir -p "$LOG_DIR"

duration() {
	printf '%dm%02ds' $(($1 / 60)) $(($1 % 60))
}

results=()
failed=0

for version in "${versions[@]}"; do
	log="$LOG_DIR/$version.log"
	printf '%-5s … ' "$version"

	start=$SECONDS
	if WP_VERSION="$version" bin/test.sh "$@" >"$log" 2>&1; then
		status="passed"
	else
		status="FAILED"
		failed=1
	fi
	took="$(duration $((SECONDS - start)))"

	# PHPUnit's last line: "OK (103 tests, 275 assertions)" or "Tests: 103, Assertions: 270, Failures: 2."
	summary="$(grep -E '^(OK \(|Tests: )' "$log" | tail -n1)"
	[[ -n "$summary" ]] || summary="no PHPUnit summary, see the log"
	installed="$(sed -n 's/^Testing against WordPress //p' "$log" | tail -n1)"

	printf '%s  %s  (WordPress %s, %s)\n' "$status" "$summary" "${installed:-?}" "$took"
	results+=("$(printf '%-5s  %-8s  %-6s  %-8s  %s' "$version" "${installed:-?}" "$status" "$took" "$log")")
done

# Leave vendor/ on the latest WordPress for normal `make test` runs.
last="${versions[${#versions[@]}-1]}"
if [[ "$last" != "${DEFAULT_VERSIONS[${#DEFAULT_VERSIONS[@]}-1]}" ]]; then
	printf 'Restoring vendor/ to the latest WordPress … '
	if WP_VERSION=latest bin/test.sh --list-tests >"$LOG_DIR/restore.log" 2>&1; then
		echo "done"
	else
		echo "failed, see $LOG_DIR/restore.log"
	fi
fi

echo
printf '%-5s  %-8s  %-6s  %-8s  %s\n' "WP" "Version" "Result" "Time" "Log"
printf '%s\n' "${results[@]}"

if [[ $failed -ne 0 ]]; then
	echo
	echo "Some versions failed. Open their logs for the failing tests."
	exit 1
fi

highest="$(sed -n 's/^Testing against WordPress //p' "$LOG_DIR/$last.log" | tail -n1)"
echo
echo "All passed. Highest version tested: ${highest:-?} (use it for 'Tested up to' in readme.txt)."
grep -q "^Tested up to: ${highest}\$" readme.txt 2>/dev/null || echo "readme.txt currently says: $(grep '^Tested up to:' readme.txt)"
