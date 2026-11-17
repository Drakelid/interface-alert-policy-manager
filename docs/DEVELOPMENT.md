# IAPM Development

IAPM is a Laravel package discovered by Composer. The provider registers LibreNMS hooks, routes, migrations, commands, views, and scheduler entries. Controllers validate and delegate; policy/context/suppression/template/transport services contain business logic. Models reference plugin tables while LibreNMS core models remain dependencies.

## Registration and enablement

Migrations, views, commands, routes, and scheduler entries are registered unconditionally, because the `plugins` table does not exist during the first `php artisan migrate` and the scheduler is resolved during application boot. Enablement is enforced where it is observable instead:

- Browser and ingestion routes carry the `EnsurePluginEnabled` middleware and return `404` while the plugin is disabled.
- `iapm:reconcile`, `iapm:process-actions`, and `iapm:cleanup` use the `SkipsWhenPluginDisabled` trait and exit successfully without acting.

Never make route or migration registration depend on database state read at boot.

## Extension points

Add a transport by implementing `NotificationTransport`, registering it in `TransportManager`, providing encrypted configuration validation, SSRF restrictions, HTTP fakes, and redaction tests. Add an assignment type by extending `AssignmentType`, its specificity, resolver matching, request validation, preview query, and precedence tests. Never reorder existing migration history; add a new reversible migration.

Message placeholders come from `TemplateContextBuilder`. `SafeTemplateRenderer` supports substitutions plus its own constrained `{{#if placeholder}}`, `{{else}}`, `{{/if}}`, `==`, `!=`, `contains`, `not contains`, and `&&` grammar; it never evaluates PHP or Blade. `&&` combines up to 10 requirements and requires every one to match. For `device_groups`, contains tests exact membership; equality accepts either the complete formatted value or one exact member. It throws on unknown placeholders even in an unselected branch, so a new placeholder must be added to the builder (both `forIncident()` and `forPreview()` go through the same map) and to the README list. `TemplateRenderingTest` asserts that every documented placeholder resolves.

SMS destinations use `SafeTemplateRenderer::render()`, then `SmsContentFilter`, and send the complete filtered output. The dispatcher owns filtering so actions, digests, simulations, retries, and destination tests share one path while generic webhooks remain untouched. Never add truncation or segment enforcement; final length and segmentation belong to the configured SMS gateway. Keep the exact long-message and SMS-only filter regressions when changing delivery.

## Tests

Two suites, one PHPUnit configuration:

| Suite | Location | Needs LibreNMS |
| --- | --- | --- |
| `unit` | `tests/Unit` | no |
| `integration` | `tests/Feature`, `tests/Command` | yes |

The `unit` suite covers pure services (policy precedence helpers, receiver resolution, suppression, safe template rendering, redaction, URL guarding) and runs against the package's own dependencies:

```sh
composer install
vendor/bin/phpunit --testsuite unit
```

The `integration` suite boots the LibreNMS application, runs one `migrate:fresh` against the isolated `DB_TEST_*` MariaDB database, then wraps each test in a rollback transaction. It exercises ingestion, policy resolution, delivery, authorization, migration round-trips, and every Artisan command. It requires the package to be installed into a LibreNMS checkout. `tests/bootstrap.php` locates that checkout via `LIBRENMS_ROOT`, then a sibling `../librenms` directory, then the vendor install path:

```sh
LIBRENMS_ROOT=/opt/librenms vendor/bin/phpunit --testsuite integration
```

`IntegrationTestCase` calls `Http::preventStrayRequests()` and every transport test uses `Http::fake()`. Tests must never resolve or contact the production gateway; SMS destinations in tests point at `127.0.0.1` with `allow_private_networks` enabled so `UrlGuard` performs no DNS lookup.

## Checks

Expected checks with PHP 8.2+ and package development dependencies available:

```sh
composer validate --strict
vendor/bin/pint --test
vendor/bin/phpstan analyse
vendor/bin/phpunit --testsuite unit
LIBRENMS_ROOT=/opt/librenms vendor/bin/phpunit --testsuite integration
php artisan iapm:install-check
```

CI resolves and runs the quality set separately for Laravel 12 on PHP 8.2–8.5 and Laravel 13 on PHP 8.3–8.5. Each quality job overrides `config.platform.php` to its matrix PHP version; the default 8.2.0 platform intentionally retains the Laravel 12 development baseline. Testbench 10 supports Laravel 12 and Testbench 11 supports Laravel 13. The integration matrix installs test tooling on PHP 8.5, then runs the migration round-trip with the feature/command suite inside LibreNMS 26.7.0 and 26.11.0 Docker images, each using its own framework and PHP runtime. These are configured CI targets; verify the workflow results before releasing compatibility changes. The level-5 `phpstan-baseline.neon` contains only line-specific Larastan limitations from analyzing this package outside a booted LibreNMS application: dynamically registered `iapm::` Blade view names and nullable Eloquent relation/cast properties that Larastan models as non-null. It does not use identifier-wide or regex-wide ignores. New errors fail CI, and baseline entries must be removed when upstream typing improves rather than added to hide regressions.

For scale work, run `tools/loadtest/seed.php` and `loadtest.php` on a staging clone and record the scale, SQL timings/plans, query count, peak memory, resolver batch, and optional reconcile/action timings. A benchmark without representative LibreNMS port inventory must label resolver/matrix results as skipped.

## Upgrade and migration rules

Make every migration reversible, never edit or reorder a migration that has been deployed, and never drop user data in an upgrade. Schema changes are added incrementally with guards (`Schema::hasColumn`, `Schema::hasTable`) so partially applied installations converge.
