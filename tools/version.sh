#!/bin/bash
# Run by .github/workflows/deploy.yml. Prints the version that the app shows under
# "More": the number of the pull request merged last, and the time of the deploy in UTC,
# for example "52 2026-12-28T16:42:10Z". Without a pull request, the short commit id.
set -euo pipefail
number=$(git log --first-parent --format=%s \
  | sed -nE -e 's/^Merge pull request #([0-9]+) .*/\1/p' -e 's/.*\(#([0-9]+)\)$/\1/p' | awk 'NR == 1')
echo "${number:-$(git rev-parse --short HEAD)} $(date -u +%Y-%m-%dT%H:%M:%SZ)"
