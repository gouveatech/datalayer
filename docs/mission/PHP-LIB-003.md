# PHP-LIB-003 | GouveaTech DataLayer

**Status:** implementation, local checks, GitHub publication, release tag/release, and a pre-registration VCS consumer smoke test are complete. Packagist registration and installation from Packagist remain blocked on account submission.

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
- CI run 2 on commit 500d94c234f697940219ac1b8cd71d2fc5e8879a: all five PHP 8.1–8.5 jobs passed, including MySQL 8.4 integration tests: https://github.com/gouveatech/datalayer/actions/runs/49815367830
- CI for report revision 73ed96172fef0e67058dad76742be6794abb28b3: all five PHP 8.1–8.5 jobs passed: https://github.com/gouveatech/datalayer/actions/runs/49817376152
- CI for report revision bf4c5f142764f94bfa0f7e8861fbc919cf16ef4e: all five PHP 8.1–8.5 jobs passed: https://github.com/gouveatech/datalayer/actions/runs/49818088214
- The workflow sets DATALAYER_REQUIRE_MYSQL=1, so a missing MySQL test DSN fails the job rather than silently skipping.

## Repository, release, and Packagist

- GitHub API confirms https://github.com/gouveatech/datalayer is public, with main as its default branch and push/admin permissions for the connected account.
- The repository is public at https://github.com/gouveatech/datalayer. Normal pushes succeeded and main is synchronized with origin/main. The release source commit is 500d94c234f697940219ac1b8cd71d2fc5e8879a.
- The initial library commit is 3f22c41; release preparation is 500d94c. Mission status updates are also published on main.
- The annotated tag v0.1.0 points to 500d94c234f697940219ac1b8cd71d2fc5e8879a. GitHub Release: https://github.com/gouveatech/datalayer/releases/tag/v0.1.0 (marked prerelease while the API remains subject to change).
- The Packagist lookup after release still returns Package "gouveatech/datalayer" not found. No Packagist auth entry or PACKAGIST_API_TOKEN environment variable is configured. Registration and automatic-update verification are therefore pending; no token was requested or stored.
- Before Packagist registration, an isolated temporary Composer consumer installed v0.1.0 from the GitHub VCS repository, verified the source reference 500d94c234f697940219ac1b8cd71d2fc5e8879a, Composer autoload, SQLite insert/QueryBuilder retrieval, and transaction rollback. The temporary consumer project was removed after the smoke test.
- Remaining owner action: submit https://github.com/gouveatech/datalayer at https://packagist.org/packages/submit. After indexing, verify the version and automatic updates, then run the required external `composer require gouveatech/datalayer` consumer smoke test from Packagist. The final Packagist acceptance criterion is still pending.
- CHANGELOG.md records the 0.1.0 release date. Both five-version CI matrices passed before publication, and the post-release report commit also passed all five jobs.

## Files

The implementation consists of src/, PHPUnit tests in tests/, executable SQLite examples in examples/, English and Brazilian Portuguese READMEs, contributor/security/changelog/license files, Composer metadata, and .github/workflows/tests.yml.
