#!/usr/bin/env bash
# Validate staged translation guards without editing files or the index.
set -euo pipefail

echo "[KKLPM pre-commit] Running l10n guard check..." >&2
repo_root="$(git rev-parse --show-toplevel)"
cd "$repo_root"
staged_list="$(mktemp)"
trap 'rm -f -- "$staged_list"' EXIT
git diff --cached --name-only --diff-filter=ACMR -z > "$staged_list"
failed=0
while IFS= read -r -d '' file; do
	case "$file" in
		languages/*.l10n.php) ;;
		*) continue ;;
	esac
	content="$(git show ":$file")"
	# Require a standalone conventional guard, not a comment mentioning ABSPATH.
	if grep -Eq "^[[:space:]]*defined[[:space:]]*\\([[:space:]]*['\"]ABSPATH['\"][[:space:]]*\\)[[:space:]]*\\|\\|[[:space:]]*(exit|die)[[:space:]]*(\\([[:space:]]*\\))?[[:space:]]*;" <<< "$content"; then
		continue
	else
		status=$?
		if [ "$status" -ne 1 ]; then
			echo "[KKLPM pre-commit] Could not validate translation guard; commit blocked." >&2
			exit 2
		fi
		printf '[KKLPM pre-commit] ABSPATH guard missing from staged file: %s\n' "$file" >&2
		failed=1
	fi
done < "$staged_list"
if [ "$failed" -ne 0 ]; then
	echo "Commit blocked. Add the ABSPATH guard explicitly, review the diff and stage the intended changes." >&2
	exit 1
fi
