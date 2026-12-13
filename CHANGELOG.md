# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- The core-feed run lock no longer lets two runs in at once. It was a transient read and then set, so two runs could both pass the check, and a run that overran the ten-minute expiry deleted the lock of the run that took over. It is now one options row with an expiry and a random token, taken with a single `INSERT IGNORE`. An expired lock is taken over by deleting exactly the expired value, and a run releases only the value it wrote. Uninstall removes the row and the old transient (#15).
- README: the Composer install now works while the Packagist listing is pending. It adds the GitHub repository as a `vcs` source with `"no-api": true`, so no GitHub token is needed, and gives the steps that put the plugin in the site's plugins folder rather than `vendor/`: allowing and requiring `composer/installers`, and `installer-paths` when `composer.json` is not in the WordPress root (#5).
- README: the install without Composer pointed to a release zip that is not attached to any release. It now says to download the release's source archive and rename the folder it unpacks to `feed-rules`.
- `examples/benchmark.php` loads the plugin's own autoloader instead of `vendor/autoload.php`, so it runs from a git clone without `composer install`, as the README implied.

## [0.1.0] - 2026-11-14

### Added

- Entry filter `feed_rules_filter_item` and apply action `feed_rules_apply_to_post` for any importer.
- Keyword lists with Unicode whole-word matching, phrases, trailing-`*` prefixes, `any` and `all` modes, case and accent switches.
- Regular expression conditions with flag validation, compile checks and fail-open run-time errors.
- URL prefix conditions matched on host label and path segment boundaries.
- Actions: exclude, include, keep (beats every exclude), categorise (append or replace), tag and author.
- Rule states off, test and live; new rules start in test.
- Source category, author name and source key mapping tables; optional copying of source tags.
- Recent-items store (newest 100 per importer by default) and per-rule daily counters.
- Test screen over recent items and pasted samples, with CSV download; nothing is written by a test run.
- Reference adapter for WordPress core feeds that creates drafts or pending posts.
- Adapter interface and registry.
- WP-CLI commands: list, status, test, export, import, run-feeds, reset-errors.
- Uninstall that removes options, the table, the cron events and the plugin's post meta.

[Unreleased]: https://github.com/IndianOpinion/feed-rules/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/feed-rules/releases/tag/v0.1.0
