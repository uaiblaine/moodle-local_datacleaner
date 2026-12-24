[![ci](https://github.com/uaiblaine/moodle-local_datacleaner/actions/workflows/ci.yml/badge.svg?branch=MOODLE_503_STABLE)](https://github.com/uaiblaine/moodle-local_datacleaner/actions/workflows/ci.yml?query=branch%3AMOODLE_503_STABLE)

# DataCleaner Moodle Module

Moodle DataCleaner is an anonymiser of your Moodle data.

## This fork

This repository is a fork of
[catalyst/moodle-local_datacleaner](https://github.com/catalyst/moodle-local_datacleaner) that supports
**Moodle 5.3 only** (PHP 8.3+). Its default branch, `MOODLE_503_STABLE`, is upstream's `MOODLE_500_STABLE`
with the changes listed in [FORK.md](FORK.md); bugs that are not specific to this fork belong upstream.

| Moodle version | Branch |
|---|---|
| Moodle 5.3 (this fork) | `MOODLE_503_STABLE` |

**This plugin is destructive by design.** It deletes and scrambles personal data, courses, files and
configuration on the site it runs on. It exists to wash a refreshed copy of production and must never
run on the production site itself. Read "Safeguards" below before installing it.

What an administrator needs to know before installing it:

- **Tables.** The plugin and its 19 cleaner subplugins keep three tables:
  - `cleaner_environment_matrix` (subplugin `cleaner_environment_matrix`): one row per environment, with
    its name (`environment`) and its site URL (`wwwroot`), refreshed from the `local_envbar` environments.
  - `cleaner_environment_matrixd`: one row per setting overridden for an environment: the environment
    (`envid`; -1 stands for production), the config plugin name and config name, the value to set
    (`value`) and whether the field is a text area. **The values are copies of site settings and may be
    secrets** such as API keys and passwords. On the production site, production values of password
    settings, of the admin presets "sensible settings" list, of settings whose name or value looks like
    a secret and of settings forced in `config.php` are redacted; values entered for other environments
    are stored as typed. **At the end of every wash the values of the other environments are deleted
    from the washed copy** (all of them when no environment has the copy's URL), unless the "Keep the
    other environments' values" option is on; the wash output never prints a value. Treat database
    backups of production and copies of this table as sensitive.
  - `cleaner_scheduled_tasks` (subplugin `cleaner_scheduled_tasks`): the scheduled tasks selected to be
    disabled during a wash (the task's id and when the selection was saved).

  The rest of the state is core configuration (the saved production URL `original_wwwroot` and the
  settings below), the `schema` cache (the install.xml structure, cleared with the cache purge) and the
  wash log `$CFG->dataroot/datacleaner/clean.log`.
- **Capabilities.** None declared. Every page (the management page, each cleaner's settings page and the
  environment matrix and scheduled-tasks forms) requires `moodle/site:config`, through the admin pages.
- **Settings.** Under Site administration > Plugins > Local plugins > Data cleaner > General settings:
  `local_datacleaner/original_wwwroot` (Production site URL, stored base64-encoded in the core config
  `original_wwwroot` so a database-wide search and replace of the URL leaves it intact; every change is
  logged in the config changes report; read-only when `config.php` pins it, see "Safeguards"),
  `local_datacleaner/mismatch_threshold` (Mismatch threshold, a percentage) and
  `local_datacleaner/enable_postwash` (Enable postwash). The environment matrix has an options page with
  `cleaner_environment_matrix/keepotherenvironments` (Keep the other environments' values, off by
  default; the custom SQL cleaner follows it for its per-environment SQL). The users cleaner has
  `cleaner_users/keepprofiledata` (Keep profile data of cleaned users, off by default) and
  `cleaner_users/keepkeptusersmfa` (Keep MFA factors of kept users, off by default) and the core cleaner
  `cleaner_core/keepmessages` (Keep messages and notifications, off by default). Each cleaner has its own settings page and an enabled flag (`cleaner_<name>/enabled`); a
  cleaner whose flag is off does not run.
- **Scheduled tasks.** `local_datacleaner\task\postwash` ("Data cleaner postwash task", 02:00 on
  Sundays) re-runs the post-wash cleaners on a washed site. It ships **disabled**. A post-wash run from
  the CLI enables it when `enable_postwash` is on; it disables itself after a run once that setting is
  off. It runs the same safety checks as the CLI, and the cron cleaner keeps its own lock and run state
  while it runs.
- **Dependencies.** None required. `local_envbar` is an optional soft dependency: the environment matrix
  and the per-environment SQL of the post-wash SQL cleaner list the environments it defines, and the
  matrix page asks for it when it is missing (the matrix cleaner then applies nothing, without an error).
  The URL replacement cleaner uses its production URL when available, and its production URL is one of
  the safeguards below.
- **Safeguards.** One rule, `\local_datacleaner\lib::get_unsafe_reasons()`, decides whether a site may
  be washed. `cli/clean.php`, the environment matrix script and the post-wash task apply it, and
  `clean::run_wash()`, which every one of them calls, applies it again before any cleaner runs. Washing is
  refused when any of these holds:
  1. no valid production site URL is known. It is saved on install; when it is missing, the management
     page (`local/datacleaner/`) says so and offers a button, "Record this site as the production site",
     that posts with the session key (a page view writes nothing). A stored value that is not the base64
     of an http(s) URL (for example a plain URL written with `admin/cli/cfg.php`) counts as missing;
  2. `$CFG->wwwroot` is the production site URL, the pinned one or the stored one. URLs are compared by
     host and port only (letter case, a trailing dot, an international name in punycode and the default
     ports 80 and 443 do not matter); the scheme, path and user information are ignored, so
     `https://prod` and `https://prod/moodle` are the same site and in `https://prod@evil` the host is
     `evil`. **A copy must live on another host** than production. While `config.php` pins another URL,
     a stored URL equal to this site still refuses (also with `--force`): a `config.php` copied from a
     staging site to production must not hide the witness production holds in its own database;
  3. `$CFG->wwwroot` is the production URL of `local_envbar`, when it is installed;
  4. `$CFG->local_datacleaner_allowexecution` is not set to a true value **in `config.php`** (a value kept
     in the database does not count).

  **Pinning the production URL.** `config.php` may set `$CFG->local_datacleaner_original_wwwroot` to the
  production URL, as a plain URL. It then wins over the stored value, the setting becomes read-only, and
  safeguard 2 compares against it. Pin it in the `config.php` of production and of every copy.

  **Changing the stored URL.** The setting writes through one function that logs every change in the
  config changes report and refuses, on a site that is production by the stored, pinned or `local_envbar`
  URL, any value other than that site's own URL: an administrator of production can re-arm the safeguard
  but never disarm it from the web. A copy whose stored URL is its own is corrected by pinning the URL in
  `config.php`.

  **A production site that changed its address.** The stored URL still names the old one, so safeguard 2 no longer
  recognises the site and only the `config.php` flag stops a wash there. The management page names the recorded site
  whenever it is not this one: on a copy that is right, on production save the new address as the Production site URL.

  **`--force`** (of `cli/clean.php` and of the environment matrix script) skips only safeguards 1 and 2
  for the URL stored in the database. A pinned URL, the `local_envbar` URL and the `config.php` flag are
  always checked, so `--force` cannot wash a production site whose `config.php` does not set the flag.

  **A refused run writes nothing.** When the rule gives any reason, the reasons are printed and no
  `clean.log` line, config log row or `lastwash` setting is written.

  **Dry runs** (`--dryrun`) write nothing: no `lastwash` setting, no `clean.log`, no config log row, and
  the post-wash task is not enabled. On a site that fails the safeguards a dry run lists the cleaners
  without running them.

  **One wash at a time.** A wash holds a core lock (`local_datacleaner`, resource `wash`) for its whole
  length, so a CLI wash and the post-wash task on another node never overlap; the second one is refused
  (`error:washrunning`). The lock is released when a cleaner throws. A wash that was killed leaves its lock
  until it expires, a week after it was taken; to clear it at once, empty the `owner` and `expires` columns
  of the `lock_db` row whose `resourcekey` is `local_datacleaner_wash` (the database lock factory; with
  another factory, clear the resource `local_datacleaner_wash` the way that factory does).

  **A real wash ends with a purge of every cache**, also when a cleaner fails: cleaners and custom SQL change rows Moodle
  keeps cached.

  **Secrets are masked** where the plugin shows or logs a setting, by one rule shared by the config
  cleaner's preview and the environment matrix: a password setting of the admin tree, a name in core's
  "Settings with passwords" list (`adminpresets/sensiblesettings`), a secret-looking name (password, secret,
  token, `pw`, `pwd`, `key` or `keys` as a word or an ending, also followed by digits, API, private, client
  and access keys, salt, credential, hmac, bearer, webhook, dsn) or a secret-looking value (PEM blocks,
  JSON web tokens, `Bearer`/`Basic` credentials, `key=value` secrets of connection strings, an address
  carrying a password or a secret query parameter, an encrypted `sodium:` value, long tokens). The config
  cleaner's preview never lists a row that only its value pattern matched when that row is a secret, and
  shows at most 200 rows per table. URLs printed by the wash, the settings pages and the matrix never carry
  a user or password, and the SQL the wash logs shows `?` placeholders, never the quoted values.

  The wash runs from the command line, or as the post-wash scheduled task (cron, or "Run now" in the
  scheduled task list) on a site that passes every safeguard. The custom SQL cleaners (pre and post wash)
  also need `$CFG->local_datacleaner_allowcustomsql = true;` in `config.php`, so a web administrator of a
  washable copy cannot run SQL of their own through the post-wash task. A run refused by a safeguard or by
  another wash holding the lock writes nothing (no log line, config log row or `lastwash`). Never set the
  `config.php` flags on a production site or on a stack shared with others.
- **Personal data.** The plugin stores none (it declares a null privacy provider). It deletes and
  scrambles personal data (users, grades, logs, completion, e-mail addresses, files and their authors, messages, SMS,
  IP addresses, profile fields) and removes credentials (web service tokens, MFA secrets, password hashes, OAuth 2 tokens and
  client secrets) on the copy it washes.
- **Several web nodes.** The `config.php` flag is per node: set it only on the nodes of the washed
  environment, and run the CLI on one node. The wash also deletes and replaces files under `$CFG->dataroot`
  (orphaned, cached, temporary and backup files, placeholder files and the MUC configuration file), so
  on a shared dataroot it affects every node, and the shared dataroot must belong to the copy, not to
  production. The orphan scan deletes the files it finds that are absent from the copy's `{files}` table,
  so the copy's `filedir` must never be shared with production. Leave `muc/config.php` out when copying the dataroot, or
  replace it before the copy's first request: it names production's cache servers, and every Moodle process, the wash
  included, opens them as soon as it starts, before any cleaner can delete the file.

## How it works

Standard practice when hosting most applications, Moodle included, is to have
various environments in a 'pipeline' leading to production at the end. eg a
typical flow might be `dev > stage > prod` but there could be as many as
you want for various reasons, like load testing, penetration testing etc.

To test properly it's often useful to have real production data in these other
environments, but there are downsides:

* Usually production can be quite massive, we don't need or want it all and
  disk space can be a pain with multiple copies.
* There may be sensitive data we don't want to expose to developers or
  testers, eg personal data, grades, uploaded assignments etc
* Moodle is integrated with 3rd party systems and we don't want test systems
  interacting with real systems, eg sending emails, or touching assignments in
  Turnitin etc, ie we want to remove any API keys and other related config

So we need a way to 'clean' the database after a refresh, to reduce the size of
the data, to remove anything sensitive, and to ensure it's not going to touch
any other real system. This also needs to be configurable because every Moodle
instance has different needs and there is no one-size-fits all approach. This
could be configured outside Moodle in the deployments tools, but over time we
have found the most flexible and easiest approach is to have this configuration
inside Moodle itself, so our clients can directly make these decisions, and not
be exposed to any of the complexity of our internal processes around continous
integration and deployment.

Practically this means the cleaning configuration needs to be added into the
production system (which initially sounds scary but isn't), then you refresh
the database to another environment where it can be washed. There are multiple
levels of safeguards in place to ensure this never gets run in production,
which would of course be catastrophic:

* It runs from the CLI, or as the post-wash scheduled task on a copy that passes every safeguard.
  There is no web page that washes; custom SQL needs a second `config.php` flag.
* We store the hostname in the cleaning configuration data. If the hostname
  matches production, DataCleaner will not run. If this data is missing then
  it will not run.
* Cron activity is not used as a signal, so a non-production site (e.g. stage)
  that runs cron can be re-cleaned, including by the post-wash scheduled task.
* It can only be run if and only if a 'local_datacleaner_allowexecution = true;'
  has been added to config.php

## Installation

The simplest method of installing the plugin is to choose "Download ZIP" on the
right hand side of the Github page. Once you've done this, unzip the
DataCleaner code and copy it to the local/datacleaner directory within your
Moodle codebase. On most modern Linux systems, this can be accomplished with:

```sh
unzip ./mdl-local_datacleaner-master.zip
cp -r ./mdl-local_datacleaner-master <your_moodle_directory>/local/datacleaner
```

Once you've copied the plugin, you can finish the installation process by
logging into your Moodle site as an administrator and visiting the
"notifications" page:

`<your.moodle.url>/admin/index.php`

Your site should prompt you to upgrade.

## Configuration

Once the installation process is complete, you'll be prompted to fill in some
configuration details. Note that you MUST visit the DataCleaner config page to
save the current wwwroot, or the cleaner will not run later in the other
environments.

```php
$CFG->local_datacleaner_allowexecution = true;
```

You have to add the config item above to your config.php in each of the environments you
want the cleaner to run. DO NOT add that config setting to a Production environment!

```php
$CFG->local_datacleaner_allowcustomsql = true;
```

Add this one as well where the "Execute custom database query" cleaners (pre and post wash) must run:
without it they run no SQL and the wash says why. Sites upgrading from an earlier version that use those
cleaners must add it.

The post-wash SQL cleaner keeps one SQL text per Environment bar environment, under a key made of the
environment's name and a short hash of it, so two names that differ only in punctuation or accents never
share one; two environments with the same name still share one, and the settings page warns about it, so
give every environment a distinct name. Upgrading renames an older key only when a single environment maps to it; a key several
environments shared is left as it was and the upgrade prints it (read it with `admin/cli/cfg.php`). At the
end of a wash the SQL of the other environments is deleted, unless the matrix keeps the other environments'
values (`--reset` deletes it anyway). The SQL is split on semicolons outside quotes and comments; MySQL
executable comments (`/*! */`) are refused.

There are multiple 'cleaners' which process different types of data in Moodle.
Each one can be enabled individually and may have additional config settings.

You can find the DataCleaner configuration via the Moodle administration block:

`Site Adminstration > Plugins > Local plugins > Data cleaner`

### Sub-plugin options

Enable the sub-plugin options to clean the corresponding data area.

#### Cleanup core:

Enable this sub-plugin to clean core configuration settings. It also removes the site's OAuth 2 access
tokens and blanks the system account refresh tokens and the OAuth 2 issuers' client secrets (reconnect the
OAuth 2 services on the copy), deletes the site's registration with the sites directory (its token would let the copy
report in production's name) and the LTI access tokens, empties the passwords, secrets and WebDAV logins of the repository
and portfolio instances and the users' portfolio tokens, disables the AI providers, SMS gateways and payment gateways and empties their
configuration, empties the LTI shared secrets and consumer keys (tool types, activities, tool proxies,
enrol_lti tools, consumers and the LTI 1.1 secret kept per enrolled user) and deletes every user's login lockout
secret, pending backpack connection and Flickr token (re-enter those keys on the copy), replaces the LTI 1.3 signing keys of the External tool activity and of
Publish as LTI tool (`privatekey`/`kid` of `mod_lti`, `lti_13_privatekey`/`lti_13_kid` of `enrol_lti`) with new ones,
so partners that trust production's public key reject what the copy signs, and, unless "Keep messages and
notifications" is on, empties messages,
notifications and individual and self conversations (a group's conversation keeps its members). It always
removes the secrets of the site's own OAuth 2 server (Moodle as authorisation server): the signing and
encryption keys (`oauth2_private_key` and `oauth2_encryption_key` in `{config}`) and every row of
`oauth2_server_client_access_tokens`, `_refresh_tokens`, `_auth_codes`, `_granted_scopes` and `_secrets`, then
purges all caches so no web node keeps the old key files (the other nodes empty their local cache the next time they
use it). Otherwise anyone holding the copy's database could sign tokens production accepts. Core makes new
keys on first use; the clients and their redirect URIs stay, but without a secret: an administrator of the copy
issues each client a new one. A dry run prints row counts per table, never values, and purges nothing.

With "Delete muc file" on (the default) the cache configuration is deleted first, so the purges of the wash go through
Moodle's default stores and not through production's cache servers; the output names the stores. A copy with cache servers
of its own in that file must have them configured again, and emptied, after the wash, or keep the file by unticking the
setting.

#### Cron cleaner:

Enable this sub-plugin to clean duties relating to cron and scheduled tasks:

* Clean metadata for scheduled tasks, including locks, fail delays and start times.
* Clean the adhoc tasks queue.
* Reschedule tasks.
* Have a list of selected tasks that are run during a clean.

#### Remove config:

Enable this sub-plugin to clean configuration settings. This has its own Settings page.

What production once typed is also in the config changes log, in clear unless the setting is a password one. The cleaner
deletes the changes whose name or value the patterns match, the changes of every setting that holds a secret (by the rule
under "Secrets are masked"), the standard log's copy of them and the same items of the presets saved by Site admin
presets. Other log stores are not reached. A preset applied on production cannot be rolled back on the copy for those
settings.

#### Remove standard logs:

Enable to truncate the standard log table.

#### Remove users:

This will remove users who have not logged in for a specific number of days. This has its own Settings page.

Removing users and removing courses delete the user and course rows only; the rows that depend on them go
through references the wash guesses from the field names of every `install.xml` (a `userid` field references
`user.id`, and so on, down to the dependents of dependents). A field `install.xml` declares as a key to another table is
never one, and neither are the core fields that only share a name (a quiz slot's page number, a lesson's feedback switch);
a plugin outside core that keeps a number under the name of a table, with no key declared, can still be mistaken. The text
users wrote that sits behind another field name is followed from a list: assignment submissions and feedback, database
entries, feedback answers, individual wikis, grades, SCORM and H5P results; for a removed course, the workshop submissions
and assessments too. That list is
known and not guessed, so the check below does not apply to it; the user of an assignment submission, a wiki, a
feedback answer and a quiz, assignment or lesson override (with the reason a teacher wrote) is in
it too, because core stores none for a team, a collaborative wiki, a guest or a group's override, and enough of those would
fail the check. The calendar events and feeds of a course are in it as well: a personal one has no course.

Some user fields only name who made a row that belongs to a course, to the site or to somebody else, and are never followed:
the creator of a calendar event, a calendar feed, a scale, a tag, an admin preset or an event monitor rule, whoever acted
on an attempt at a question, the author of a forum discussion or post, whoever gave a rating, whoever edited a wiki page, the
author and the reviewers of a workshop submission, whoever uploaded a file and whoever added an RSS feed.
Those rows stay when that person goes. "Remove users" itself deletes, on every run, what is in them of a user who is gone:

- the calendar events and feeds that belong to nobody else (the personal ones, and the dates of the user's own overrides and
  extensions);
- the steps of the user's attempts at questions, the answers with every mark and comment on them. The marks and comments a
  removed teacher gave to a student who is kept stay. The summary of each answer (`question_attempts.responsesummary`)
  stays, without its attempt;
- the text, the attachments, the tags and the received ratings of the user's forum posts, and the title of the discussions
  the user started. The empty posts stay as removed ones, with the replies of the users who are kept (a reply keeps its own
  subject, which may repeat the title). The ratings a removed user gave to others stay;
- the title, the text and the files of the user's workshop submissions, with what reviewers and teachers wrote about them.
  The empty submissions stay with their grades, because the grade of a reviewer who is kept comes from them. The reviews a
  removed user gave to others stay with whoever received them, and so do the example submissions a removed teacher wrote;
- the files of the user's assignment submissions, individual wikis and attempts at questions, and every file of the account
  itself. Any other file stays, as course material does whoever uploaded it: that includes what the user attached to
  database entries, glossary entries, lesson essays and blog posts, although no page serves it once its entry is gone;
- the RSS feeds that no block shows any more, but the shared ones, which others may pick. A feed on a block of a course, or on
  the dashboard of somebody who is kept, stays whether it was shared or not.

The text of a page in a collaborative wiki stays whoever wrote it, as in a data deletion of Moodle; a user's individual wiki
goes whole. The guest account becomes the author of the forum posts, discussions, wiki versions and workshop submissions and
reviews that stay: Moodle does not show them without an existing one.

Each guess is checked against the data first: a
field whose values mostly match no row of the table it seems to reference is not taken for a reference (the
"Mismatch threshold" setting), and the rows of an accepted one that name a row already gone are deleted. On PostgreSQL
the accepted references become `ON DELETE CASCADE` foreign keys for the length of the wash, dropped again when it ends.
On MySQL, MariaDB and any other database the schema is not changed: after each of these two cleaners, the wash deletes the rows the references leave without their user,
course or parent row, and prints the count per table. On every database a row whose reference field is empty
(NULL or 0, as the user of a team submission) stays, and so do the rows of a field that was not taken for a reference.

#### Remove courses:

Remove courses older than a specific number of days and/or in specific categories. This has its own Settings page.

#### Scramble user data:

Enable this sub-plugin to anonymise user data. This has its own Settings page.

For every user, site administrators and the users kept by name included, it always removes web service
and REST tokens, private keys, mobile devices, password history and reset requests, linked OAuth 2 logins,
OAuth 2 and backpack tokens, backpack logins (the address and password typed for the provider, the site's own login
included, with the collections imported through them), and blanks the confirmation secret; none of them is needed to sign in on the
copy. MFA factors and secrets go for every user too, unless "Keep MFA factors of kept users" is on: on a copy
that enforces MFA, either tick it or turn `tool_mfa` off for that environment through the matrix, or the kept
administrators cannot sign in. Rows of users already deleted (on MySQL and MariaDB the users removal leaves
them) go as well. Unless "Keep profile data of cleaned users" is on, it also removes the cleaned users' custom
profile field values, profile picture description, pending email change and notification address.

What names a cleaned user beside the user id goes whatever that setting says: the author of the files (also of a file that
names no user, which a restore can leave), the SMS messages sent to them, their rows in the logs of old Moodle versions
(`log`, `mnet_log`) and their IP address in the standard log. The names of the files and the details of the events stay,
and an event can hold a username: enable "Remove standard logs" to remove them. Scrambled accounts never receive a kept user's alternate names,
department, institution, address or city. A dry run prints row counts per table, never values.

#### Clean grades:

Enable to delete grade history or replace with fake data. This has its own Settings page.

#### Replace URLs:

Enable to replace all occurrences of the production URL with another URL. This has its own Settings page. The post-wash
task runs it again, and any number of runs gives the same text, also when the copy's URL begins with production's
(`https://moodle.example.com.test.local`). The cleaner's own two URLs are never replaced.

#### Cleanup sitedata:

Clean orphaned files or replace with a generic file for the specific file type.

#### Cleanup email:

When a suffix has been configured in the settings, this will append that value to all emails (`.invalid`
when the setting is missing). There is also a regular expression field that will ignore users when appending
the suffix; it is checked against the database when saved. The address a user chose for notifications gets the suffix by
the same rules, since Moodle mails it instead of the account's when "Notification email override" is on. A setting left empty never unsets core's own.

Also this will allow you to configure following Moodle settings:
 - noemailever
 - divertallemailsto
 - divertallemailsexcept

#### Environment matrix:

**Notice**: A soft dependency on local_envbar is required for populating the available environments that can be configured.

This facilitates searching values in the {config} and {config_plugins} tables to allow setting those values. Useful for scrubbing API keys to prevent them calling home on a development environment.

The data cleaner `Production site URL` and the Environment bar `Production wwwroot` must both be set, and be the same.
If they are not, the matrix page displays a warning instead of the matrix, and the cleaner prints a warning.

On the production site, the production values of secrets (password settings, the admin presets
"sensible settings" list, names or values that look like secrets) and of settings forced in config.php
are redacted. Production values cannot be edited via the matrix. Values for non-production environments
are not redacted on the page; the wash output never prints a value.

At the end of every wash, the values saved for the other environments are deleted from the washed copy
(all of them when no environment has the copy's URL), unless "Keep the other environments' values" is on
in the matrix options. When the Environment bar has environments the matrix does not list yet, the matrix
page offers a button to update them. Values saved for environments removed from the Environment bar are
counted on the matrix page and can be deleted there. Saves and that deletion are recorded in the config
changes report by setting name and environment id, never by value. Off production, a password forced in
`config.php` is never shown or prefilled, and is found by its name only.

A CLI script exists to run the Environment matrix cleaner as a standalone operation.

```sh
sudo -u apache /usr/bin/php /<your_moodle_directory>/local/datacleaner/cleaner/environment_matrix/cli/matrix_replace.php --run
```

Like the main CLI script, it will not run on the production site, and it washes through the same
`clean::run_wash()`. The --force flag skips only the check of the production URL stored in the database
(see "Safeguards").

The --reset flag deletes the values saved for the other environments even when the matrix keeps them.

## Running

After installing and configuring DataCleaner, copy your database and optionally your site data to another Moodle instance.

From here run the cli script. On most modern Linux systems, this can be accomplished with:

```sh
sudo -u apache /usr/bin/php /<your_moodle_directory>/local/datacleaner/cli/clean.php --run
```

There are protections in place which prevent accidental running on this on your production system - which would of course be catastrophic!

### More options

Run the cli script with --help for more options:

```sh
sudo -u apache /usr/bin/php /<your_moodle_directory>/local/datacleaner/cli/clean.php --help
```

## Writing a cleaner

A cleaner can do almost anything. But they broadly fit into a few categories:

* A cleaner deletes data.
* A cleaner transforms data, by inserting random data or randomizing the existing data.

As a general rule for speed, all the data removal steps should be run first so we aren't wasting time
transforming them only to be deleted later. Each cleaner has a sort order which reflects this order; a good
rule of thumb is to use the `CONTEXT_` numbers, so `CONTEXT_SYSTEM` (10) cleaners run first, then
`CONTEXT_USER` (30) and so on.
