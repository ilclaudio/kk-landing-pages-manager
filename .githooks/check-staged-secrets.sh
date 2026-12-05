#!/usr/bin/env bash
#
# Blocks the commit when the staged changes contain high-signal secret patterns (private keys,
# cloud and GitHub tokens, credentials in URLs, hard-coded passwords). Called by .githooks/pre-commit;
# it can also be run by hand against the staged changes.
#
# With --stdin, scan synthetic input without accessing a Git repository.
set -euo pipefail

echo "[KKLPM pre-commit] Running secret scan..." >&2

if [ "${1:-}" = "--stdin" ] && [ "$#" -eq 1 ]; then
	added_lines="$(cat)"
elif [ "$#" -eq 0 ]; then
	# An unborn HEAD works too; Git errors block instead of bypassing the scan.
	diff_output="$(git diff --cached --unified=0 --no-color --no-ext-diff --diff-filter=ACMRTUXB)"
	added_lines="$(printf '%s\n' "$diff_output" | awk '/^\+\+\+ / { next } /^\+/ { sub(/^\+/, ""); print }')"
else
	echo "Usage: check-staged-secrets.sh [--stdin]" >&2
	exit 2
fi

if [ -z "$added_lines" ]; then
	exit 0
fi

# High-signal patterns only, to keep false positives low. Every quote class holds both quotes: `q`
# is a single quote, because `grep -E` has no `\x27` escape.
q="'"
patterns=(
	'-----BEGIN (RSA |EC |DSA |OPENSSH |PGP )?PRIVATE KEY-----'
	'(AKIA|ASIA)[A-Z0-9]{16}'
	'gh[pousr]_[A-Za-z0-9]{36,255}'
	'github_pat_[A-Za-z0-9_]{20,}'
	'xox[baprs]-[A-Za-z0-9-]{10,}'
	'sk-[A-Za-z0-9]{20,}'
	'sk-ant-[A-Za-z0-9_-]{20,}'
	'[A-Za-z][A-Za-z0-9+.-]*://[^[:space:]]+:[^[:space:]]+@[^[:space:]]+'
	'Authorization:[[:space:]]*Basic[[:space:]]+[A-Za-z0-9+/=]{12,}'
	# Assignments and array items: `$password = '…'`, `"api_key": "…"`, `'secret' => '…'`.
	"(api[_-]?key|client[_-]?secret|access[_-]?token|refresh[_-]?token|password|passwd|pwd|secret)[\"${q}]?[[:space:]]*(=>|[:=])[[:space:]]*[\"${q}][^\"${q}]{8,}[\"${q}]"
	# WordPress constants: `define( 'DB_PASSWORD', '…' )`, `define( 'AUTH_KEY', '…' )`.
	"define[[:space:]]*\\([[:space:]]*[\"${q}][A-Z0-9_]*(PASSWORD|SECRET|_KEY|SALT|TOKEN)[\"${q}][[:space:]]*,[[:space:]]*[\"${q}][^\"${q}]{8,}[\"${q}]"
)

# WordPress Application Passwords: six groups of four letters or digits. Checked apart, case
# sensitive, and only when the match has an uppercase letter and a digit, so that six short words
# of a sentence do not match.
app_pass_shape='(^|[^A-Za-z0-9])[A-Za-z0-9]{4}( [A-Za-z0-9]{4}){5}([^A-Za-z0-9]|$)'

found=0

# Prints only the line numbers of the matches, never the matching values.
report() {
	if [ "$found" -eq 0 ]; then
		echo "[KKLPM pre-commit] Potential secret detected in staged changes (line numbers refer to the added lines):" >&2
		found=1
	fi
	printf '%s\n' "$1" | sed 's/^/  added line /' >&2
}

for pattern in "${patterns[@]}"; do
	if line_numbers="$(grep -E -i -n -e "$pattern" <<< "$added_lines" | cut -d: -f1)"; then
		report "$line_numbers"
	else
		status=$?
		if [ "$status" -ne 1 ]; then
			echo "Secret scan failed; commit blocked." >&2
			exit 2
		fi
	fi
done

if line_numbers="$(grep -E -n -o -e "$app_pass_shape" <<< "$added_lines" |
	awk '/:.*[A-Z]/ && /:.*[0-9]/ { sub(/:.*/, ""); print }')"; then
	if [ -n "$line_numbers" ]; then
		report "$line_numbers"
	fi
else
	status=$?
	if [ "$status" -ne 1 ]; then
		echo "Secret scan failed; commit blocked." >&2
		exit 2
	fi
fi

if [ "$found" -eq 1 ]; then
	echo >&2
	echo "Commit blocked. Remove the secret from the staged changes." >&2
	echo "Report suspected false positives with redacted evidence; do not broadly disable the scanner." >&2
	exit 1
fi

exit 0
