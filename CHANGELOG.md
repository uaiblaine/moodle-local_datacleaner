# Changelog

## [2026122401] - Unreleased (fork 2026010130+uai.9)

**Upgrade:** a wash removes more than before. On the copy, connect the backpacks, the WebDAV, Equella and portfolio
instances again and register the site again if the copy needs them. A copy with cache servers of its own in
`muc/config.php` must untick "Delete muc file" or configure them again after the wash, as before; the purges of the wash
no longer reach the servers of a file it deletes.

### Security

- The users cleaner removes every user's backpack login (`badge_backpack`: the address and password typed for the
  provider, the site's own included) with the collections imported through it. The core cleaner empties the passwords,
  secrets and WebDAV logins of the repository and portfolio instances and the users' portfolio tokens, deletes the site's
  registration, the LTI access tokens, the pending backpack connections and the Flickr tokens kept in preferences.
- The config cleaner deletes what production's config changes log, the standard log's copy of it and the saved admin
  presets hold of the settings it removes, and of every setting that holds a secret: the reCAPTCHA, Airnotifier and
  geoPlugin keys were readable there after the wash.
- The users cleaner removes what names a cleaned user beside the user id: the author of the files, the SMS messages, the
  rows of the logs of old Moodle versions and the IP address in the standard log. The notification address goes with the
  profile data.
- The email cleaner appends its suffix to the notification address of the user's preferences too. With "Notification
  email override" on, the copy mailed real people there.
- The management page names the recorded production site whenever it is another one: a production site that changed its
  address is no longer recognised by the address check, and nothing said so.

### Fixed

- Removing courses or users no longer deletes quiz slots, lessons, lesson answers, wiki versions and other rows of the
  courses that are kept because a number in them equals the id of a deleted activity. A field `install.xml` declares as a
  key to another table is no reference, and core's undeclared ones (`quiz_slots.page`, `lesson.feedback`, `forum.scale`
  and eight more) are listed.
- Removing users or courses also removes the text behind a field not named after its table: online text, assignment
  feedback, a removed course's workshop submissions and assessments, database entries, quiz answers, feedback answers, the forum posts of a
  removed course, individual wikis, grades, SCORM and H5P results.
- Removing users also removes their assignment submissions, individual wikis and feedback answers on a site where many
  rows of those tables belong to teams, collaborative wikis or guests, which core stores with user 0. More than 5 % of
  such rows, or one in a table of 100 rows or fewer, kept the submissions and the text of every removed user.
- Their quiz, assignment and lesson overrides, with the reason a teacher wrote, go too where some overrides are a group's:
  one such row in a small table kept them all.
- Their attempts at quiz questions go whole, with the marks and comments of teachers who are kept. Removing a teacher no
  longer deletes the marks and comments that teacher gave to students who are kept: those essays showed as not yet marked.
- Removing a teacher no longer deletes the calendar feeds that teacher added to a course, a group, a category or the site.
  The calendar failed for everybody who saw an event of such a feed. A removed user's personal feeds still go.
- Nor does it delete the scales that user made, with the grade items and grades that use them, the tags, the admin presets
  and the event monitor rules, on a site where the check of the guess accepted the field.
- Removing whoever started a forum discussion no longer deletes the replies of the users who are kept, nor the ratings a
  removed teacher gave to their posts. The removed user's posts stay empty, marked as removed, without their attachments,
  tags and ratings, and the discussions the user started lose their title.
- Removing a course or a user no longer deletes ratings of the courses that are kept because their maximum points equal the
  id of a deleted scale, or of none.
- Removing the last person who edited a page of a collaborative wiki no longer deletes the page with every version of it. A
  removed user's individual wiki still goes whole.
- Removing a user no longer deletes the reviews that user gave in a workshop, the grades of the reviewers who are kept nor
  the examples a removed teacher wrote. The removed user's submissions stay empty, without their files and what was written
  about them, and the guest account becomes their author.
- Removing a teacher no longer deletes the files that teacher uploaded to the courses that are kept, on a site where the
  check of the guess accepted the field. The files of a removed user's assignment submissions, individual wikis and question
  attempts go with them.
- Nor does it delete the RSS feeds that teacher put on a block of a course that is kept, or shared for others to pick. The
  user's other feeds go.
