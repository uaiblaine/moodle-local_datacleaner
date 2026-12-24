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
| P13 | Audit P1: production URL pinnable in `config.php` (`$CFG->local_datacleaner_original_wwwroot`), read-only setting when pinned; one writer `lib::set_original_wwwroot()` with config log and refusal on production; install and `index.php` use it | `classes/lib.php`, `classes/admin_setting_configencodedtext.php`, `db/install.php`, `index.php`, `lang/en/local_datacleaner.php` | fork |
| P14 | Audit P2: strict base64 decoding (invalid = not set), URL normalisation, `local_envbar` production URL refuses (read through `classes/local/envbar.php` and `\core\di`) | `classes/lib.php`, `cleaner/replace_urls/classes/clean.php` | fork |
| P15 | Audit P3: `--force` skips only the stored-URL check | `cli/clean.php`, `cli/lib.php`, `cleaner/environment_matrix/cli/matrix_replace.php` | fork |
| P16 | Audit P4: a dry run writes nothing; `debug_info()` reads the URL through `lib` | `classes/clean.php`, `cli/clean.php` | fork |
| P17 | Audit P5: `run_wash()` applies the safety rule itself; the matrix CLI washes through `run_wash()`; `tests/every_entry_script_test.php` lists the doors | `classes/clean.php`, `cleaner/environment_matrix/cli/matrix_replace.php`, `classes/task/postwash.php` | fork |
| P18 | Audit E and C: core lock around a wash; the cron cleaner keeps the running post-wash task's lock and state | `classes/clean.php`, `classes/task/postwash.php`, `cleaner/cron/classes/clean.php` | fork |
| P19 | Audit X1 and X3: matrix output masks values; value-shape masking (`classes/local/secrets.php`); other environments purged after a wash unless `keepotherenvironments`; matrix verbose, `reset` and `local_envbar`-optional fixes; `get_environments()` reads only | `cleaner/environment_matrix/classes/clean.php`, `cleaner/environment_matrix/classes/local/matrix.php`, `cleaner/environment_matrix/settings.php`, `cleaner/environment_matrix/index.php`, `cleaner/environment_matrix/lang/en/*` | fork |
| P20 | Audit X2: config cleaner preview through `cleaner_config/settings_preview` (escaped, masked) | `cleaner/config/settings.php`, `cleaner/config/classes/admin_setting_preview.php` (new), `cleaner/config/templates/` (new) | fork |
| P21 | Audit X4: matrix row labels escaped, `X-XSS-Protection: 0` removed | `cleaner/environment_matrix/classes/form/matrix.php`, `cleaner/environment_matrix/index.php` | fork |
| P22 | Audit L1-L6: sitedata UPDATE context filter; orphan cleaner skip, `$CFG->filedir`, no backup destination; keep lists split on any line ending (`lib::split_list()`); e-mail suffix anchored literal; completion help text; replace URLs by `meta_type` | `cleaner/sitedata/classes/clean.php`, `cleaner/orphaned_sitedata/classes/*.php`, `classes/clean.php`, `cleaner/*/settings.php`, `cleaner/config/classes/clean.php`, `cleaner/email/classes/clean.php`, `cleaner/completion/lang/en/*`, `cleaner/replace_urls/classes/clean.php` | fork |
| P23 | Audit robustness: primes on demand, `new_task(0)`, `gmdate` int, backup cleaner continues and closes its recordset, users ids chunked and username clash, `cli/sitedata_file_list.php` streams, custom SQL literal-aware split, post-wash test that pins `disable()` | `classes/table_scrambler.php`, `classes/clean.php`, `cleaner/orphaned_sitedata/classes/backup_cleaner.php`, `cleaner/users/classes/clean.php`, `cli/sitedata_file_list.php`, `tests/unit/*` | fork |
| P24 | Audit comment items: no `legacy_polyfill`, no `courses` cache, no `delete_records_list_chunked()`, dead fallbacks and unused strings removed, management toggle POST with `require_sesskey()`, scheduled tasks page redirects and translated labels, `POSTWASH_SORTORDER`, `printf` with `%s`, cascade deletes PostgreSQL only, `mkdir` with `directorypermissions`, matrix purge with parameters | `classes/privacy/provider.php`, `cleaner/*/classes/privacy/provider.php`, `db/caches.php`, `index.php`, `settings.php`, `cleaner/scheduled_tasks/*`, `cleaner/core/classes/clean.php`, `classes/schema_add_cascade_delete.php`, `cleaner/replace_urls/tests/replace_urls_test.php`, `cleaner/orphaned_sitedata/tests/unit/orphaned_sitedata_testcase.php` | fork |
| P25 | Follow-up of the adversarial read: pin does not hide the stored URL, host-and-port site comparison, secret name and URL shapes, refused run writes nothing, lock proven released and stale-lock help, web entries in the door test (token scan), one predicate (`same_site`, envbar wrapper) in custom SQL post, Replace URLs and the matrix, management page records the URL only from a POST button, Replace URLs keeps the production URL settings, URLs printed without credentials, `split_sql()` comments/quoting/dollar quotes/backslashes, scrambler sub-query instead of a parameter per value | `classes/lib.php`, `classes/clean.php`, `classes/local/secrets.php`, `classes/table_scrambler.php`, `cli/lib.php`, `index.php`, `lang/*/local_datacleaner.php`, `cleaner/custom_sql_post/*`, `cleaner/replace_urls/*`, `cleaner/environment_matrix/*`, `tests/*` | fork |
| P26 | Plugin-level `phpunit.xml` whose one testsuite covers `tests` and every `cleaner/*/tests`: moodle-plugin-ci runs only `local_datacleaner_testsuite` (or the plugin's own `phpunit.xml`), so the 19 subplugins' tests never ran in CI or in mutation sweeps (122 tests before, 239 after); export-ignored | `phpunit.xml`, `.gitattributes` | fork |
| P27 | Cron cleaner: the running task's class name is a bound parameter (`clean::execute_bound()`), never a quoted literal, which MySQL and MariaDB read with backslash escapes (found by the MariaDB sweep) | `classes/clean.php`, `cleaner/cron/classes/clean.php` | fork |
| P28 | Management page and matrix refresh act only on a POST (`data_submitted()`) with the session key: a GET with a valid sesskey enabled a cleaner (proven in a request on m503 before the fix); the door test requires a POST check before the first write | `index.php`, `cleaner/environment_matrix/index.php`, `tests/every_entry_script_test.php` | fork |
| P29 | External audit of 2026-12-02 (SEC-01..08): credentials, MFA, hashes, messages and profile data of cleaned users and site OAuth 2 secrets removed (`keepprofiledata`, `keepmessages`); scramble groups restricted; one secret rule in `local\secrets` for the preview and the matrix; preview split by name/value and capped; matrix forced-password prefill, user restore, rejected-value restore, orphan purge, config log; refused runs write nothing (`debug_info()` in `run_wash()` after the lock); `allowcustomsql` flag; `split_sql()` dialect fixes; per-environment SQL keys hashed and other environments purged; envbar values escaped and redacted; email defaults and regex check; cascade revert per statement and non-PostgreSQL warning; config log, file mode, exact completion match, cron LIKE, int ids in the scrambler; gates g100-g229 (G31, G34, G37 retired) | `classes/`, `cli/clean.php`, `index.php`, `lang/`, `cleaner/{config,core,users,environment_matrix,custom_sql_pre,custom_sql_post,replace_urls,email,courses,delete_users,completion,cron,scheduled_tasks}/`, `tests/`, `mutations/`, `README.md`, `version.php` | fork |
| P30 | Second external audit of 2026-12-02 (RES-01..08): credential tables cleared site-wide (kept users and orphans), `keepkeptusersmfa`, profile orphans; AI/SMS/payment gateways disabled and emptied, LTI secrets and consumer keys emptied (types, activities, tool proxies, enrol_lti), login_lockout_secret deleted; secret list as a union with core's default; matrix hides forced secret, password and non-tree values off production and restores on a throw; verbose log hides dollar-quoted and MySQL double-quoted literals; `lib::markdown_safe()` for envbar texts, redacted safety messages, control characters stripped; clean.log umask and mode correction; duplicate environment name warning; gates g230-g287 | `classes/`, `cleaner/{users,core,environment_matrix,custom_sql_post,replace_urls}/`, `tests/`, `mutations/`, `README.md`, `version.php` | fork |
| P31 | Secret-value check in linear time (possessive address pattern, user part without a colon) and a PCRE error counted as a secret; gates g288-g289 | `classes/local/secrets.php`, `tests/unit/secrets_test.php`, `mutations/`, `version.php` | fork |
| P32 | OAuth 2 server of core 5.3 cleared by the core cleaner (keys, tokens, codes, consents, client secrets; caches purged); dependents of deleted users and courses swept on MySQL/MariaDB and other non-PostgreSQL databases (references checked as on PostgreSQL, multi-table `DELETE ... JOIN` on MySQL), the cascade warning removed; gates g300-g310, g330-g344; `grade` alias of grade_grades removed; gate g311 | `classes/clean.php`, `classes/schema_add_cascade_delete.php`, `cleaner/{core,courses,delete_users}/`, `lang/`, `tests/`, `mutations/`, `README.md`, `version.php` | fork |
| P33 | Third external audit of 2026-12-03 (AUD3-01..05): integer fields only and discovery state reset per wash in the cascade discovery; verbose SQL log on a shared tokeniser (`sql_tokens()`) with split_sql(), failing closed; MySQL block comment after a dash kept; `lib::is_linkable_url()` (no white space or control character) for the custom SQL settings link, site comparison unchanged; single-quoted literals hidden in the log copy; secret scheme scan with a lookbehind; LTI 1.3 signing keys of mod_lti and enrol_lti renewed, enrol_lti_users.consumersecret emptied; gates g312-g319, g350-g368 | `classes/`, `cleaner/{core,custom_sql_post}/`, `tests/`, `mutations/`, `README.md`, `version.php` | fork |
| P34 | Second audit of 2026-12-24 (LD1-LD12): declared foreign keys read in the cascade discovery (`is_declared_elsewhere()`, `NOT_FOREIGN_KEYS` extended, `MISDECLARED_KEYS`), content references followed from a list (`CONTENT_REFERENCES`, `SUBPLUGIN_CONTENT`, `NOT VALID` keys on PostgreSQL, a 0 or NULL reference kept by the check and the sweep); backpack, repository, portfolio, registration and LTI access token credentials; traces of cleaned users (`TRACE_ROWS`); config cleaner drops the cached settings, the bootstrap files and the history of what it deletes; purge of every cache at the end of `run_wash()`; personal calendar events and feeds and question attempts of removed users (`cleaner_delete_users\clean::delete_own_rows()`), rows a removed user made for others kept, their forum posts and workshop submissions emptied and given to the guest with the shared wiki pages and the reviews they gave; files, and the RSS feeds a block shows or others may pick, kept whoever added them; module tables asked for before they are named; group names without a class name on the scheduled tasks page; suffix on the notification address; idempotent Replace URLs (`get_replacements()`); `course_modules_viewed` and completion caches; core cleaner deletes instead of truncating and removes the MUC file first and drops the loaders core holds from it; notice of another recorded production site on `index.php`; gates g370-g499 but g377 (g205, g206, g286, g302, g304, g305 re-pointed) | `classes/{clean,lib,schema_add_cascade_delete}.php`, `index.php`, `lang/`, `cleaner/{completion,config,core,delete_users,email,replace_urls,scheduled_tasks,users}/`, `tests/`, `phpunit.xml`, `mutations/`, `README.md`, `version.php` | fork |

Files only the fork has (no conflict possible): `FORK.md`, `CLAUDE.md`, `CHANGELOG.md`, `LICENSE`,
`COPYING.txt`, `.gitattributes`, `.phpcsignore`, `phpcs.xml`, `.moodle-plugin-ci.yml`,
`.github/workflows/moodle-release.yml`, `lang/pt_br/`, `cleaner/*/lang/pt_br/`,
`tests/marketplace_readiness_test.php`.

Security and bug fixes from the fork's audit are added to this table as P13 onward, one row each, with
the files they touch. Each subplugin a fix touches gets its own `version` plus one, `release` equal to it.
