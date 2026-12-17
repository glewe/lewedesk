<?php

declare(strict_types=1);

namespace App\Config;

require_once __DIR__ . '/../utils/TablePrefix.php';

use App\Utils\TablePrefix;
use PDO;
use PDOStatement;

//---------------------------------------------------------------------------
/**
 * PDO connection that adds the configured table prefix to every statement.
 *
 * With an empty prefix TablePrefix::sql() returns the statement unchanged, so the default behaviour stays exactly the
 * same. The overridden methods are the only places where the application sends SQL to the server.
 */
class PrefixedPDO extends PDO
{
  /**
   * @param string      $dsn      The DSN
   * @param string|null $username The database user
   * @param string|null $password The password
   * @param array|null  $options  PDO options
   * @param string      $prefix   The table prefix
   */
  public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null, private readonly string $prefix = '')
  {
    parent::__construct($dsn, $username, $password, $options);
  }

  //---------------------------------------------------------------------------
  /**
   * @param string $query   The statement
   * @param array  $options Driver options
   *
   * @return PDOStatement|false
   */
  public function prepare(string $query, array $options = []): PDOStatement|false
  {
    return parent::prepare(TablePrefix::sql($query, $this->prefix), $options);
  }

  //---------------------------------------------------------------------------
  /**
   * @param string   $query         The statement
   * @param int|null $fetchMode     The fetch mode
   * @param mixed    ...$fetchModeArgs Fetch mode arguments
   *
   * @return PDOStatement|false
   */
  public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
  {
    return parent::query(TablePrefix::sql($query, $this->prefix), $fetchMode, ...$fetchModeArgs);
  }

  //---------------------------------------------------------------------------
  /**
   * @param string $statement The statement
   *
   * @return int|false
   */
  public function exec(string $statement): int|false
  {
    return parent::exec(TablePrefix::sql($statement, $this->prefix));
  }
}
