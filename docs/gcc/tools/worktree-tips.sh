#!/usr/bin/env bash
#
# Does every parallel track's work exist in the branch the coordinator is about to test, merge or reset onto?
#
# Written after the coordinator of round 4 reset a track's worktree onto the merged tip WHILE THAT TRACK WAS STILL
# WORKING, which silently discarded six commits it had made since the merge. The track recovered them only because
# `count.php` disagreed with a figure it had printed twenty minutes earlier.
#
# **The reason this needs a script and not care.** `git status` says CLEAN in exactly this situation: a clean tree at
# a branch's new position is byte-identical to a clean tree at its old one. `git diff` says nothing either. Neither
# the status nor the diff can show a commit that is no longer reachable, so there is no signal to notice -- the loss
# is only visible by asking git whether a SHA is still an ancestor of anything, which is what this does.
#
# Usage:
#   docs/gcc/tools/worktree-tips.sh [target]          # default target: gcc/development
#
# For every worktree of this repository it prints whether that worktree's HEAD is already contained in the target,
# and how many commits it holds that the target does not. It exits non-zero when any worktree holds work the target
# does not, which is the state in which a `reset --hard` destroys something and a merge is still owed.
#
# Run it BEFORE resetting a worktree, BEFORE merging a round, and AFTER merging, against each SHA a track reported.

set -u

cd "$(dirname "$0")/../../.." || exit 2

target="${1:-gcc/development}"

git rev-parse --verify --quiet "$target" >/dev/null || { echo "no such ref: $target" >&2; exit 2; }

printf '%-28s %-12s %-10s %s\n' 'worktree' 'head' 'contained' 'commits the target does not have'
printf '%s\n' '-------------------------------------------------------------------------------'

owed=0

# `git worktree list --porcelain` is the only listing that gives the path and the HEAD together and does not
# depend on the branch still pointing where the worktree does.
path=''
while IFS= read -r line; do
    case "$line" in
        worktree\ *) path="${line#worktree }" ;;
        HEAD\ *)
            head="${line#HEAD }"
            [ -n "$path" ] || continue

            # The main checkout is the target's own home; comparing it with itself proves nothing.
            if [ "$(git -C "$path" rev-parse --show-toplevel 2>/dev/null)" = "$(git rev-parse --show-toplevel)" ]; then
                path=''; continue
            fi

            if git merge-base --is-ancestor "$head" "$target" 2>/dev/null; then
                contained=yes
                ahead=0
            else
                contained=NO
                ahead=$(git rev-list --count "$target..$head" 2>/dev/null || echo '?')
                owed=$((owed + 1))
            fi

            printf '%-28s %-12s %-10s %s\n' "$(basename "$path")" "${head:0:10}" "$contained" "$ahead"

            if [ "$contained" = NO ] && [ "$ahead" != 0 ] && [ "$ahead" != '?' ]; then
                git log --oneline "$target..$head" 2>/dev/null | sed 's/^/        /'
            fi
            path=''
            ;;
    esac
done < <(git worktree list --porcelain)

echo
if [ "$owed" -eq 0 ]; then
    echo "every worktree's HEAD is contained in $target: a reset destroys nothing and no merge is owed."
else
    echo "$owed worktree(s) hold commits $target does not. Merge them before you reset them, and never reset a"
    echo "worktree whose track has not handed back -- git will not tell you afterwards that anything went."
fi

exit "$owed"
