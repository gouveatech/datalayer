# GouveaTech DataLayer

Camada de acesso a dados PDO pequena e independente de framework para aplicações PHP, para MySQL 8, PostgreSQL e SQLite.

> **Versão estável:** `v0.2.0` (21 de dezembro de 2026). A API pública continua pré-1.0; consulte `CHANGELOG.md` para a mudança de contagem de linhas encontradas no MySQL. [Read in English](README.md).

## Requisitos

- PHP 8.1 a 8.5
- PDO com `pdo_mysql` (MySQL 8.0 ou posterior; o CI usa 8.4), `pdo_pgsql` (o CI usa PostgreSQL 17; versões anteriores não são testadas) ou `pdo_sqlite`

A biblioteca não tem dependência de execução além do PDO e do driver escolhido.

## Instalação

```sh
composer require gouveatech/datalayer:^0.3.0
```

## Conexão

Guarde as credenciais em variáveis de ambiente ou num cofre de segredos, nunca no controle de versão:

```php
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::mysql(
    host: getenv('DB_HOST') ?: '127.0.0.1',
    database: getenv('DB_NAME') ?: 'app',
    username: getenv('DB_USER') ?: null,
    password: getenv('DB_PASSWORD') ?: null,
));

$pg = Connection::connect(ConnectionConfig::pgsql(
    host: '127.0.0.1',
    database: 'app',
    username: 'app',
    password: getenv('DB_PASSWORD') ?: null,
    sslMode: 'verify-full',
));

$memoria = Connection::connect(ConnectionConfig::sqlite());
```

Toda conexão usa modo de exceção, resultados associativos e valores sem conversão para texto. MySQL e PostgreSQL usam prepared statements nativos (sem emulação). O MySQL usa `utf8mb4` e informa as linhas *encontradas* num `UPDATE`, como PostgreSQL e SQLite; o PostgreSQL usa codificação UTF-8 no cliente. `$db->driver()` e `$db->dialect()` dizem em que banco você está.

Cada `Connection` tem uma instância PDO própria. Não existe conexão global: abra e feche conexões no ciclo de vida que a aplicação precisar (com `gouveatech/persistence`, uma por unidade de trabalho do Core).

## CRUD

```php
$id = $db->table('users')->insertGetId([
    'company_id' => 42,
    'name' => 'Ana',
    'active' => true,
]);

$usuario = $db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->first();

$db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->update(['name' => 'Ana Silva']);
$db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->delete();
```

`insertGetId()` devolve a chave gerada (`RETURNING` no PostgreSQL, `lastInsertId()` nos demais). `insert()`, `update()` e `delete()` devolvem o número de linhas afetadas. `update()` e `delete()` exigem uma condição `WHERE` e recusam joins, agrupamento e alias de tabela, para que um erro no builder não vire uma escrita na tabela inteira.

## SQL parametrizado

```php
$linhas = $db->select(
    'SELECT id, name FROM users WHERE company_id = :company_id AND active = :active',
    ['company_id' => 42, 'active' => true],
);
```

`select()`, `fetchOne()`, `scalar()` e `executeStatement()` sempre enviam os valores separados do texto SQL. Nunca interpole valores externos no SQL. Prepared statements não vinculam identificadores: passe nomes de tabela e coluna por `quoteIdentifier()`, que aceita apenas partes `[A-Za-z_][A-Za-z0-9_]*` (separadas por ponto, se preciso) e, no PostgreSQL, recusa nomes acima de 63 bytes em vez de deixar o servidor truncá-los. Para valores padrão em DDL, `quoteValue()` cita um literal pelo driver.

## Query builder

```php
use GouveaTech\DataLayer\Conditions;

$pedidos = $db->table('orders', 'o')
    ->select('o.id', 'o.status', 'c.name AS customer')
    ->join('customers', 'c.id', '=', 'o.customer_id', 'c')
    ->where('o.company_id', '=', $empresaId)
    ->whereGroup(static fn (Conditions $qualquer): Conditions => $qualquer
        ->where('o.status', '=', 'open')
        ->orWhere('o.total', '>', 1000))
    ->orderBy('o.id', 'DESC')
    ->limit(20)
    ->get();
```