- "Remove users" no longer stops with a database error on a site where the quiz, the forum or the wiki was uninstalled.
- The scripts of the page that selects the scheduled tasks to disable run again: the name of a task in one of them was not
  valid JavaScript, which stopped them all.
- The guest account becomes the author of the forum posts, discussions and wiki versions of removed users: Moodle left a
  discussion out of the list, and failed on the history of a page, when the author did not exist.
- Their personal calendar events (name, description and location) and the dates of their own overrides and extensions go
  too. Core stores the dates of activities with user 0, so nearly every site refused the reference and kept them all; a site
  with few such dates accepted it and lost the course, group, category and site events a removed user had created.
- Removing a course also removes its calendar events and feeds beside personal ones, which core stores with course 0.
- A row whose reference is 0 or empty stays when the wash checks a guessed reference too: a few team submissions among many
  others (their user is 0) were deleted from the courses that are kept, and the groups' text would have gone with them.
- The settings the config cleaner deletes are gone for Moodle at once: they stayed in force from the shared configuration
  cache, and the site identifier from the bootstrap files. A real wash ends with a purge of every cache, which covers the
  custom SQL cleaners.
- "Replace URLs" gives the same text on every run when the copy's address begins with production's: each run added the
  port or suffix again. It also keeps its own two URLs when it replaces in the config tables.
- "Delete activity completion" deletes the record of who viewed each activity and purges core's completion caches. A
  student could not complete a "must view" activity again.
- On PostgreSQL a wash that was killed no longer stops the next one at the core cleaner, which truncated a table one of
  the leftover foreign keys references.
- The core cleaner deletes the cache configuration before it purges anything, so the purge no longer goes through the
  cache servers of production the file names, and prints the stores it purges. The language string and database metadata
  caches, which Moodle holds open for the whole run, are opened again on the default stores.

## [2026122100] - 2026-12-21 (fork 2026010130+uai.8)

Merge of upstream `catalyst/MOODLE_500_STABLE` up to `2026010130`.

### Fixed

- The category list loads every category's context in the same query, so the settings pages no longer query once per
  category on a site with many of them.

### Not taken

- Upstream's `$plugin->package` line, which core does not read, and its Marketplace publishing in `ci.yml`: the fork's
  own `version.php` files and workflows stay, so the cleaners keep their versions.

## [2026120700] - 2026-12-07 (fork 2026010128+uai.7)

