#!/usr/bin/env bash
# Tags a merged release pull request and publishes its GitHub release.
#
#   scripts/release-tag.sh [--dry-run] <version> <pull request number>
#
# Run it after the merge of "task: release <version>". It changes nothing
# unless all of these hold:
#   - origin pushes to the GitHub repository it fetches from;
#   - the pull request is merged and titled "task: release <version>";
#   - its merge commit is on origin/main, its CHANGELOG.md has the heading
#     "## [<version>] - <date>" and its skill carries sdk_version <version>;
#   - no release <version> exists yet, and a tag <version>, if one exists,
#     is annotated and on the merge commit (left by a run that stopped);
#   - release-notes-<version>.md is in the repository root.
# Then it creates an annotated tag on the merge commit unless it exists, pushes
# it unless origin has it, and creates the release with --verify-tag, so gh
# never creates a tag of its own ("gh release create --target main" would tag
# whatever main is at that moment, merged or not, and without a message).
# --dry-run runs every check and prints the commands instead of running them.

set -euo pipefail

usage='usage: scripts/release-tag.sh [--dry-run] <version> <pull request number>'
dry_run=false
if [[ "${1:-}" == "--dry-run" ]]; then
  dry_run=true
  shift
fi
version="${1:?$usage}"
pr="${2:?$usage}"

fail() {
  echo "release-tag: $*" >&2
  exit 1
}

run() {
  if $dry_run; then
    printf '+'
    printf ' %q' "$@"
    printf '\n'
  else
    "$@"
  fi
}

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || fail "the version must be MAJOR.MINOR.PATCH, not '$version'"
[[ "$pr" =~ ^[0-9]+$ ]] || fail "the pull request must be a number, not '$pr'"

# Prints owner/name of a GitHub URL, or nothing for anything else:
# "owner/name.git" alone is a local path to git. Accepted are HTTPS, with or
# without credentials, SSH to github.com, and SSH to ssh.github.com on port
# 443, which GitHub offers where port 22 is blocked. Credentials may hold only
# the characters RFC 3986 allows before the "@": git ends them at "/", "?" or
# "#" and would contact the host written before that.
github_repo() {
  local userinfo="[A-Za-z0-9._~%!\$&'()*+,;=:-]+"
  local rest name
  rest="$(sed -E -n "s#^(https://(${userinfo}@)?github\.com/|git@github\.com:|ssh://git@github\.com/|ssh://git@ssh\.github\.com:443/)##p" <<<"$1")"
  name="${rest%.git}"
  if [[ "$name" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]]; then
    printf '%s\n' "$name"
  fi
}