- Condições: `where`, `whereIn`/`whereNotIn`, `whereNull`/`whereNotNull`, `whereColumn`, cada uma com variante `or*`, e grupos aninhados com `whereGroup`/`orWhereGroup`. As condições se combinam da esquerda para a direita e os grupos sempre recebem parênteses: `a AND (b OR c)` é escrito explicitamente, nunca deduzido.
- Joins: `join` e `leftJoin` com uma comparação de colunas, ou `joinOn`/`leftJoinOn` com um callback `Conditions` (`on()`, `orOn()` e condições de valor, vinculadas como parâmetros).
- Agregações: `selectAggregate('sum', 'total', 'receita')`, `groupBy()`, `having()` e `havingAggregate()` (com variantes `or*`). Só `COUNT`, `SUM`, `AVG`, `MIN` e `MAX` são aceitas; `*` só com `COUNT`.
- Operadores em lista fechada (`=`, `!=`, `<>`, `<`, `<=`, `>`, `>=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`); igualdade com `null` vira `IS NULL`. Direção de ordenação é `ASC` ou `DESC`. Identificadores seguem a gramática acima; não há expressões cruas.
- `toSql()` devolve `['sql' => ..., 'bindings' => [...]]` para depuração. O SQL pode ir para log; os bindings podem conter dados pessoais.

### Contagem e paginação

`count()` e `paginate()` devolvem o número de linhas do resultado, também em consultas agrupadas (envolvidas numa subconsulta), então o total da página sempre bate com as linhas recebidas.

```php
$pagina = $db->table('orders')->where('company_id', '=', $empresaId)->orderBy('id')->paginate(page: 2, perPage: 25);
$pagina->items;  $pagina->total;  $pagina->totalPages();  $pagina->hasNextPage();
```

A paginação faz uma consulta de contagem e outra de dados. Ordene por uma coluna única (ou termine a ordenação com uma) para que linhas não se repitam nem sumam entre páginas. Fora de uma transação, escritas concorrentes podem mudar o total entre as duas consultas.

### Bloqueio de linhas

```php
use GouveaTech\DataLayer\LockWait;

$db->transaction(function (Connection $db): void {
    $conta = $db->table('accounts')->where('id', '=', 1)->forUpdate()->first();
    $proximo = $db->table('jobs')->where('status', '=', 'queued')->orderBy('id')->limit(1)->forUpdate(LockWait::SkipLocked)->first();
});
```

`forUpdate()` gera `FOR UPDATE`, opcionalmente com `NOWAIT` ou `SKIP LOCKED` e `OF` as tabelas ou aliases indicados. É recusado fora de transação, junto com agrupamento ou agregações, e no SQLite, que não tem bloqueio de linhas (ignorar em silêncio seria uma falsa garantia).

## Transações

```php
$db->transaction(function (Connection $db): void {
    $db->table('accounts')->where('id', '=', 1)->update(['balance' => 90]);
    $db->table('ledger')->insert(['account_id' => 1, 'amount' => -10]);
});
```

Se o callback lançar exceção, o DataLayer faz rollback e relança a exceção original. O DataLayer não aninha transações: um `transaction()` aninhado é recusado. O `gouveatech/persistence` acrescenta níveis aninhados (savepoints), callbacks pós-commit e novas tentativas em deadlock sobre esta conexão. `$db->inTransaction()` informa o estado atual.

## Diferenças entre bancos que você precisa conhecer

