# Threat model

Scope: `gouveatech/datalayer` as used by a PHP application to talk to MySQL, PostgreSQL or SQLite. The database server, the network, and the application's authentication and authorisation are outside the package but are listed where they interact with it.

## Assets

- Data in the database, including other tenants' data in shared schemas.
- Database credentials and DSNs.
- Integrity of writes (no accidental table-wide changes).

## Threats and mitigations

| # | Threat | Mitigation in DataLayer | Residual risk / consumer responsibility |
|---|---|---|---|
| T1 | SQL injection through values | All builder and query-method values are bound parameters; MySQL and PostgreSQL use native prepares, so no client-side emulation. | Raw SQL strings given to `select()`/`executeStatement()` are trusted. |
| T2 | SQL injection through identifiers (columns, tables, aliases, `OF`, sequences) | Grammar `[A-Za-z_][A-Za-z0-9_]*` per dotted part, dialect quoting, PostgreSQL 63-byte limit. Tested with hostile names in every entry point. | Valid identifiers are not authorised identifiers: allow-list user-chosen sort columns. |
| T3 | Injection through operators, sort direction, aggregates, lock modes | Closed lists; anything else throws. | None known. |
| T4 | Accidental or forced table-wide `UPDATE`/`DELETE` | Both require a condition and refuse joins, grouping and aliases. | A condition that matches everything (`id > 0`) is still accepted by design. |
| T5 | Cross-tenant data access | None: DataLayer has no tenant concept. Documented. | The application must filter every query and every joined table by the authorised tenant. |
| T6 | Credential or schema disclosure in errors | Public messages are generic; causes stay in `getPrevious()`. | Applications must not render `getPrevious()` or traces to clients. |
| T7 | Personal data in logs | `toSql()` separates SQL from bindings. | Do not log bindings or row data to untrusted sinks. |
| T8 | Identifier truncation on PostgreSQL creating collisions | Names over 63 bytes are refused. | None. |
| T9 | False sense of locking on SQLite | `forUpdate()` throws on SQLite. | SQLite serialises writers; design for that. |
| T10 | Lock misuse (lock released immediately) | `forUpdate()` outside a transaction throws at execution. | Long transactions holding locks are an application design issue. |
| T11 | Inconsistent pagination | Counts match grouped rows; documentation requires a unique order. | Concurrent writes between the count and the page query. |
| T12 | Unencrypted transport | `pgsql(sslMode: ...)` and PDO options are available. | TLS configuration and certificate checks are deployment decisions. |
| T13 | Dependency compromise | No runtime dependencies; `composer audit` and the GouveaTech Code Audit run in CI. | PHP and PDO drivers are trusted. |

## Non-goals

DataLayer does not implement authorisation, tenant isolation, encryption at rest, query timeouts, connection pooling or retries. Persistence adds transaction retries for deadlocks; everything else belongs to the application or the database.
