#!/bin/sh
# publish.sh <message> <files…>: commits files to the proof branch, which holds nothing but results. For GitHub Actions.
set -e
message=$1
shift
git config user.name "github-actions[bot]"
git config user.email "41898282+github-actions[bot]@users.noreply.github.com"
folder=$(mktemp -d)
if git fetch --quiet --depth 1 origin proof; then
  git worktree add --quiet --detach "$folder" FETCH_HEAD
else
  git worktree add --quiet --detach "$folder" HEAD
  git -C "$folder" checkout --quiet --orphan first-proof
  git -C "$folder" rm -r --quiet --force .
fi
cp "$@" "$folder/"
git -C "$folder" add .
git -C "$folder" diff --cached --quiet || git -C "$folder" commit --quiet -m "$message"
git -C "$folder" push --quiet origin HEAD:refs/heads/proof