Merge of upstream `catalyst/MOODLE_500_STABLE` up to `2026010128` (#296, #297).

### Changed

- The cron cleaner's `run_scheduled_task_with_locking()` takes the lock wait in seconds as a second argument
  (default 10, as before), so the locked-task test no longer waits ten seconds (`cleaner_cron` 2026081802).
- Upstream's code checker fixes are already in the fork's files; their conflicts keep the fork's comments.

## [2026120302] - 2026-12-03 (fork 2026010126+uai.6)

**Upgrade:** after a wash, LTI 1.3 partners of the copy (tools of the External tool activity and platforms using
Publish as LTI tool) need the copy's new public key: register its key set URL with them if the copy must talk to them.

### Security

- The core cleaner replaces the LTI 1.3 signing keys of `mod_lti` (`privatekey`, `kid`) and `enrol_lti`
  (`lti_13_privatekey`, `lti_13_kid`) with new ones, made by core's own functions. With production's private key the
  copy signed launches that production's partners accepted. It also empties the LTI 1.1 secret kept per enrolled user
  (`enrol_lti_users.consumersecret`).
- Removing users or courses checks only integer fields as references. On MySQL and MariaDB a text field named like a
  reference (`'1 - Intro'` reads as 1) could be qualified and its rows deleted. The discovery also starts afresh on
  every wash of one process.
- The verbose log's copy of a custom SQL statement is built by the same tokeniser as the statement split, so a quoted
  identifier holding a quote or `$$` no longer exposes the literal after it, and a statement it cannot read is hidden
  whole. On MySQL and MariaDB a block comment right after a dash stays in the statement, so `1--/**/ 2` is not turned
  into a comment.
- The custom SQL settings link an environment's URL only when it holds no white space or control character: a blank
  line in it ended the Markdown paragraph inside the link. Sites are still compared as before, so a witness of
  production typed with such a character keeps refusing the wash.
- The verbose log's copy of a statement hides a single-quoted literal too, whoever passes the statement.
- The secret-value check scans an address-like value in linear time without the PCRE JIT too.

## [2026120301] - 2026-12-03 (fork 2026010126+uai.5)

**Upgrade:** after a wash, OAuth 2 server clients on the copy have no secret: issue a new one for each client the
copy needs. Core generates new OAuth 2 server keys on first use.

### Security

- The core cleaner clears the OAuth 2 server of core 5.3 on every wash: its private and encryption keys (the
  `oauth2_private_key` and `oauth2_encryption_key` settings), access and refresh tokens, authorisation codes, granted
  scopes and client secrets, then purges the caches so no node keeps the old key files. With production's keys,
  anyone holding the copy's database could sign access tokens that production accepts, for any user and scope.
  Clients and their redirect URIs stay.
- Removing users or courses on MySQL and MariaDB now removes the rows that depend on them, personal data included:
  the references the wash finds are checked against the data first, as on PostgreSQL, and swept after each cleaner
  that deletes users or courses (a multi-table `DELETE ... JOIN` on MySQL and MariaDB). PostgreSQL keeps its
  `ON DELETE CASCADE` foreign keys and is unchanged. The warning that these rows stayed is gone.
- Removing users no longer deletes assignments and lessons whose maximum grade equals the id of a deleted grade row (a
  field named `grade` was taken for a reference to the gradebook), on every database.

## [2026120300] - 2026-12-03 (fork 2026010126+uai.4)

### Security

- The secret-value check (`local\secrets::looks_secret()`, used by the configuration preview and the environment
  matrix) decides a long value in linear time: the pattern for an address carrying a password
  (`scheme://user:pass@host`) backtracked over every colon of a value without a password, about 52 s for 400,000
  colons. The values it matches are unchanged.
- A PCRE error in that check (backtrack or JIT limit) counts as a secret, so the value is hidden instead of shown.

### Changed

- Release zips and GitHub downloads now carry `lang/pt_br`, with every other language in the
  repository: many sites install straight from GitHub. The package for the Moodle plugins
  directory stays English-only and is built apart.

## [2026120201] - 2026-12-02 (fork 2026010126+uai.3)

Fixes of the second external audit of 2026-12-02 (RES-01 to RES-08). **Upgrade:** on a copy that enforces MFA, turn
`tool_mfa` off for that environment through the matrix, or tick "Keep MFA factors of kept users", or the kept
administrators cannot sign in; after a wash, re-enter the AI, SMS, payment and LTI keys and enable those services.

### Security

- The users cleaner clears web service and REST tokens, private keys, mobile devices, password history and reset
  requests, linked OAuth 2 logins, OAuth 2 refresh and backpack tokens for every user, kept users and rows of users
  already deleted included, and blanks `user.secret` for everyone; MFA factors and secrets go site-wide too, unless
  the new `cleaner_users/keepkeptusersmfa` keeps the kept users' ones. Profile rows of users that no longer exist go.
  The step runs even when no user is cleaned (RES-01, RES-03).
- The core cleaner disables the AI providers, SMS gateways and payment gateways and empties their configuration
  (`{}`), and empties the LTI shared secrets and consumer keys (tool types, activities, tool proxies, enrol_lti
  tools and consumers); it deletes every user's `login_lockout_secret` preference (RES-02 and the diff read).
- The secret-settings list is always core's default plus the site's `adminpresets/sensiblesettings`: a site list can
  only add (RES-04).
- Off production, the matrix search hides forced values that are a password type, secret by the shared rule, or
  outside the admin tree: empty prefill, found by name only. A setting that throws while applied gets its previous
  value back (RES-05).
- The verbose log hides PostgreSQL dollar-quoted bodies and MySQL double-quoted strings, with the same rule as
  `split_sql()` for the character before a `$` (RES-06).
- Environment bar texts in setting descriptions are neutral to Markdown (core renders `[text](javascript:...)` as a
  link even after `s()`), without garbling apostrophes; the safety messages redact the site URL; the logged URL carries no control characters
  (RES-07).
- `clean.log` is created under umask 0077 and an existing log wider than `$CFG->filepermissions & 0660` is
  corrected (silently when another user owns it); the custom SQL settings warn when two Environment bar environments share a name (RES-08).

### Declined

- RES-08.1 and RES-08.4: as in 2026120200 (fleet rule; refuted or kept on purpose).

## [2026120200] - 2026-12-02 (fork 2026010126+uai.2)

Fixes of the external security audit of 2026-12-02 (SEC-01 to SEC-08). **Upgrade:** copies that use the custom
SQL cleaners need `$CFG->local_datacleaner_allowcustomsql = true;` in `config.php` (see README, "Configuration").

### Security

- The users cleaner always removes, for the cleaned users only, their web service and REST tokens, private
  keys, mobile devices, MFA factors and secrets, password history and reset requests, linked OAuth 2 logins,
  OAuth 2 and backpack tokens, and blanks `user.secret`; unless `cleaner_users/keepprofiledata` is on it also
  removes their custom profile field values, picture description and pending email change. Site
  administrators and kept users keep theirs. The core cleaner removes the site's OAuth 2 access tokens and
  blanks the system account refresh tokens and the issuers' client secrets, and, unless
  `cleaner_core/keepmessages` is on, empties messages, notifications and individual and self conversations.
  Scrambled accounts no longer receive a kept user's alternate names, department, institution, address or
  city. Dry runs print counts per table (SEC-02.1, SEC-02.2).
- The post-wash SQL of the other environments is deleted at the end of a wash, following the matrix's "keep
  the other environments" setting and `--reset`; per-environment keys are a slug plus a hash, so names
  differing in punctuation or accents no longer share one SQL text; the upgrade renames unambiguous keys
  (SEC-02.3, SEC-06.3).
- One secret rule (admin-tree password classes, `adminpresets/sensiblesettings`, names, value shapes,
  `sodium:` values) serves the config cleaner's preview and the environment matrix. The preview no longer
  lists a secret row matched only by its value pattern and caps each table at 200 rows; the name and value
  patterns are wider (hmac, bearer, webhook, dsn, keys, key digits; Bearer/Basic, connection-string and query
  secrets, PEM labels with digits) (SEC-01, SEC-05.5).
- Off production, a password forced in `config.php` is never prefilled in the matrix and is found by name
  only; applying the matrix no longer switches the user in a dry run, restores the user afterwards, and puts
  back the previous value when a setting rejects the new one; values of environments removed from the
  Environment bar can be purged from the matrix page; matrix saves and purges are logged by name and id only
  (SEC-05.2-.4, SEC-08).
- A run refused by the safeguards or by the wash lock writes nothing: the `--force` notice follows the
  safeguards, and the context, `lastwash` and log header are written by `run_wash()` once it holds the lock;
  `matrix_replace.php` logs like `cli/clean.php` (SEC-04).
- The custom SQL cleaners need `$CFG->local_datacleaner_allowcustomsql` in `config.php`: the post-wash task can
  be run from the web ("Run now"), so the database settings alone no longer let a web administrator run SQL
  (SEC-06.1). The wash logs SQL with `?` placeholders only (SEC-05.1).
- `split_sql()`: nested PostgreSQL block comments (a commented-out statement ran), MySQL `--` only before white
  space, PostgreSQL `E'...'` strings, MySQL backticks without backslash escapes; MySQL `/*! */` refused (SEC-06.2).
- The Environment bar's names and URLs are escaped and their credentials redacted in the settings pages and
  logs; a URL is linked only when it is http(s) (SEC-03).

### Fixes

- The email cleaner never unsets core's email settings, defaults the suffix to `.invalid` and validates the
  ignore pattern on save (SEC-07.1). On MySQL and MariaDB the courses and users removal cleaners warn that
  dependent rows stay (SEC-07.2). The cascade revert runs every statement and drops leftover constraints
  (SEC-07.3).
- Config log rows for the cleaner switch and the scheduled-task selection; `clean.log` takes
  `$CFG->filepermissions`; the completion preview matches shortnames exactly; the cron cleaner escapes its LIKE;
  the scrambler takes integer ids and always drops its temporary tables (SEC-08).

### Declined

- `MOODLE_INTERNAL` in files that only declare functions or classes, and pinning the fleet's own CI workflow
  (fleet rules); the `application/g-zip` and inline-JavaScript claims (refuted); filenames kept by the sitedata
  cleaner (the path hash must stay unique); the pre-2022 upgrade step left as upstream wrote it.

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
