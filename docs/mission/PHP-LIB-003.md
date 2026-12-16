# PHP-LIB-003 | GouveaTech DataLayer

**Status:** implementation, local checks, initial push, and the first remote CI matrix are complete. The release tag and Packagist consumer validation remain pending.

## Scope

- Repository: https://github.com/gouveatech/datalayer
- Composer package: gouveatech/datalayer
- Namespace: GouveaTech\DataLayer
- Minimum PHP: 8.1
- License: MIT
- Runtime requirements: PHP, PDO, and the selected PDO driver
- Production systems and SaaS: unchanged and outside this mission

## Architecture and API

- ConnectionConfig builds a UTF-8 MySQL DSN or SQLite DSN, keeps credentials out of debug output, and accepts a configurable PDO DSN.
- Connection owns one PDO instance; it has no global connection. It provides parameterized select, fetchOne, scalar, executeStatement, CRUD access through table(), lastInsertId(), and transaction methods.
- PDO exception mode, associative fetches, and non-stringified results are defaults. MySQL emulated prepares are disabled.
- QueryBuilder validates table and column identifiers and sort direction. It supports SELECT, INSERT, guarded UPDATE and DELETE, COUNT, EXISTS, AND conditions, null checks, IN/NOT IN, BETWEEN, ordering, limits, offsets, and pagination.
- Page carries result rows, total, current page, and page-size metadata.
- ConnectionException, QueryException, and TransactionException use generic public messages and preserve diagnostic causes.

## Limitations

- The builder has no joins, aliases, raw expressions, OR groups, migrations, relationships, ORM behavior, or automatic tenant isolation.
- Applications must add and authorize company filters for every tenant-owned query.
- Nested transactions and savepoints are not implemented. Transaction callbacks must not commit or roll back manually.
- Pagination uses separate count and data queries without an enclosing transaction.
- A scalar() result of SQL NULL and a query with no scalar row both return null; fetchOne() distinguishes an absent row from a row containing null values.

## Validation

- PHP syntax: 19 PHP files passed php -l.
- Composer metadata: composer validate --strict passed.
- PHPUnit on PHP 8.5.13: 23 tests and 78 assertions passed; the dedicated MySQL integration test was skipped because no isolated MySQL test DSN is configured locally.
- PHPStan 2.4.0 at level max: passed with no findings.
- composer audit --locked: no known security advisories.
- GouveaTech Code Audit 1.1.0 scan --changed: 32 files scanned, zero findings.
- CI run 1 on commit 016a93fad8e12f57d55e6c9fb25003cdc2858f57: all five PHP 8.1–8.5 jobs passed; each ran 23 tests and 84 assertions with no skips. The required isolated MySQL 8.4 test passed in every job: https://github.com/gouveatech/datalayer/actions/runs/49814430159
- The workflow sets DATALAYER_REQUIRE_MYSQL=1, so a missing MySQL test DSN fails the job rather than silently skipping.

## Repository, release, and Packagist

- GitHub API confirms https://github.com/gouveatech/datalayer is public, with main as its default branch and push/admin permissions for the connected account.
- The initial normal push succeeded. Local main tracks origin/main at 016a93fad8e12f57d55e6c9fb25003cdc2858f57.
- Before the initial push, origin/main did not exist; git-meta --range HEAD checked both local commits and found zero metadata findings. origin/main now exists for subsequent audits.
- Composer's exact Packagist lookup returned Package "gouveatech/datalayer" not found; the package is not registered.
- The release tag, GitHub Release, Packagist registration, and external Composer consumer installation have not been completed.
- CHANGELOG.md now records the planned 0.1.0 release date. The documentation update will receive a second matrix and MySQL CI run before the tag is created.
- Do not tag or release unless the PHP matrix and isolated MySQL CI remain green.
- Packagist registration can be submitted at https://packagist.org/packages/submit after the release. No Packagist credential was used or handled in this mission.

## Files

The implementation consists of src/, PHPUnit tests in tests/, executable SQLite examples in examples/, English and Brazilian Portuguese READMEs, contributor/security/changelog/license files, Composer metadata, and .github/workflows/tests.yml.