| | MySQL 8 | PostgreSQL | SQLite |
|---|---|---|---|
| Aspas de identificador | `` ` `` | `"` | `"` |
| `insertGetId` | `lastInsertId()` | `RETURNING` | `lastInsertId()` |
| `LIKE` | sem diferenciar maiúsculas nas collations `_ci` usuais | diferencia maiúsculas | sem diferenciar só em ASCII |
| Booleanos | `1`/`0` | `true`/`false` | `1`/`0` |
| `FOR UPDATE` | sim, `NOWAIT`/`SKIP LOCKED`/`OF` | sim, `NOWAIT`/`SKIP LOCKED`/`OF` | recusado |
| DDL em transação | commit implícito | transacional | transacional |
| Tamanho de identificador | 64 caracteres (o servidor recusa acima) | 63 bytes (o DataLayer recusa acima; o servidor truncaria) | sem limite prático |

Os resultados vêm como o driver entrega: decimais são texto, e a representação de inteiros e booleanos muda por driver. Normalize no seu código. O MariaDB fala o protocolo do MySQL, mas não faz parte da matriz de CI.

## Erros

`ConnectionException`, `QueryException` e `TransactionException` estendem `DataLayerException`. As mensagens públicas são genéricas e nunca contêm DSN, credenciais, parâmetros SQL ou o texto de erro do driver. A exceção original fica em `getPrevious()` para diagnóstico confiável; nunca a envie a um cliente não confiável.

## Aplicações com várias empresas

O DataLayer não acrescenta filtros de tenant e não oferece isolamento automático entre tenants. Todo caminho que lê ou grava linhas de um tenant precisa aplicar e autorizar o próprio filtro, inclusive nas tabelas do join:

```php
$db->table('orders', 'o')
    ->join('customers', 'c.id', '=', 'o.customer_id', 'c')
    ->where('o.company_id', '=', $empresaAtual)
    ->where('c.company_id', '=', $empresaAtual)
    ->get();
```

## Exemplos e desenvolvimento

Os exemplos executáveis usam dados fictícios em SQLite na memória e funcionam tanto no repositório quanto numa cópia instalada (`vendor/gouveatech/datalayer/examples`):

```sh
php examples/connection.php
php examples/crud.php
php examples/parameterized-query.php
php examples/query-builder.php
php examples/joins-and-aggregates.php
php examples/transactions.php
php examples/pagination.php
php examples/exceptions.php
```

```sh
composer install
composer check            # validação, lint, testes, PHPStan max, auditoria
composer consumer-check   # instala o git archive num projeto limpo e roda os exemplos
```

O CI roda PHP 8.1–8.5 em Ubuntu e Windows, a suíte inteira contra servidores reais MySQL 8.4 e PostgreSQL 17 (servidor ausente reprova o job em vez de pular testes), um consumidor Composer limpo e o GouveaTech Code Audit. Os testes usam apenas dados fictícios. Para rodar os testes de banco localmente, aponte `DATALAYER_MYSQL_DSN`/`DATALAYER_PGSQL_DSN` (e `_USER`, `_PASSWORD`) para bancos descartáveis.

Veja [ARCHITECTURE.md](ARCHITECTURE.md), [THREAT-MODEL.md](THREAT-MODEL.md), [docs/ai](docs/ai/index.md), [CHANGELOG.md](CHANGELOG.md), [CONTRIBUTING.md](CONTRIBUTING.md) e [SECURITY.md](SECURITY.md).

## Licença

A versão `0.3.0` é source-available sob a Licença MIT, Commons Clause 1.0 e o GouveaTech Commercial Integration and Attribution Addendum 1.0. Ela permite uso gratuito, estudo, modificação, redistribuição e integração em softwares comerciais e SaaS pago com funcionalidade independente substancial, inclusive quando DataLayer contribui substancialmente para o valor do produto. A venda ou hospedagem do próprio DataLayer, ou de derivado substancialmente equivalente com nome alterado ou modificações mecânicas, continua restrita. Preserve os avisos originais e identifique a autoria corretamente. A versão publicada `v0.2.0` permanece sob os termos MIT originais. Esta não é uma licença Open Source aprovada pela OSI. Veja [LICENSE](LICENSE).
