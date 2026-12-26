#!/usr/bin/env bash
# Reads the checks GitHub ran on the three commits of docs/final-validation/baseline.json into docs/final-validation/ci.json.
# Needs `gh`, signed in to read the three repositories. It reads only.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../../docs/final-validation"

jq -r '.repositories[] | "\(.name) \(.sha)"' baseline.json | while read -r name sha; do
    gh api --paginate "repos/fullstackfull/$name/commits/$sha/check-runs?per_page=100" \
        --jq ".check_runs[] | {repository: \"$name\", sha: \"$sha\", name, status, conclusion}"
done | jq -s --arg read_at "$(date -u +%Y-%m-%dT%H:%MZ)" '{read_at: $read_at, checks: (group_by([.repository, .name]) | map(last))}' > ci.json.new
mv ci.json.new ci.json
jq -r '.checks | group_by([.repository, .conclusion // .status])[] | "\(.[0].repository) \(.[0].conclusion // .[0].status): \(length)"' ci.json
