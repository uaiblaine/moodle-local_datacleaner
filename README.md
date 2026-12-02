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
    settings, of the admin presets "sensible settings" list and of settings forced in `config.php` are
    redacted; values entered for other environments are stored as typed. Treat database backups and
    copies of this table as sensitive.
  - `cleaner_scheduled_tasks` (subplugin `cleaner_scheduled_tasks`): the scheduled tasks selected to be
    disabled during a wash (the task's id and when the selection was saved).

  The rest of the state is core configuration (the saved production URL `original_wwwroot` and the
  settings below) and core caches (`courses` and `schema`, cleared with the cache purge).
- **Capabilities.** None declared. Every page (the management page, each cleaner's settings page and the
  environment matrix and scheduled-tasks forms) requires `moodle/site:config`, through the admin pages.
- **Settings.** Under Site administration > Plugins > Local plugins > Data cleaner > General settings:
  `local_datacleaner/original_wwwroot` (Production site URL, stored base64-encoded so a database-wide
  search and replace of the URL leaves it intact), `local_datacleaner/mismatch_threshold`
  (Mismatch threshold, a percentage) and `local_datacleaner/enable_postwash` (Enable postwash). Each
  cleaner has its own settings page and an enabled flag (`cleaner_<name>/enabled`); a cleaner whose flag
  is off does not run.
- **Scheduled tasks.** `local_datacleaner\task\postwash` ("Data cleaner postwash task", 02:00 on
  Sundays) re-runs the post-wash cleaners on a washed site. It ships **disabled**. A post-wash run from
  the CLI enables it when `enable_postwash` is on; it disables itself after a run once that setting is
  off. It runs the same safety checks as the CLI.
- **Dependencies.** None required. `local_envbar` is an optional soft dependency: the environment matrix
  and the per-environment SQL of the post-wash SQL cleaner list the environments it defines, and the
  matrix page asks for it when it is missing. The URL replacement cleaner uses its production URL when
  available.
- **Safeguards.** Washing is refused unless all three hold (`cli/lib.php`, `safety_checks()`, and
  `classes/lib.php`):
  1. a production site URL has been saved (it is saved the first time an administrator opens
     `local/datacleaner/` on the production site, and on install);
  2. `$CFG->wwwroot` is not that URL;
  3. `$CFG->local_datacleaner_allowexecution` is set to a true value **in `config.php`** (a value kept in
     the database does not count).

  The scripts are command-line only (there is no web interface that washes). The post-wash scheduled
  task runs the same checks and throws when they fail. The `--force` flag of `cli/clean.php` and of the
  environment matrix script skips these checks, so it must never be given on a production site. Never set
  the `config.php` flag on a production site or on a stack shared with others.
- **Personal data.** The plugin stores none (it declares a null privacy provider). It deletes and
  scrambles personal data (users, grades, logs, completion, e-mail addresses, files) on the copy it
  washes.
- **Several web nodes.** The `config.php` flag is per node: set it only on the nodes of the washed
  environment, and run the CLI on one node. The wash also deletes and replaces files under `$CFG->dataroot`
  (orphaned, cached, temporary and backup files, placeholder files and the MUC configuration file), so
  on a shared dataroot it affects every node, and the shared dataroot must belong to the copy, not to
  production.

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

* It can only be run from the CLI. There is no GUI.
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

There are multiple 'cleaners' which process different types of data in Moodle.
Each one can be enabled individually and may have additional config settings.

You can find the DataCleaner configuration via the Moodle administration block:

`Site Adminstration > Plugins > Local plugins > Data cleaner`

### Sub-plugin options

Enable the sub-plugin options to clean the corresponding data area.

#### Cleanup core:

Enable this sub-plugin to clean core configuration settings.

#### Cron cleaner:

Enable this sub-plugin to clean duties relating to cron and scheduled tasks:

* Clean metadata for scheduled tasks, including locks, fail delays and start times.
* Clean the adhoc tasks queue.
* Reschedule tasks.
* Have a list of selected tasks that are run during a clean.

#### Remove config:

Enable this sub-plugin to clean configuration settings. This has its own Settings page.

#### Remove standard logs:

Enable to truncate the standard log table.

#### Remove users:

This will remove users who have not logged in for a specific number of days. This has its own Settings page.

#### Remove courses:

Remove courses older than a specific number of days and/or in specific categories. This has its own Settings page.

#### Scramble user data:

Enable this sub-plugin to anonymise user data. This has its own Settings page.

#### Clean grades:

Enable to delete grade history or replace with fake data. This has its own Settings page.

#### Replace URLs:

Enable to replace all occurrences of the production URL with another URL. This has its own Settings page.

#### Cleanup sitedata:

Clean orphaned files or replace with a generic file for the specific file type.

#### Cleanup email:

When a suffix has been configured in the settings, this will append that value to all emails.
There is also a regular expression field that will ignore users when appending the suffix.

Also this will allow you to configure following Moodle settings:
 - noemailever
 - divertallemailsto
 - divertallemailsexcept

#### Environment matrix:

**Notice**: A soft dependency on local_envbar is required for populating the available environments that can be configured.

This facilitates searching values in the {config} and {config_plugins} tables to allow setting those values. Useful for scrubbing API keys to prevent them calling home on a development environment.

The data cleaner `Production site URL` and the Environment bar `Production wwwroot` must both be set, and be the same.
If they are not, the matrix page displays a warning instead of the matrix, and the cleaner prints a warning.

On the production site, the production values of secrets (password settings and the admin presets
"sensible settings" list) and of settings forced in config.php are redacted. Production values cannot be
edited via the matrix. Values for non-production environments are not redacted.

A CLI script exists to run the Environment matrix cleaner as a standalone operation.

```sh
sudo -u apache /usr/bin/php /<your_moodle_directory>/local/datacleaner/cleaner/environment_matrix/cli/matrix_replace.php --run
```

Like the main CLI script, it will not run on the production site. The --force flag skips these safety checks.

An additional CLI flag has been implemented. --reset.

This flag will purge all other saved environment configuration so that the new instance only has one set of environment data.
Note that --force --reset on the production site will purge all saved environment configuration.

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
