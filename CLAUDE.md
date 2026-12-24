# Claude instructions for `local_datacleaner`

This file is auto-loaded as context whenever Claude works in this plugin's directory tree.
**Fleet-wide standards live in `~/dev/CLAUDE.md`**; not repeated here. This file keeps what is true
for this plugin, as rules with a one-line reason each; keep it under ~250 lines.

Plugin context: a Moodle **local** plugin ("Data cleaner") with 19 `cleaner_*` subplugins under
`cleaner/`, and a **fork** of `catalyst/moodle-local_datacleaner`. It washes a refreshed copy of a
production site from the CLI: deletes users, courses, grades, logs, files and configuration, scrambles
personal data, swaps URLs and settings per environment. **It is destructive by design.** Own tables:
`cleaner_environment_matrix`, `cleaner_environment_matrixd` (may hold secrets) and
`cleaner_scheduled_tasks`, all in subplugins; no capabilities (pages need `moodle/site:config`); null
privacy provider; `local_envbar` is an optional soft dependency. Supports Moodle **5.3 only**
(`$plugin->requires = 2026100500`, `$plugin->supported = [503, 503]`, in the root and every subplugin),
hence PHP 8.3+. CI is the fleet's reusable workflow, one job per supported branch in
`.github/workflows/ci.yml`: **update those jobs when `supported` changes**. Mounted at `local/datacleaner`
on m503, m503b and the mini cluster (`plugins.conf`, `auto` from `$plugin->supported`).

**Read `FORK.md` before touching any file upstream also owns**: branch roles, the sync procedure and
the patch ledger live there, and a change to an upstream file without a ledger row is lost at the next
sync.

## Agent orchestration budget (fleet rule, repeated here on purpose)

Section 6 of `~/dev/CLAUDE.md` (`moodle-dev/CLAUDE.fleet.md`) is the authority and says why.
This short copy reaches sessions that do not load that file: cloud sessions and checkouts
outside `~/dev`. Every subagent gets the model and effort of its role from its agent
definition, and none runs on the session model.

| Role | model | effort | agent |
|---|---|---|---|
| Mechanical sweeps, greps, renames, counts, log reading | `haiku` | `medium` | `fleet-sweeper` |
| Checklists against evidence (handoff counts, spec lines against a sweep log, lang lockstep) | `haiku` | `high` | `fleet-checker` |
| Readers, measurers, graders | `sonnet` | `medium` | `fleet-reader` |
| Refuters and verifiers of a blocking finding | `sonnet` | `high` | `fleet-verifier` |
| Well-scoped implementation (established cause, settled design, written recipe) | `sonnet` | `medium` | `fleet-fixer` |
| Non-trivial implementation (open design, several files, long tasks) | `opus` | `medium`, `high` for tier 3 | `fleet-implementer` |
| Consolidators, critics, estimators, ADR and documentation drafters | `opus` | `medium` | `fleet-synthesist` |

- Launch the `Agent` tool with `subagent_type: "fleet-*"`; the definition carries the role's
  model and effort (`mdl claude-setup` installs them). Where they are not installed, pass
  `model` and `effort`. Aliases only; never `fable`; raise an implementer to `high` for a tier-3
  change (SQL, upgrade steps, privacy, web services, authentication, capabilities, file serving),
  to `xhigh` only for a long-horizon task whose prompt says why; never `xhigh`/`max` on Sonnet or
  Haiku.
- No long command inside a subagent: `mdl ci --matrix`, `mdl mutate` and Behat run from the
  main session in a background Bash command; a subagent runs the fast gate its prompt names and
  reports the command with its counts.
- Workflows only on the user's opt-in, every `agent()` with `agentType: 'fleet-*'`, under 10
  agents. Advisor off by default.
- Check once, in proportion: the tests of what you changed once, the tier's gate once on the
  final head, no benchmark or re-run of a passing test unless asked. Checks a rule requires
  (refusal tests, mutation sweep) stay, and a tier-3 change or a bug that is hard to reproduce
  gets as much checking as it needs.
- Do what was asked; list other work worth doing at the end and leave it alone. The same defect
  at a sibling is part of the fix.
- Think independently: another agent's finding or objection is a claim to check against the
  source, not an order, and only the owner authorises a commit, a push or a merge.

## Commands

```sh
mdl ci moodle-local_datacleaner --branch MOODLE_503_STABLE   # one full leg
mdl ci moodle-local_datacleaner --matrix                     # tier-3 gate; at home one leg per host
mdl phpunit m503 local_datacleaner                           # root tests only; each subplugin: mdl phpunit m503 cleaner_<name>
# mdl ci / GitHub CI read the tracked phpunit.xml, whose one suite covers tests/ and every cleaner/*/tests;
# a new subplugin with tests needs its directory added there. Never run util.php --buildcomponentconfigs
# on a stack: it overwrites that file.
mdl grunt m503 local/datacleaner/cleaner/environment_matrix  # needs MDL_GRUNT_SRC=<repo>/cleaner/environment_matrix
```

