# Release maintenance

## Version and compatibility policy

During 0.x, compatible fixes use patch versions and new capabilities use minor versions. A change to a promised selector, named argument, representation, reason or other documented contract requires a minor release and migration notes. Deprecate a name in a minor release too. Add `@deprecated` with the replacement to its PHPDoc and list it under Deprecated in the [changelog](../../CHANGELOG.md). Preserve the documented [CNP functions](../reference/api.md#legacy-romanian-cnp-functions). [Public API](../reference/api.md) · [Framework support](../guide/compatibility.md)

For a change in issuer rules, identify the exact register, field, issuance period and effective date. Preserve historical formats for their applicable periods. Document examples of both accepted and rejected inputs and the effects on detection and generation. A correction that restores a documented contract can ship as a patch. An intentional narrowing of a supported class needs migration guidance. Agreement with an external validator alone does not establish an issuer rule.

## Select and qualify a candidate

1. Review the [changelog](../../CHANGELOG.md), [platform matrix](../guide/compatibility.md), [coverage](../../IDENTIFIERS.md) and [limitations](../../PROVENANCE.md). Use SemVer 2.0.0. Additive public capabilities are minor changes and compatible fixes are patch changes. Before 1.0, document upgrade steps for breaking minor releases. [Semantic Versioning](https://semver.org/)
2. Agree on a version and date, place the notes under a dated version heading and retain an Unreleased section. Replace advance installation instructions in the README and guides with the released commands. Stop if a search for `unreleased`, `upcoming` or `after release` still finds a pending release claim there. Run `php bin/release-notes.php` with the version number before tagging. It refuses a missing section, an invalid date, a section without notes and a line that says only TODO or TBD. It cannot judge the text, so read the printed section to its end. Confirm that every entry is finished and that the notes of an older version do not follow, which happens when a code block has no closing fence. Composer derives the version from the Git tag. The release workflow requires a lowercase `v<version>` tag, such as `v0.1.0`.
3. Qualify the exact candidate. Check the [PHP and Illuminate pairs](testing.md#ordinary-checks) and the [full local application matrix](testing.md#local-application-matrix), including the separate no-dev consumers. Check offline authority corpora, privacy boundaries, generated files and mutation outcomes. Run the full library matrix on each proposed commit, including any rewritten commits. For a migration between packages, test both release lines in independent Composer applications. Before releasing v0.6.0, confirm that the replacement [VIES client](../guide/online-verification.md) installs and works with v0.5.1. The hosted CI workflow must pass on the exact candidate commit. [Maintainer testing guide](testing.md)

## Check the archives

Run these commands from a clean checkout. Set `TMPDIR` to a directory with sufficient space outside the checkout. Use a private index to export the chosen commit with its export rules. Never archive a developer directory directly. Even a clean linked worktree has a plain-text `.git` pointer and may contain ignored local files.

```sh
set -eu
state=$(git status --porcelain --untracked-files=all)
test -z "$state"
commit=$(git rev-parse --verify HEAD)
git diff --cached --quiet "$commit" --
release_dir=$(mktemp -d)
mkdir "$release_dir/source"
(
    export GIT_INDEX_FILE="$release_dir/export.index"
    git read-tree "$commit"
    git checkout-index --all --prefix="$release_dir/source/"
)
git archive --format=zip -o "$release_dir/php-stdnum.zip" "$commit"
(cd "$release_dir/source" && COMPOSER_ROOT_VERSION=dev-main composer --no-plugins archive --format=zip --dir="$release_dir" --file=composer-dist)
python3 tests/Integration/check-distribution.py "$release_dir" "$commit"
```

The [archive checker](../../tests/Integration/check-distribution.py) verifies the tracked paths, modes and bytes in the export against the commit. It checks each ZIP independently, including its comment, the approved member list and every file digest. Matching ZIPs can both contain an unintended file. Review new package resources against the checker and the [export rules](../../.gitattributes). Run `python3 tests/Integration/test_distribution.py` to exercise the negative controls.

Install each ZIP in its own empty consumer using a local Composer package repository with its checksum and Git reference. Use `--no-dev --prefer-dist`, check platform requirements and verify the installed autoload paths, registry population, validation and generation.

## Publish an approved version

Confirm the private security reporting channel, branch protections and required checks. After maintainer approval, tag the verified commit only when its hosted CI run has passed. A pushed tag is already a release, because Packagist can pick it up even if the release workflow fails. Check that the release workflow selected the matching changelog section and verify the published archive, tag and package reference. Repeat the independent consumer check against the published package. [Release workflow](../../.github/workflows/release.yml) · [Packagist publication](https://packagist.org/about)

Packagist already tracks this repository. After each tag, verify the new version and both source and dist references against the tagged commit. If the update is delayed, check the existing webhook delivery before retrying.
