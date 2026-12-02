# Fork ledger: uaiblaine/moodle-local_datacleaner

This repository is a fork of
[catalyst/moodle-local_datacleaner](https://github.com/catalyst/moodle-local_datacleaner), with its 19
`cleaner_*` subplugins under `cleaner/`. It supports **Moodle 5.3 only** (PHP 8.3+). This file is the
contract that lets every upstream release be merged without losing the fork's changes: each one is
listed with the files it touches, why it exists and where it stands upstream. Read it before every
sync, and update it in the same pull request as any change to a file upstream owns.

## Branches

| Branch | Role |
|---|---|
| `MOODLE_503_STABLE` | Fork default and develop branch, Moodle 5.3 only. When Moodle 5.4 ships, `MOODLE_504_STABLE` branches from it and `MOODLE_503_STABLE` stays as the 5.3 maintenance line. |
| `MOODLE_500_STABLE` | **Mirror** of `catalyst/MOODLE_500_STABLE` (upstream's line for Moodle 5.0 and later). Fast-forward only, never a fork commit: it shows the merge base of every sync on GitHub. |
| `sync/upstream-YYYY-MM-DD` | One per sync; becomes the pull request into `MOODLE_503_STABLE`. |

Upstream's `master` is the old pre-5.0 line; there is nothing to take from it.

## Sync procedure

```sh
git -C ~/dev/moodle-local_datacleaner fetch upstream
git -C ~/dev/moodle-local_datacleaner push origin upstream/MOODLE_500_STABLE:MOODLE_500_STABLE   # mirror, fast-forward
git -C ~/dev/moodle-local_datacleaner switch -c sync/upstream-$(date +%F) MOODLE_503_STABLE
git -C ~/dev/moodle-local_datacleaner merge --no-ff upstream/MOODLE_500_STABLE
```

1. **Merge, never rebase or squash** upstream: the merge keeps upstream's commits as ancestors, so the
   next sync conflicts only on what is new.
2. Resolve each conflict against the patch table below. A patch upstream has superseded leaves the
   table in the same merge, naming the upstream commit that replaced it.
3. Conflicts that always resolve the same way:
   - `version.php` (root): keep the fork's file, set `$plugin->version` to the merge day's `YYYYMMDD00`
     (or the next counter) and `$plugin->release` to `'<upstream version merged>+uai.<N>'`. `requires`
     and `supported` stay the fork's.
   - `cleaner/*/version.php`: keep the fork's `requires = 2026100500` and `supported = [503, 503]`;
     take upstream's `version` when it is higher and keep `release` a string equal to it. A new
     upstream subplugin gets the same two lines and a `lang/pt_br`.
   - `.github/workflows/ci.yml`: keep the fork's (one job, `ci-503`); upstream's calls
     catalyst-moodle-workflows with `secrets: inherit`.
   - `lang/en/*.php`: keep the `<key>_desc` ids, the sentence-case wording and the sorted order (P9),
     take every new upstream key (a new `<key>desc` is renamed to `<key>_desc` in the same merge) and
     add it to the matching `lang/pt_br` file.
   - `db/subplugins.php` stays deleted (P1): 5.3 reads `db/subplugins.json` only.
4. Run the gate of the change's tier (fleet `CLAUDE.md` section 4) on the merge result; a sync that
   touches PHP or SQL is tier 3: `mdl ci moodle-local_datacleaner --matrix`.

## Fork patches

Status: **fork** = fork only; **pending** = upstream has an open pull request covering it;
**dropped** = superseded upstream, kept here one sync for reference.

| # | Patch | Files upstream also owns | Status |
|---|---|---|---|
| P1 | Moodle 5.3 only: root `requires = 2026100500`, `supported = [503, 503]`, date-based fork version, `release` a string with `+uai.N`; every subplugin gets the same `requires` and `supported` and a string `release`; legacy `db/subplugins.php` deleted (5.3 reads the JSON file and throws on the PHP file alone) | `version.php`, `cleaner/*/version.php`, `db/subplugins.php` | fork |
| P2 | Fleet CI replaces upstream's `catalyst-moodle-workflows@main` call with `secrets: inherit` (a third-party branch that receives every repository secret): one job `ci-503` on the fleet's reusable workflow, `permissions: contents: read`; `moodle-release.yml` pinned to a commit | `.github/workflows/ci.yml` | fork |
| P3 | Comment audit in the fork's own mode: docblocks and comments across 70 files rewritten to say what the code does and why; no behaviour change | `classes/`, `cleaner/*/`, `cli/`, `db/`, `tests/`, `index.php`, `lib.php`, `settings.php` | fork |
| P4 | Repository files: `LICENSE`, `COPYING.txt`, `.gitattributes` (release zip excludes `lang/pt_br`, `cleaner/*/lang/pt_br` and dev files), `.gitignore`, `.phpcsignore`, `phpcs.xml`, `.moodle-plugin-ci.yml` | `.gitignore` | fork |
| P5 | `defined('MOODLE_INTERNAL') \|\| die;` normalised to `die();` | about 35 PHP files | fork |
| P6 | README: fork badge, 5.3-only branch line instead of the Branches and Totara tables, "This fork" section, the cleaner READMEs folded in (`cleaner/README.txt`, `cleaner/cron/README.txt`), `Production site URL` | `README.md`, `cleaner/README.txt` (deleted), `cleaner/cron/README.txt` (deleted) | fork |
| P7 | Leftover to-do list file of `cleaner/sitedata` (placeholder file types to add) deleted | the file in `cleaner/sitedata` | fork |
| P8 | Brazilian Portuguese: `lang/pt_br` for the root plugin and the 19 subplugins, in lockstep with `lang/en`, export-ignored from the release zip | none (new files) | fork |
| P9 | Lang strings: every `<key>desc` renamed `<key>_desc` (46 strings, with their `settings.php` references); `scheduledstaskpostwash` renamed `postwashtask`; sentence case (`Data cleaner postwash task`, `Data cleaner`, `Data cleaners`, `Production site URL`); typos fixed (`Cound`, `imeediately`); every file sorted, no blank lines | `lang/en/*.php`, `cleaner/*/lang/en/*.php`, `settings.php`, `cleaner/*/settings.php`, `classes/task/postwash.php`, `tests/unit/postwash_task_test.php` | fork |
| P10 | `tests/marketplace_readiness_test.php` (fleet template, no stamped core writes) | none (new file) | fork |
| P11 | Test coverage metadata: the ten method-level `@covers` lines of `table_scrambler_test` dropped, the class carries `#[CoversClass]` | `tests/unit/table_scrambler_test.php` | fork |
| P12 | `cleaner/environment_matrix/amd/src/matrix.js` gets the GPL header and a `@module` docblock (upstream attribution kept); `amd/build` rebuilt | `cleaner/environment_matrix/amd/src/matrix.js`, `amd/build/` | fork |

Files only the fork has (no conflict possible): `FORK.md`, `CLAUDE.md`, `CHANGELOG.md`, `LICENSE`,
`COPYING.txt`, `.gitattributes`, `.phpcsignore`, `phpcs.xml`, `.moodle-plugin-ci.yml`,
`.github/workflows/moodle-release.yml`, `lang/pt_br/`, `cleaner/*/lang/pt_br/`,
`tests/marketplace_readiness_test.php`.

Security and bug fixes from the fork's audit are added to this table as P13 onward, one row each, with
the files they touch.
