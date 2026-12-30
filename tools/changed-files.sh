#!/bin/bash
# Run by .github/workflows/deploy.yml: changed-files.sh <revision on the server> [folder...]
#
# Prints lftp commands that upload every file changed since that revision, for
# tools/deploy.lftp. The list comes from git: size and date, which lftp compares,
# miss a change that keeps the size when the server's clock or date is off.
# With an unknown revision all files are listed. Without folders, all five.
set -euo pipefail
revision="${1:-}"
shift || true
dirs=("$@")
[ ${#dirs[@]} -gt 0 ] || dirs=(public cron src migrations data)

if [[ "$revision" =~ ^[0-9a-f]{40}$ ]] && git cat-file -e "$revision^{commit}" 2>/dev/null; then
  list=(git diff -z --name-only --no-renames --diff-filter=d "$revision" HEAD -- "${dirs[@]}")
else
  list=(git ls-files -z "${dirs[@]}")
fi
"${list[@]}" | while IFS= read -r -d '' file; do
  printf 'put "build/%s" -o "%s"\n' "$file" "$file"
done
