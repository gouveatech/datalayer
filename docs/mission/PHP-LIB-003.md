# PHP-LIB-003 | GouveaTech DataLayer

**Status:** implementation and local verification are complete. The public remote repository now exists; the first push and remote CI remain pending.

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
- The CI workflow defines PHP 8.1–8.5 and an isolated MySQL 8.4 service, with DATALAYER_REQUIRE_MYSQL=1 so the MySQL test cannot silently skip in CI. Remote CI has not run.

## Repository, release, and Packagist

- GitHub API confirms https://github.com/gouveatech/datalayer is public, with main as its default branch and push/admin permissions for the connected account.
- The repository is empty. The local fetch succeeded and found no remote refs; the local main contains the implementation commit.
- The required pre-push audit of origin/main..HEAD cannot run while origin/main does not exist. The fallback audit of HEAD checked the root commit: one commit, zero findings.
- Composer's exact Packagist lookup returned Package "gouveatech/datalayer" not found; the package is not registered.
- Push, remote CI, tag, GitHub Release, Packagist registration, and external Composer consumer installation have not been completed.
- The initial normal push to main is the next step and will trigger the configured CI workflow. Do not tag or release until the PHP matrix and isolated MySQL CI pass.
- Packagist registration can be submitted at https://packagist.org/packages/submit after the release. No Packagist credential was used or handled in this mission.

## Files

The implementation consists of src/, PHPUnit tests in tests/, executable SQLite examples in examples/, English and Brazilian Portuguese READMEs, contributor/security/changelog/license files, Composer metadata, and .github/workflows/tests.yml.
