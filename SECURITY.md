# Security policy

## Supported versions

Security fixes are provided for the latest published release. Release candidates (currently 0.2.0) are fixed before they are published.

## Reporting a vulnerability

Do not post an exploitable vulnerability in a public issue. Use GitHub's private vulnerability reporting for this repository. Include affected versions, reproduction steps, and impact, and omit real credentials or customer data.

The maintainers will acknowledge a report and coordinate a fix and disclosure through the private GitHub advisory.

## What DataLayer guarantees

- Values passed to the query builder and to `select()`, `fetchOne()`, `scalar()` and `executeStatement()` are bound as parameters, never concatenated into SQL. MySQL and PostgreSQL use native prepared statements.
- Identifiers (tables, columns, aliases, `FOR UPDATE OF` targets, sequence names) are validated against `[A-Za-z_][A-Za-z0-9_]*` parts and quoted for the dialect. Operators, sort directions, aggregate functions and lock modes come from closed lists.
- `update()` and `delete()` refuse to run without a condition, and refuse joins, grouping and aliases.
- Public exception messages never contain the DSN, credentials, SQL parameters or driver error text.

## What remains the application's responsibility

- **Raw SQL text.** `select()` and `executeStatement()` run the SQL you give them. Build it from constants and `quoteIdentifier()`, never from request data.
- **Tenant isolation.** DataLayer adds no tenant filter. Every query on tenant-owned data, including each joined table, must filter by the authorised tenant.
- **Authorisation.** Validated identifiers are syntactically safe, not authorised: do not let users choose arbitrary column or table names (for sorting, for example) without an allow-list.
- **Credentials and transport.** Keep credentials out of source control; use `sslmode=verify-full` (PostgreSQL) or the MySQL TLS options for connections that leave the host.
- **Diagnostics.** `getPrevious()` and `toSql()['bindings']` may contain personal data or database details; log them only to trusted destinations.
- **Database privileges.** Connect with an account that has only the privileges the application needs.

See [THREAT-MODEL.md](THREAT-MODEL.md) for the full analysis.
