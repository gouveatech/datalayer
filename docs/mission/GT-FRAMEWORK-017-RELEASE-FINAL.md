# GT-FRAMEWORK-017 — DataLayer v0.2.0 Release Final

**Retomada:** DataLayer `v0.2.0` está publicado e instalado pelo Packagist; tag, source e dist apontam para `32162e3e808d249f09ada1f1ca658eb6b0fcc5d5`. Release e CI estão verdes. Decisão: tag imutável; o workflow foi corrigido em commit posterior na `main`. Próximo passo: concluir Persistence depois desta homologação.

Date: 2026-12-21. Agent: Capivara (Codex). Package: `gouveatech/datalayer`.

## Release identity

- Audited functional candidate: `e6f055279ce6b9a38ccc15c01664660aeea945b4`.
- Annotated tag: [`v0.2.0`](https://github.com/gouveatech/datalayer/tree/v0.2.0), tag object `e5a0ce5136a28b4a3064ee5e10b7d23ca0d90f3b`, target commit `32162e3e808d249f09ada1f1ca658eb6b0fcc5d5`.
- GitHub Release: [gouveatech/datalayer v0.2.0](https://github.com/gouveatech/datalayer/releases/tag/v0.2.0). Published by the repository Actions workflow using `GITHUB_TOKEN`; the workflow run `50894653150` succeeded.
- Release preparation commit: `32162e3e808d249f09ada1f1ca658eb6b0fcc5d5`.
- Follow-up workflow fix on `main`: `38c295da01cc349e8f79c352e047fa9629be4d85`. It checks out the existing tag before `gh release create`, and exits successfully if the release already exists. The tag was not moved or recreated.

## Quality and CI

- The audited local release checks passed: `composer validate --strict`, `composer audit --locked` (no advisories), PHP lint, PHPUnit (82 tests, 339 assertions; 21 database cases skipped locally because no local MySQL/PostgreSQL service was used), and PHPStan at the configured maximum level.
- CI for the tag target, run [50893963601](https://github.com/gouveatech/datalayer/actions/runs/50893963601): **18/18 jobs passed**, covering Ubuntu and Windows, PHP 8.1–8.5, real MySQL 8.4 and PostgreSQL 17 integration, Composer consumers, Code Audit and Git metadata.
- CI after the workflow correction, run [50894653165](https://github.com/gouveatech/datalayer/actions/runs/50894653165): **18/18 jobs passed**.
- Code Audit `scan --changed`: 0 findings. `git-meta` for the release workflow commit: 0 findings.

## Public Packagist consumer

- Installed with `composer require gouveatech/datalayer:0.2.0` in an isolated temporary project, using Packagist only; no path/VCS repository or development alias was configured.
- Composer installed stable `v0.2.0` from ZIP dist. Packagist and the consumer lock/show metadata reported source and dist reference `32162e3e808d249f09ada1f1ca658eb6b0fcc5d5`, matching the annotated tag target.
- Consumer `composer validate --strict` passed and `composer audit --locked` reported no advisories.
- PSR-4 autoload resolved `GouveaTech\\DataLayer\\` from `src/`.
- Executed all **9 PHP examples in the installed distribution** successfully. They use in-memory SQLite and synthetic data.

## Scope and limitations

No production application or database was changed. SQLite has no row-level `FOR UPDATE`; this documented engine limitation remains. The independent audit and its corrections are recorded in `docs/mission/GT-FRAMEWORK-017.md` and the audit report in the Persistence repository. Persistence publication remains the next sequential release stage.
