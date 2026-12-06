# Newsletter Publisher

A WordPress plugin for publishing multilingual newsletter issues on the website and sending them as email. Issues and events are WordPress content, rendered through a shortcode or the Newsletter block.

## Features

- Multilingual issues, events, categories and interface strings.
- Site-language or back-to-back language display, configurable per content type.
- Native accordion layout, category ordering, date ranges and attachments.
- Per-issue email composition from **Newsletter → Email**.
- Choose email languages, primary language, title/description separators and optional language labels.
- Plain-text email by default, with optional minimal HTML.
- Preview, copy and download the rendered email for manual sending.
- Sends with WordPress `wp_mail()`. Install and configure an SMTP or email delivery plugin for reliable transport; the plugin does not configure mail transport.

## Local WordPress test server

The repository includes a Docker Compose stack with WordPress 6.8, PHP 8.5, MySQL 8.4, WP-CLI, Polylang and Mailpit. WordPress is installed automatically, the plugin is activated on first start, and Polylang is configured with English (`en`, default) and Finnish (`fi`).

### Requirements

- Docker Engine with Compose v2
- Ports `8090` and `8025` available locally

### Start the server

```bash
cp .env.example .env
docker compose up -d
docker compose logs -f wp-setup
```

The defaults work without copying `.env`, but copying it makes local overrides explicit.

Once the setup log reports `Ready: http://localhost:8090/wp-admin`, open:

- Site: <http://localhost:8090>
- Admin: <http://localhost:8090/wp-admin>
- Username: `admin`
- Password: `adminpass`

The plugin is installed from the repository and activated automatically.

### Language switching with Polylang

The local stack installs and activates Polylang with English (`en`, default) and Finnish (`fi`). It is only part of the Docker test environment; it is not bundled with the plugin.

- Add the **Language Switcher** block to a page, or use the language switcher in the admin bar while logged in.
- Set **Newsletter → Settings → Display mode** to **Site language** to render only the current Polylang language. **Stacked** mode shows all configured languages in one view.
- The current local test site includes a page at <http://localhost:8090/newsletter-test/> and its Finnish translation at <http://localhost:8090/fi/uutiskirje-testi/>. These are ordinary pages and are not recreated after `docker compose down -v`.

### Email testing with Mailpit

