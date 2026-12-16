# Contributing

## Development setup

Requirements: PHP 8.1 or later, Composer, PDO SQLite, and PDO MySQL for the integration test.

```sh
composer install
composer check
```

The default suite uses a fresh in-memory SQLite database for each test. MySQL integration tests run only when `DATALAYER_MYSQL_DSN` is set. Set `DATALAYER_REQUIRE_MYSQL=1` in CI so a missing MySQL configuration fails instead of silently skipping the integration test.

## Change guidelines

- Keep the runtime dependency list limited to PHP and PDO.
- Keep identifiers validated and bind data values with prepared statements.
- Add regression coverage for behavior changes.
- Use synthetic data and an isolated database for tests.
- Update both README files and `CHANGELOG.md` when public behavior changes.
- Do not add tenant isolation claims, framework integrations, or ORM behavior without a separate design decision.

## Pull requests

Describe the behavior change, compatibility impact, and tests run. Do not include credentials, customer data, or generated dependency directories.
