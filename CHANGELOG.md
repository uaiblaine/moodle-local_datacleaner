# Changelog

## [2026120101] - 2026-12-01 (fork 2026010126+uai.1)

Fixes of the fork's audit of 2026-12-01. Changes what the safeguards accept (see README, "Safeguards").

### Testing

- The plugin ships a `phpunit.xml` whose testsuite also covers every `cleaner/*/tests`: moodle-plugin-ci
  ran only the root component's suite, so CI never ran the subplugins' tests.

### Security

- The management page and the matrix's "Update the environments" act only on a POST: a GET carrying a
  valid session key used to enable or disable a cleaner.

- The cron cleaner binds the running task's class name instead of writing it into the SQL: on
  MySQL and MariaDB the backslashes were read as escapes, so the post-wash task deleted its own lock.

- One rule decides whether a site may be washed (`\local_datacleaner\lib::get_unsafe_reasons()`), and
  `clean::run_wash()` applies it itself, so every door (the CLI, the environment matrix CLI, the post-wash
  task) refuses on production even if it forgot its own check. A scanning test lists every door from the tree.
- The production URL can be pinned in `config.php` (`$CFG->local_datacleaner_original_wwwroot`, a plain URL);
  it wins over the stored value and makes the setting read-only. Every change of the stored URL is logged in
  the config changes report, and a change made on production to another URL is refused.
- The stored URL is decoded strictly: anything but the base64 of an http(s) URL counts as missing (fails
  closed). URLs are compared without scheme, letter case, default port and final slash, and the Environment
  bar's production URL also refuses the wash.
- `--force` skips only the check of the URL stored in the database, never the `config.php` flag, a pinned
  URL or the Environment bar's URL.
- A dry run writes nothing: no `lastwash`, no `clean.log`, no config log row, no enabling of the post-wash task.
- Washes are serialised under a core lock, so a CLI wash and the post-wash task on another node never overlap;
  the cron cleaner keeps the running post-wash task's own lock and run state.
- The environment matrix never prints a value in the wash output, masks production values that look like
  secrets by their shape too, and deletes the other environments' values from the washed copy by default
  (new option "Keep the other environments' values"). Its row labels are escaped and the page no longer sends
  `X-XSS-Protection: 0`.
- The config cleaner's preview of the rows it would delete is a Mustache template: names and values
  escaped, secret values masked, rendered only when the page is shown.
- The cleaner enable and disable controls on the management page are POST forms that require the session key.
- Follow-up of an adversarial read of these fixes: while `config.php` pins a URL, a stored URL equal to this
  site still refuses the wash, with and without `--force`; sites are compared by host and port only (a path
  does not make another site; trailing dot, punycode, user information read as a browser does); secrets are
  also recognised by the name parts `pw`, `pwd`, `passwd` and `key` and by an address whose password holds a
  slash; a run refused by the safety rule writes no `clean.log`, config log row or `lastwash`; the wash lock
  is proven released when a cleaner throws and the error says how to clear a stale one; the entry-script test
  also lists the web pages (login, session key before the first write) and reads calls from PHP tokens; every
  door uses `lib::same_site()` and the `local_envbar` wrapper, and redaction on the matrix page reads every
  recorded production fact; the management page no longer records the production URL on a GET (a POST
  button does); Replace URLs never rewrites the settings holding the production URL; printed URLs carry no
  user or password; the custom SQL splitter understands comments, double-quoted names, PostgreSQL dollar
  quoting and MySQL backslash escapes; the scrambler excludes retained values with a sub-query, not a
  parameter per value (PostgreSQL allows 65,535).

### Fixed

- Sitedata cleaner: the placeholder replaces only files at the chosen context levels, as counted.
- Orphaned sitedata: a missing file pool is skipped instead of scanning from the file system root; the pool is
  `$CFG->filedir` (when set); the automated backup destination is no longer scanned; a backup record without
  its file is reported and skipped instead of stopping the wash; the recordset is closed.
- Keep lists typed into settings accept any line ending (a browser posts CRLF), in every cleaner.
- E-mail cleaner: the suffix is matched as a literal at the end of the address.
- Completion cleaner: the categories help says what the code does.
- Replace URLs: text columns are chosen by Moodle's portable type, so MySQL and MariaDB TEXT columns are replaced.
- Users cleaner: ids are chunked into queries; a retained user holding a cleaned user's target username no
  longer breaks the rename.
- `table_scrambler` computes primes on demand (no limit near 945,000 rows); `new_task(0)` no longer divides by
  zero; durations print as integers; custom SQL splits statements without breaking a `;` inside a literal.
- Environment matrix: no fatal error without `local_envbar`; the page no longer writes on a GET (an update
  button posts instead); verbose output no longer reads a property of a string; the purge uses bound parameters.
- Scheduled tasks page: redirects after saving; its labels are translated.
- Cascade deletes run on PostgreSQL only.

### Removed

- The unused `courses` cache definition, `delete_records_list_chunked()`, `legacy_polyfill` in the privacy
  providers, unused strings and variables, dead fallbacks for Moodle before 2.7 and 3.3.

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