In a Claude Code cloud session none of `mdl`, the stacks or `~/dev/CLAUDE.md` exist. The cloud
environment's setup script (`moodle-dev/cloud/setup.sh`) installs `moodle-plugin-ci` and the `mpci`
runner instead: `mpci` runs every gate on the highest branch in `ci.yml`, `mpci --branch <branch>`
another one, `mpci --reuse --only phpunit --filter <test>` iterates. It cannot run Behat, PHP 8.4 or
MariaDB, so the owner runs the gate the change's tier asks (fleet `CLAUDE.md` section 4) before
merging: push a branch, open the pull request, leave the merge to them. See `moodle-dev/cloud/README.md`.

## Code layout

```
classes/                      clean (run_wash), lib (production URL), plugininfo/cleaner, table_scrambler, task/postwash
cli/clean.php                 the wash (--run, --dryrun, --force, --run-pre-wash, --run-post-wash)
cli/lib.php                   safety_checks(): the three safeguards, shared with the post-wash task
index.php, settings.php       management page and admin tree (every cleaner adds its own settings page)
db/subplugins.json            the only subplugin declaration 5.3 reads (db/subplugins.php must not exist)
cleaner/<name>/               one cleaner: version.php, settings.php, classes/clean.php, lang/{en,pt_br}, tests
cleaner/environment_matrix/   own tables, page, CLI and AMD module (amd/build is tracked)
cleaner/scheduled_tasks/      own table and form
lang/{en,pt_br}               root strings; every subplugin has its own pair
FORK.md                       branch model, sync procedure, patch ledger
```

## Architecture gotchas

- **Never run a wash on a stack.** No stack sets `$CFG->local_datacleaner_allowexecution` and the
  post-wash task ships disabled, so the plugin is installed on m503, m503b and the mini cluster but
  inert. **Never set that flag on a shared stack**, never pass `--force` outside a throwaway database,
  and test the cleaners through PHPUnit (the tests build the classes directly).
- **Safeguards: one rule, `lib::get_unsafe_reasons()`**, applied by every door and again inside
  `clean::run_wash()`: a valid production URL (pinned in `config.php` as
  `$CFG->local_datacleaner_original_wwwroot`, else `$CFG->original_wwwroot` decoded strictly), `$CFG->wwwroot`
  not that URL nor `local_envbar`'s, and the flag set in `config.php` (read from `$CFG->config_php_settings`).
  `--force` skips only the stored-URL check (a pin never hides a stored URL equal to this site). Sites are
  compared by host and port only (`lib::same_site()`): a copy must live on another host. A refused run writes
  no log, config log row or `lastwash`. Writes of the stored URL go through `lib::set_original_wwwroot()`;
  `index.php` records it only from a POST button.
  `tests/every_entry_script_test.php` lists the doors. Any change near them is a security change: load
  `secure-by-design` first.
- **Cascade discovery guesses by field name** (`schema_add_cascade_delete`): a wrong guess deletes rows of kept courses.
  A field declared as a key elsewhere is skipped, an undeclared false one goes in `NOT_FOREIGN_KEYS`, and a reference to
  users' text the names miss, or that core leaves at 0 or NULL (a team, a guest, a group's override, the course of a personal
  event), in `CONTENT_REFERENCES`. A user field that
  only names whose act made the row (`event.userid`, `event_subscriptions.userid`, `question_attempt_steps.userid`,
  `scale.userid`, `forum_posts.userid`, `rating.userid`, `wiki_pages.userid`, `files.userid`) goes in `NOT_FOREIGN_KEYS`, and the users
  cleaner deletes a removed user's own rows itself (`delete_own_rows()`), asking for a module's tables before it names them
  (`has_tables()`): a site may have uninstalled any. A question attempt is judged by the owner of its quiz attempt, never by its first step alone: a
  teacher who updates it to another question version starts it again. What a removed user wrote among others (forum, shared
  wiki, workshop) stays under the guest account, never under a user who does not exist: core inner-joins or type-hints the author.
  Never "every declared key", which would cascade through
  `createdby` and `categoryid`. `cascade_core_schema_test` replays the rule over core and `credential_columns_test` lists
  core's credential columns: after a core update a red one asks for a decision, not for a longer list by reflex.
- **`local_envbar` only through `\core\di::get(local\envbar::class)`**: tests replace it with
  `tests/fixtures/fake_envbar.php`; a direct `envbarlib` call fatals on a site without it.
- **`db/subplugins.php` must not exist**: 5.3 throws a coding exception when it exists without the JSON
  file, and the JSON is the only declaration.
- **Lang ids**: description strings are `<key>_desc` (fleet rule); `lang/en` and `lang/pt_br` stay
  sorted and in lockstep in the root and in each of the 19 subplugins. `lang/pt_br` and `cleaner/*/lang/pt_br`
  ship (never export-ignored).
- **Matrix values are secrets.** `cleaner_environment_matrixd.value` holds settings copied from
  production; page redaction applies on the production site only (an editable field must not post the
  mask back). Never log or export them: the wash prints `local\secrets::MASK` instead, and deletes the
  other environments' rows unless `keepotherenvironments` is on.
- **Cluster-first**: the wash writes under `$CFG->dataroot`; the flag is per node; the post-wash task
  may run on a fresh cron container, so it re-runs the safety checks every time.
- **Upstream attribution**: keep upstream `@author` and `@copyright` lines in upstream files; new files
  carry `@copyright 2026 Anderson Blaine` and no `@author`.

## When in doubt

Follow the patterns in existing files and keep upstream's files as upstream wrote them unless a
ledger row in `FORK.md` says otherwise.
