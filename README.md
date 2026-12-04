# Monolytics for WordPress

Official Monolytics plugin repository for WordPress.

Current status:

- PHP runtime, admin connection surface, auth/callback flow, and tests are in place
- local packaging script, CI package build, and the tag release workflows are in place
- WordPress.org-ready listing metadata is in place
- plugin approval and SVN access are in place
- the repository includes the initial WordPress.org listing asset pack
- the public WordPress.org listing is live at `https://wordpress.org/plugins/monolytics/`
- the plugin directory carries `1.1.5`, the last release of the retired flow; the source carries the placeholder version `0.0.0`, and the first tag release is `v1.6.0`

Canonical repo docs:

- `AGENTS.md`
- `CLAUDE.md`
- `docs/ai-spec/core.md`
- `docs/ai-spec/features/wordpress-plugin.md`
- `docs/ai-spec/playbooks/branch-pr-and-release-flow.md`
- `docs/ai-spec/playbooks/release-versioning.md`
- `docs/ai-spec/playbooks/wordpress-org-submission-pack.md`
- `docs/knowledge/source-map.md`
- `docs/runbooks/plugin-release-and-publication-evidence.md`

Repository scope:

- WordPress plugin implementation
- packaging and release automation
- WordPress-facing product/docs for the plugin

Out of scope:

- Monolytics Cloud/backend implementation
- canonical backend/API ownership for plugin-required endpoints

Cross-repo note:

- Cloud/backend contracts for this plugin still live in `monolytics/monolytics-app`
- if plugin work requires backend/API changes, deliver those changes in the Monolytics monorepo under a related GitHub issue and keep both issue/PR chains linked by URL

## Development

Common local commands:

- `brew install php composer` on macOS if the local machine does not already provide them
- `composer install`
- `composer test`
- `composer release:verify`
- `composer package:smoke`
- `composer package`

The declared runtime floor is PHP 7.4. CI packages on its final patch,
PHP 7.4.33, and separately verifies PHP 8.2.30 compatibility. CI uses an
immutable `setup-php` revision and a checksum-verified, job-local Composer
2.10.2; these versions change only in an intentional toolchain update.

Packaging output:

- `composer package` writes the unversioned installable zip to `build/monolytics-0.0.0.zip`; the source carries the placeholder version `0.0.0`
- the release package `build/monolytics-<version>.zip` is built only by the release workflow of a tag, which stamps the tag's version into it
- package smoke test validates both builds from a clean temporary copy and asserts the `monolytics/` root folder plus `monolytics.php` bootstrap

## Release Model

A release is a tag. Merging to `main` releases nothing.

- `pull_request`, `push` to `main`, and `workflow_dispatch` run `Build Plugin Package` as validation only: it builds the unversioned package, runs Plugin Check, installs the package on a disposable WordPress, and stores nothing
- the owner dispatches `Release Start` from `main`; after `Build Plugin Package` is green on that commit it creates the next immutable `vX.Y.0` tag (the first one is `v1.6.0`) and its GitHub Release with notes only
- `Release Staging` builds the package once for the tag, stores it in the organization's release archives bucket, installs it on a disposable WordPress, and runs the runtime smoke
- the owner dispatches `Release Production` on the tag; it publishes the very package staging stored to WordPress.org SVN, without rebuilding, in the `wordpress-org` GitHub environment, and can roll back to an older tag
- the version lives only in the tag: no commit carries it, and `CHANGELOG.md` is history up to `1.1.5`
- the `readme.txt` changelog entry of a release is generated from the `feat` and `fix` pull request titles merged since the previous release

The flow is in `docs/ai-spec/playbooks/branch-pr-and-release-flow.md`; the owner's steps and their evidence are in `docs/runbooks/plugin-release-and-publication-evidence.md`.

Release configuration the workflows read:

- variables `RELEASE_ARCHIVES_BUCKET` and `RELEASE_ARCHIVES_S3_ENDPOINT`, secrets `RELEASE_ARCHIVES_S3_ACCESS_KEY_ID` and `RELEASE_ARCHIVES_S3_SECRET_ACCESS_KEY`; they are provisioned from the Monolytics infrastructure repository and must exist before the first tag release
- secrets `WPORG_PLUGIN_SLUG`, `WPORG_SVN_USERNAME`, and `WPORG_SVN_PASSWORD` for WordPress.org publication
- secret `SENTRY_AUTH_TOKEN` and variables `SENTRY_ORG` and `SENTRY_PROJECT_WORDPRESS_PLUGIN` for the optional Sentry release

No release-specific PAT is required: every workflow uses the built-in `${{ github.token }}`.

Optional WordPress.org listing assets can live in `.wordpress-org/assets/` and are synced to the WordPress.org `assets/` directory when Release Production publishes a tag.

Use `.wordpress-org/assets/README.md` as the canonical filename and screenshot blueprint for those assets.

If listing assets or `readme.txt` changed after the last release, merge those changes first; they reach WordPress.org with the next release tag.

Owner decisions that sit outside repository automation:

- starting a release and running production on its tag
- verifying the Release Production log and the live listing after publication
