#!/usr/bin/env bash
# Check staged PHP content, including partially staged files, without changing it.
set -euo pipefail

repo_root="$(git rev-parse --show-toplevel)"
cd "$repo_root"
staged_list="$(mktemp)"
trap 'rm -f -- "$staged_list"' EXIT
git diff --cached --name-only --diff-filter=ACMR -z > "$staged_list"
failed=0
while IFS= read -r -d '' file; do
	case "$file" in
		*.php) ;;
		*) continue ;;
	esac
	if ! command -v php >/dev/null 2>&1; then
		echo "[KKLPM pre-commit] PHP CLI is unavailable; commit blocked." >&2
		exit 1
	fi
	if ! git show ":$file" | php -l; then
		printf '[KKLPM pre-commit] PHP syntax check failed for staged file: %s\n' "$file" >&2
		failed=1
	fi
done < "$staged_list"
if [ "$failed" -ne 0 ]; then
	echo "Commit blocked. Fix PHP syntax and stage the intended changes." >&2
	exit 1
fi
