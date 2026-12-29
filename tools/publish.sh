#!/usr/bin/env bash
# Makes the commit for the nl branch: upstream's files with the Dutch texts in them.
# Usage: tools/publish.sh <upstream-clone> <translated-dir>   (run in a clone of the fork; prints the commit, or nothing when nothing changed)
#
# The commit's parent is the previous nl commit, so servers only ever move forward. It carries no upstream
# history and no .github folder: the workflow's own token may not push workflow files.
set -euo pipefail
upstream=$(realpath "$1"); dir=$(realpath "$2")
version=$(sed -n 's/^DEFINE("APP_VERSION", "\(.*\)");/\1/p' "$dir/includes/app_version.php")
source=$(git -C "$upstream" rev-parse --short=8 HEAD)
[ -n "$version" ] || { echo "No version in includes/app_version.php" >&2; exit 1; }

export GIT_INDEX_FILE; GIT_INDEX_FILE=$(mktemp -u)
trap 'rm -f "$GIT_INDEX_FILE"' EXIT
rm -rf "$dir/.github"
git --git-dir="$(git rev-parse --absolute-git-dir)" --work-tree="$dir" -C "$dir" add -A -f .
tree=$(git write-tree)
parent=$(git rev-parse -q --verify refs/remotes/origin/nl || true)
if [ -n "$parent" ] && [ "$(git rev-parse "$parent^{tree}")" = "$tree" ]; then exit 0; fi
git commit-tree "$tree" ${parent:+-p "$parent"} -m "ITFlow $version in het Nederlands" -m "ITFlow: https://github.com/itflow-org/itflow/commit/$(git -C "$upstream" rev-parse HEAD) ($source)
Vertaling: $(git rev-parse --short=8 HEAD)"
