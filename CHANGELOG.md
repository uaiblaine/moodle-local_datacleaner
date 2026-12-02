# Changelog

## [2026120100] - 2026-12-01 (fork 2026010126+uai.1)

First release of the fork: Moodle 5.3 only, brought to the fleet repository standard. No change to
what the plugin does.

### Changed

- Supports Moodle 5.3 only (`requires` 2026100500, `supported` 503-503) in the plugin and in all 19
  cleaner subplugins; the fork's version is date-based and `release` is a string.
- CI is the fleet's reusable workflow (one job for 5.3) instead of Catalyst's workflow that inherited
  every repository secret; release workflow added.
- Language strings: every description id `<key>desc` is now `<key>_desc`, the postwash task name id is
  `postwashtask`, titles are in sentence case, typos fixed, files sorted. Brazilian Portuguese added for
  the plugin and every subplugin.
- Comments and docblocks audited across the code base.
- README: "This fork" section (tables, capabilities, settings, scheduled task, dependencies,
  safeguards, personal data, several web nodes), the cleaner READMEs folded in.

### Added

- `LICENSE`, `COPYING.txt`, `FORK.md`, `CLAUDE.md`, `.gitattributes` (release zip without translations
  and development files), `phpcs.xml`, `.moodle-plugin-ci.yml`, `.phpcsignore`.
- `tests/marketplace_readiness_test.php`.
- GPL header for `cleaner/environment_matrix/amd/src/matrix.js` (build regenerated).

### Removed

- `db/subplugins.php` (Moodle 5.3 reads `db/subplugins.json`), `cleaner/README.txt`,
  the leftover to-do list of `cleaner/sitedata` and ten redundant method-level `@covers` lines.

### Upstream base

`catalyst/moodle-local_datacleaner` `MOODLE_500_STABLE` at 3a65c9a, version 2026010126: the data
cleaner with 19 cleaner subplugins (users, courses, grades, completion, config, e-mail, standard logs,
task logs, backup files, orphaned and replaced site data, URL replacement, cron, scheduled tasks, custom
pre- and post-wash SQL, environment matrix), the CLI, and the post-wash scheduled task. It includes
upstream's security merge that redacts production secrets (password settings, the admin presets
"sensible settings" list and settings forced in `config.php`) in the environment matrix.