The stack includes [Mailpit](https://mailpit.axllent.org/), which catches every email WordPress sends. Nothing is delivered to real recipients.

- Mailpit UI: <http://localhost:8025> (change with `MAILPIT_UI_PORT`)
- Covers all `wp_mail()` calls from the site and from WP-CLI, including issue sends from **Newsletter → Email**.
- The transport is configured by the dev-only must-use plugin `docker/mu-plugins/nlwp-mailpit.php`, which is mounted into the container. It is not part of the plugin.

Quick check from the command line:

```bash
docker compose run --rm --entrypoint wp wp-setup eval 'var_dump( wp_mail( "test@example.test", "Mailpit check", "Hello" ) );'
```

### Hot reload

The repository is bind-mounted read-only at:

```text
/var/www/html/wp-content/plugins/newsletter-wp-plugin
```

Changes to PHP, CSS, JavaScript and templates on the host are visible in the container immediately. PHP changes apply on the next request. Refresh the browser after changing CSS or JavaScript; use a hard refresh if the browser has cached an asset.

No container restart or asset build step is required.

### WP-CLI

Run WP-CLI inside the test environment with the setup service:

```bash
docker compose run --rm --entrypoint wp wp-setup plugin list
docker compose run --rm --entrypoint wp wp-setup option get siteurl
```

### Tests

The plugin has a PHPUnit integration suite in `tests/`, built on the WordPress test library. Each test runs against real WordPress with its own fixtures, and the database is rolled back after every test.

Run it locally with Docker:

```bash
bin/test.sh                          # latest WordPress
bin/test.sh --filter EmailRenderer   # one test class or method
WP_VERSION=6.4 bin/test.sh           # a specific WordPress version
```

The script starts a throwaway MySQL container (`test-db`, on tmpfs) and a PHP 8.5 runner, both under the `test` Compose profile. It installs the Composer dev dependencies into `vendor/` and runs PHPUnit. Your local dev site and its database are not touched.

To test every supported WordPress version locally, run the matrix:

```bash
make test-matrix                     # every minor version from 6.4 to 7.1
make test-matrix VERSIONS="6.9 7.1"  # only these versions
bin/test-matrix.sh 6.4 7.1 -- --filter Updater   # with PHPUnit options
```

It runs `bin/test.sh` once per version, about 15 seconds each, and prints a table with the exact WordPress version installed, the result and the time. Full output is in `tmp/test-matrix/<version>.log`. It exits with an error if any version fails, and leaves `vendor/` on the latest WordPress afterwards. Composer downloads are cached in `tmp/composer-cache`, so only the first run downloads each WordPress version. When a new WordPress version comes out, add it to `DEFAULT_VERSIONS` in `bin/test-matrix.sh` and run the matrix. If it passes, copy the exact version it prints (for example `7.1.5`) into `Tested up to` in `readme.txt`. Sites read that value from the release's readme, and WordPress shows "Not tested" for any WordPress version above it.

GitHub Actions runs the suite on WordPress 6.4 (the declared minimum) and the latest release for every push and pull request. The plugin zip is built, and a tagged release is published, only when both pass. The workflows are split by purpose:

- `.github/workflows/test.yml`: the PHPUnit suite. Other workflows call it, and you can also start it by hand.
- `.github/workflows/build.yml`: runs the tests, then lints and builds the plugin zip. Runs on pushes to `main` and on pull requests.
- `.github/workflows/publish.yml`: publishes a GitHub release when a `v*` tag is pushed.

When you push a `v*` tag, the workflow first checks that the tag matches the plugin `Version` and the readme `Stable tag`. If main already built and tested the same commit, the release reuses that run's zip and skips the tests and build. Otherwise, for example when the tag points at a commit main never built, or that build's artifact has expired (90 days by default), the full pipeline runs.

Shared fixtures live in `tests/TestCase.php`: English and Finnish, two categories, three events and a November issue, created through the real editor save handlers. Email tests extend `tests/EmailTestCase.php`, which adds email settings.

### Logs and debugging

WordPress debug logging is enabled and written inside the container:

```bash
docker compose exec wordpress tail -f wp-content/debug.log
```

Container logs:

```bash
docker compose logs -f wordpress
docker compose logs -f db
```

WordPress 6.8 can log PHP 8.5 deprecation notices from WordPress core itself. When diagnosing plugin issues, filter the log for `newsletter-wp-plugin` paths.

### Stop and reset

Stop the containers while keeping the database and uploads:

```bash
docker compose down
```

Start them again:

```bash
docker compose up -d
```

Reset the site completely, including the database, WordPress files and uploads:

```bash
docker compose down -v
docker compose up -d
docker compose logs -f wp-setup
```

The named volumes are `nlwp-dev_db_data` and `nlwp-dev_wp_data`. `docker compose down -v` deletes both.

### Change the port

Edit `WP_PORT` in `.env`, then restart:

```bash
docker compose up -d
```

The setup service updates WordPress `home` and `siteurl` to match the new port. The admin credentials and existing content are preserved.

### Configuration notes

- Initial site and admin details are read from `.env` only when WordPress is first installed.
- Changing `WP_ADMIN_USER` or `WP_ADMIN_PASSWORD` after installation does not change the existing account. Reset the volumes or update the user through WordPress/WP-CLI.
- WordPress core and uploads are stored in the `wp_data` volume, so changing the WordPress image tag does not replace an existing core install. Use `docker compose down -v` for a clean install.
- The plugin mount is read-only, so WordPress cannot modify the repository files.

### Legacy event import (temporary)

Settings → Advanced has a "Legacy events" section for moving events from the old newsletter system. Upload the `legacy-events.jsonl` dump (see `tmp/legacy-event-import/`), check the preview dialog and import the selected events. Already imported events (matched on the `_nlwp_legacy_event_id` meta) are skipped.

When it's no longer needed, delete `includes/class-legacy-import.php` and `tests/LegacyImportTest.php`, and remove the lines marked `TEMPORARY` in `newsletter-wp-plugin.php`, `includes/class-plugin.php`, `includes/class-settings-page.php`, `assets/js/admin.js` and `assets/css/admin.css`.

## Releasing

### From GitHub

1. Add a `= X.Y.Z =` changelog section for the new version to `readme.txt`, then commit and push it to `main`.
2. Open **Actions → Release → Run workflow** and choose **new version** with a bump (patch, minor, major), or type an exact version.

The workflow (`.github/workflows/release.yml`) does the following:
- checks that the tag doesn't exist yet and that the changelog section is there;
- bumps the version everywhere, the same as `make bump`;
- commits "chore: release vX.Y.Z" to `main` as `github-actions[bot]`, creates the tag, and pushes both together;
- runs the Publish workflow for that tag, which tests, builds and creates the release.

To rebuild an existing release, for example to replace a broken zip or update its notes after editing the changelog, run it with **republish existing tag** and the tag (e.g. `0.4.1`) in the version field. The tag and version don't change; the release's zip and notes are replaced.

This needs **Settings → Actions → General → Workflow permissions** set to *Read and write*, and no branch protection rule that stops `github-actions[bot]` pushing to `main`. The release commit is pushed by the workflow, so GitHub doesn't start a separate Build run for it; the Publish run tests and builds it instead.

### Locally

1. Run `make bump` and choose 1 (major), 2 (minor) or 3 (patch), or type a version. `make bump VERSION=patch` (or `major`, `minor`, `1.2.3`) skips the menu. This updates `NLWP_VERSION` and the plugin header in `newsletter-wp-plugin.php`, `Stable tag` in `readme.txt`, and `Project-Id-Version` in the `.pot` file.
2. Add a `= X.Y.Z =` changelog section for the new version to `readme.txt`. The GitHub release uses this section as its notes, and Publish fails early if it is missing. Preview it with `bin/changelog.sh X.Y.Z`.
3. Commit, push, and tag the commit with `vX.Y.Z`, then push the tag. Pushing the tag starts the Publish workflow.

### Updates on installed sites

Installed sites get the new version as a normal plugin update from the GitHub release (the plugin's `Update URI` header points at this repository; see `includes/class-updater.php`). Sites see a new release the next time WordPress checks: on its own within 12 hours, within an hour of opening the Plugins screen, or right away with **Dashboard → Updates → Check again**. The update shows as tested up to the `Tested up to` version in that release's `readme.txt`. Automatic updates can be turned on per site with **Enable auto-updates** on the Plugins screen. This needs the repository to stay public and each release to have the `newsletter-wp-plugin.zip` asset, which the Publish workflow adds.

`make` with no target lists the other shortcuts (`make test`, `make build`).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE) for the full text.