# The URL for messages: the user part of a scheme://user@host URL may hold a
# token and is masked up to the last "@" before the path, whatever the scheme
# and its case; only the "git" user of SSH URLs stays readable.
printable_url() {
  local scheme authority rest
  if [[ "$1" =~ ^([A-Za-z][A-Za-z0-9+.-]*://)([^/?#]*)(.*)$ ]]; then
    scheme="${BASH_REMATCH[1]}"
    authority="${BASH_REMATCH[2]}"
    rest="${BASH_REMATCH[3]}"
    if [[ "$authority" == *@* ]] \
      && ! [[ "$(lowercase "$scheme")" == ssh:// && "${authority%@*}" == git ]]; then
      authority="***@${authority##*@}"
    fi
    printf '%s%s%s\n' "$scheme" "$authority" "$rest"
  else
    printf '%s\n' "$1"
  fi
}

lowercase() {
  tr '[:upper:]' '[:lower:]' <<<"$1"
}

cd "$(git rev-parse --show-toplevel)"
# gh works on the repository origin points at, not on its own default, so
# the checks, the tag push and the release all go to the same repository.
origin_url="$(git remote get-url origin)"
repo="$(github_repo "$origin_url")"
[[ -n "$repo" ]] || fail "origin ($(printable_url "$origin_url")) is not a GitHub repository"
# git pushes to every push URL of origin, remote.origin.pushurl and
# url.<base>.pushInsteadOf included. A tag pushed anywhere else than the
# repository checked here never reaches the release.
push_urls="$(git remote get-url --push --all origin)"
while IFS= read -r push_url; do
  [[ "$(lowercase "$(github_repo "$push_url")")" == "$(lowercase "$repo")" ]] \
    || fail "origin pushes to $(printable_url "$push_url"), not to $repo, which it fetches from"
done <<<"$push_urls"
notes="release-notes-${version}.md"
[[ -f "$notes" ]] || fail "$notes is missing; the release skill writes it"

IFS=$'\t' read -r state sha title < <(
  gh pr view "$pr" --repo "$repo" --json state,mergeCommit,title \
    --jq '[.state, (.mergeCommit.oid // "-"), .title] | join("\t")'
)
[[ "$state" == "MERGED" ]] || fail "#$pr is $state, not merged; tag after the merge"
[[ "$title" == "task: release $version" ]] || fail "#$pr is titled '$title', not 'task: release $version'"

git fetch --quiet origin '+refs/heads/main:refs/remotes/origin/main'
git merge-base --is-ancestor "$sha" origin/main || fail "the merge commit $sha of #$pr is not on origin/main"

version_pattern="${version//./\\.}"
# Read each file whole before grep: with pipefail, grep -q closing the pipe
# early would fail the check on a match.
changelog="$(git show "$sha:CHANGELOG.md")"
skill="$(git show "$sha:skills/xrpl-php/SKILL.md")"
grep -qE "^## \[${version_pattern}\] - [0-9]{4}-[0-9]{2}-[0-9]{2}$" <<<"$changelog" \
  || fail "CHANGELOG.md at $sha has no heading '## [$version] - <date>'"
grep -qE "^  sdk_version: \"${version_pattern}\"$" <<<"$skill" \
  || fail "skills/xrpl-php/SKILL.md at $sha does not carry sdk_version $version"

# Only a confirmed "release not found" lets the run go on; any other error
# of the lookup stops it before a tag is created.
if release_error="$(gh release view "$version" --repo "$repo" 2>&1 >/dev/null)"; then
  fail "a release $version exists"
elif [[ "$release_error" != *"release not found"* ]]; then
  fail "could not check for a release $version: $release_error"
fi

# A tag left by an earlier run that stopped after creating or pushing it is
# taken up, so the run can finish: the tag ruleset forbids deleting it. Only
# an annotated tag on the merge commit is taken up; any other tag stops here.
local_object=""
if git rev-parse --quiet --verify "refs/tags/$version" >/dev/null; then
  [[ "$(git cat-file -t "refs/tags/$version")" == "tag" ]] || fail "the local tag $version is not annotated"
  local_commit="$(git rev-parse "refs/tags/$version^{commit}")"
  [[ "$local_commit" == "$sha" ]] || fail "the local tag $version is on $local_commit, not on the merge commit $sha"
  local_object="$(git rev-parse "refs/tags/$version")"
fi
remote_refs="$(git ls-remote origin "refs/tags/$version*")"
remote_object="$(awk -v ref="refs/tags/$version" '$2 == ref { print $1 }' <<<"$remote_refs")"
remote_commit="$(awk -v ref="refs/tags/$version^{}" '$2 == ref { print $1 }' <<<"$remote_refs")"
if [[ -n "$remote_object" ]]; then
  [[ -n "$remote_commit" ]] || fail "the tag $version on origin is not annotated"
  [[ "$remote_commit" == "$sha" ]] || fail "the tag $version on origin is on $remote_commit, not on the merge commit $sha"
  [[ -z "$local_object" || "$local_object" == "$remote_object" ]] \
    || fail "the local tag $version differs from the one on origin"
fi

# The tag message is the version and the lead sentence of the release notes.
message="$version"
lead="$(sed -n '1{/^[^#[:space:]]/p;}' "$notes")"
[[ -n "$lead" ]] && message="$version: $lead"

echo "Releasing #$pr, merge commit $sha, as $version"
if [[ -z "$local_object" && -z "$remote_object" ]]; then
  run git tag --annotate "$version" "$sha" --message "$message"
fi
if [[ -z "$remote_object" ]]; then
  # The destination is spelled out: a remote.origin.push mapping would
  # otherwise push the tag under another name.
  run git push --no-follow-tags origin "refs/tags/$version:refs/tags/$version"
fi
run gh release create "$version" --repo "$repo" --verify-tag --title "$version" --notes-file "$notes"
echo "Packagist picks the tag up from the webhook."
