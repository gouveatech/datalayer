# GouveaTech DataLayer

Uma camada pequena e independente de framework para acesso a dados com PDO.

> **Pré-lançamento:** a versão `0.1.0` é destinada à avaliação. A API pública pode mudar antes da versão `1.0`.

## Requisitos

- PHP 8.1 ou superior
- PDO
- `pdo_mysql` para MySQL ou `pdo_sqlite` para SQLite

A biblioteca não tem dependências obrigatórias em tempo de execução além do PDO e do driver escolhido.

## Instalação

Depois que o pacote for indexado no Packagist:

```sh
composer require gouveatech/datalayer
```

Enquanto isso, use o repositório Git como fonte VCS do Composer:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/gouveatech/datalayer"
    }
  ],
  "require": {
    "gouveatech/datalayer": "0.1.0"
  }
}
```

## Conexão

Mantenha as credenciais em variáveis de ambiente ou em um gerenciador de segredos, nunca no código versionado:

```php
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$config = ConnectionConfig::mysql(
    host: getenv('DB_HOST') ?: '127.0.0.1',
    database: getenv('DB_NAME') ?: 'app',
    username: getenv('DB_USER') ?: null,
    password: getenv('DB_PASSWORD') ?: null,
);

$db = Connection::connect($config);
```

O DSN MySQL usa `utf8mb4`. Por padrão, o PDO usa modo de erro por exceção, resultados associativos, valores não convertidos em string e prepared statements nativos no MySQL.

Para um banco SQLite em memória:

```php
$db = Connection::connect(ConnectionConfig::sqlite());
```

Cada `Connection` mantém uma instância PDO própria. A aplicação decide o ciclo de vida das conexões; a biblioteca não exige uma conexão global.

## CRUD

Crie a tabela com a ferramenta de schema da aplicação e use o builder:

```php
$db->table('users')->insert([
    'company_id' => 42,
    'name' => 'Ana',
    'active' => true,
]);

$user = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('active', '=', true)
    ->first();

$affected = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('id', '=', 7)
    ->update(['name' => 'Ana Silva']);

$deleted = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('id', '=', 7)
    ->delete();
```

`insert()` retorna a quantidade de linhas afetadas. Leia o identificador gerado separadamente com `$db->lastInsertId()`, que retorna `string|false`. `update()` e `delete()` exigem pelo menos uma condição explícita.

## SQL parametrizado

Use prepared statements para consultas fora do builder:

```php
$rows = $db->select(
    'SELECT id, name FROM users WHERE company_id = :company_id AND active = :active',
    ['company_id' => 42, 'active' => true],
);
```

`select()` retorna uma lista de linhas, `fetchOne()` retorna uma linha ou `null`, `scalar()` retorna a primeira coluna ou `null` e `executeStatement()` retorna a quantidade de linhas afetadas pelo driver. Um `NULL` escalar e uma consulta sem linha escalar retornam `null`; use `fetchOne()` quando for preciso distinguir os casos.

Os valores são vinculados separadamente do SQL. Não concatene valores externos ao texto SQL. Prepared statements não vinculam nomes de tabela ou coluna.

## Query Builder

As condições suportadas são combinadas com `AND`. Os operadores são limitados a comparações, `LIKE`, `IN` e `BETWEEN`; igualdade com `null` vira `IS NULL` ou `IS NOT NULL`.

```php
$orders = $db->table('orders')
    ->select('id', 'status', 'total')
    ->where('company_id', '=', $companyId)
    ->whereIn('status', ['open', 'processing'])
    ->orderBy('created_at', 'DESC')
    ->limit(20)
    ->get();
```

Também há `first()`, `value()`, `count()`, `exists()` e `whereNotIn()`. Identificadores seguem uma gramática pequena; a direção aceita apenas `ASC` ou `DESC`. Aliases, expressões, joins, grupos `OR` e expressões de ordenação ficam fora do builder. Use SQL parametrizado para consultas mais complexas.

### Paginação

```php
$page = $db->table('orders')
    ->where('company_id', '=', $companyId)
    ->orderBy('id')
    ->paginate(page: 2, perPage: 25);

$page->items;
$page->total;
$page->totalPages();
$page->hasPreviousPage();
$page->hasNextPage();
```

A paginação executa uma consulta de contagem e outra de dados. Não inicia uma transação entre as duas; gravações concorrentes podem alterar o total nesse intervalo.

## Transações

```php
$db->transaction(function (Connection $db): void {
    $db->table('accounts')->where('id', '=', 1)->update(['balance' => 90]);
    $db->table('ledger')->insert(['account_id' => 1, 'amount' => -10]);
});
```

Se o callback lançar uma exceção, DataLayer executa rollback e relança a exceção original. Também existem `beginTransaction()`, `commit()` e `rollBack()`. Transações aninhadas e savepoints não são implementados; o aninhamento é recusado. O callback não deve controlar manualmente a transação.

## Exceções

`ConnectionException`, `QueryException` e `TransactionException` estendem `DataLayerException`. As mensagens públicas são genéricas e não incluem DSN, credenciais, parâmetros SQL ou mensagem do driver. A exceção original fica em `getPrevious()` para diagnóstico confiável. Não envie mensagens ou traces da exceção anterior a usuários externos.

## Aplicações com várias empresas

DataLayer não aplica filtros de tenant nem oferece isolamento multitenant automático. A aplicação precisa validar e aplicar explicitamente o filtro da empresa:

```php
$orders = $db->table('orders')
    ->where('company_id', '=', $currentCompanyId)
    ->get();
```

Cada caminho que lê ou grava dados de uma empresa continua responsável por impor a política de isolamento.

## Exemplos e desenvolvimento

Os exemplos executáveis ficam em `examples/` e usam dados sintéticos em SQLite em memória:

```sh
php examples/connection.php
php examples/crud.php
php examples/parameterized-query.php
php examples/query-builder.php
php examples/transactions.php
php examples/pagination.php
php examples/exceptions.php
```

Execute as verificações com Composer:

```sh
composer install
composer check
```

O workflow de CI testa PHP 8.1 a 8.5 com SQLite e um serviço MySQL dedicado. Os testes SQLite não substituem a integração MySQL. A suíte usa somente dados sintéticos.

Consulte [CHANGELOG.md](CHANGELOG.md), [CONTRIBUTING.md](CONTRIBUTING.md) e [SECURITY.md](SECURITY.md).
