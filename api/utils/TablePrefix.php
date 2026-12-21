<?php

declare(strict_types=1);

namespace App\Utils;

//---------------------------------------------------------------------------
/**
 * Adds an optional prefix to the table names of SQL statements.
 *
 * The application writes its queries with unprefixed table names. When DB_PREFIX is set, PrefixedPDO passes every
 * statement through sql() before it reaches MySQL. The installer and the deploy script use schema() for the SQL files,
 * which also covers the table names that db_init.sql keeps in string literals (information_schema checks and the
 * dynamic ALTER TABLE blocks).
 */
final class TablePrefix
{
  /**
   * All tables that the application owns. A new table must be added here and to db/db_init.sql.
   *
   * @var string[]
   */
  public const TABLES = [
    'attachments',
    'audit_log',
    'auth_attempts',
    'auth_tokens',
    'comments',
    'custom_views',
    'email_verifications',
    'github_commit_cache',
    'groups',
    'issue_history',
    'issue_key_aliases',
    'issue_sla',
    'issue_sla_stops',
    'issue_tag',
    'issue_types',
    'issue_watcher',
    'issues',
    'mail_inbox',
    'mail_outbox',
    'notification_preferences',
    'notifications',
    'oidc_codes',
    'oidc_states',
    'password_resets',
    'permission_group',
    'permission_role',
    'permissions',
    'priorities',
    'product_versions',
    'products',
    'rate_limits',
    'resolutions',
    'roles',
    'settings',
    'sla_calendar_hours',
    'sla_calendars',
    'sla_holidays',
    'sla_policies',
    'sla_policy_pause_statuses',
    'sla_policy_targets',
    'status',
    'status_categories',
    'tags',
    'twofa_attempts',
    'twofa_pending',
    'user_group',
    'user_preferences',
    'user_role',
    'users',
  ];

  /** Keywords after which SQL expects a table name */
  private const TABLE_KEYWORDS = ['INTO', 'REFERENCES', 'TABLE'];

  //---------------------------------------------------------------------------
  /**
   * Checks whether a prefix can safely be put in front of every table name.
   *
   * An empty prefix is allowed. Otherwise the result must be a valid unquoted MySQL identifier, so letters, digits and
   * underscores, not starting with a digit, at most 32 characters (table names are limited to 64).
   *
   * @param string $prefix The configured prefix
   *
   * @return bool
   */
  public static function isValid(string $prefix): bool
  {
    return $prefix === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,31}$/', $prefix) === 1;
  }

  //---------------------------------------------------------------------------
  /**
   * Returns the physical table name.
   *
   * @param string $table  The unprefixed table name
   * @param string $prefix The configured prefix
   *
   * @return string
   */
  public static function table(string $table, string $prefix): string
  {
    return in_array($table, self::TABLES, true) ? $prefix . $table : $table;
  }

  //---------------------------------------------------------------------------
  /**
   * Prefixes the table names of a statement that is sent to the database at runtime.
   *
   * String literals and comments are left alone, so table names in data or documentation are not changed. Only the
   * identifiers after FROM, JOIN, INTO, UPDATE, TABLE and REFERENCES are candidates; this leaves column names such as
   * "status" and the UPDATE in "ON DUPLICATE KEY UPDATE" or "FOR UPDATE" untouched.
   *
   * @param string $sql    The statement
   * @param string $prefix The configured prefix
   *
   * @return string
   */
  public static function sql(string $sql, string $prefix): string
  {
    if ($prefix === '' || $sql === '')
    {
      return $sql;
    }

    $length = strlen($sql);
    $out = '';
    $i = 0;
    $expectTable = false;
    $previous = '';
    $parameter = false;
    $parenDepth = 0;
    $fromDepth = 0;
    $inFrom = false;
    $fromStack = [];

    while ($i < $length)
    {
      $char = $sql[$i];

      if (ctype_space($char))
      {
        $out .= $char;
        $i += 1;
        continue;
      }

      // Line comments (MySQL accepts "-- " and "#")
      if (($char === '-' && ($sql[$i + 1] ?? '') === '-' && self::isCommentStart($sql, $i + 2)) || $char === '#')
      {
        $end = strpos($sql, "\n", $i);
        if ($end === false)
        {
          $out .= substr($sql, $i);
          break;
        }
        $out .= substr($sql, $i, $end - $i + 1);
        $i = $end + 1;
        continue;
      }

      // Block comment
      if ($char === '/' && ($sql[$i + 1] ?? '') === '*')
      {
        $end = strpos($sql, '*/', $i + 2);
        if ($end === false)
        {
          $out .= substr($sql, $i);
          break;
        }
        $out .= substr($sql, $i, $end - $i + 2);
        $i = $end + 2;
        continue;
      }

      // String literal (single or double quoted)
      if ($char === "'" || $char === '"')
      {
        $start = $i;
        $quote = $char;
        $i += 1;
        while ($i < $length)
        {
          $current = $sql[$i];
          if ($current === '\\')
          {
            $i += 2;
            continue;
          }
          if ($current === $quote)
          {
            if (($sql[$i + 1] ?? '') === $quote)
            {
              $i += 2;
              continue;
            }
            $i += 1;
            break;
          }
          $i += 1;
        }
        $out .= substr($sql, $start, $i - $start);
        $expectTable = false;
        $previous = '';
        $parameter = false;
        continue;
      }

      // Quoted identifier
      if ($char === '`')
      {
        $start = $i;
        $i += 1;
        $content = '';
        while ($i < $length)
        {
          $current = $sql[$i];
          if ($current === '`')
          {
            if (($sql[$i + 1] ?? '') === '`')
            {
              $content .= '`';
              $i += 2;
              continue;
            }
            $i += 1;
            break;
          }
          $content .= $current;
          $i += 1;
        }

        $lower = strtolower($content);
        if ($expectTable && in_array($lower, self::TABLES, true))
        {
          $out .= '`' . $prefix . $content . '`';
        }
        else
        {
          $out .= substr($sql, $start, $i - $start);
        }
        $expectTable = false;
        $previous = strtoupper($content);
        $parameter = false;
        continue;
      }

      // Identifier or keyword
      if (self::isIdentifierStart($char))
      {
        $start = $i;
        $i += 1;
        while ($i < $length && self::isIdentifierPart($sql[$i]))
        {
          $i += 1;
        }
        $word = substr($sql, $start, $i - $start);
        $upper = strtoupper($word);

        if ($parameter)
        {
          $out .= $word;
          $parameter = false;
          $previous = '';
          continue;
        }

        if ($expectTable)
        {
          // CREATE TABLE IF NOT EXISTS and DROP TABLE IF EXISTS keep the expectation over their noise words
          if (in_array($upper, ['IF', 'NOT', 'EXISTS', 'TABLE', 'TABLES'], true))
          {
            $out .= $word;
            $previous = $upper;
            continue;
          }

          if (in_array(strtolower($word), self::TABLES, true))
          {
            $out .= $prefix . $word;
            $expectTable = false;
            $previous = $upper;
            continue;
          }

          $expectTable = false;
        }
        else
        {
          if ($upper === 'FROM' || $upper === 'JOIN')
          {
            $expectTable = true;
            $inFrom = true;
            $fromDepth = $parenDepth;
          }
          elseif (in_array($upper, self::TABLE_KEYWORDS, true))
          {
            $expectTable = true;
          }
          elseif ($upper === 'UPDATE')
          {
            // An UPDATE statement starts a table position; FOR UPDATE, ON UPDATE and ON DUPLICATE KEY UPDATE do not
            if (!in_array($previous, ['FOR', 'KEY', 'ON'], true))
            {
              $expectTable = true;
              $inFrom = true;
              $fromDepth = $parenDepth;
            }
          }
          elseif ($upper === 'TRUNCATE' || $upper === 'DESCRIBE')
          {
            $expectTable = true;
          }
          elseif (in_array($upper, ['WHERE', 'GROUP', 'ORDER', 'HAVING', 'LIMIT', 'UNION', 'ON', 'USING', 'SET', 'FOR', 'RETURNING', 'VALUES'], true))
          {
            $inFrom = false;
          }
        }

        $out .= $word;
        $previous = $upper;
        continue;
      }

      if ($char === '(')
      {
        $out .= $char;
        $expectTable = false;
        if ($inFrom)
        {
          $fromStack[] = $fromDepth;
          $inFrom = false;
        }
        $parenDepth += 1;
        $previous = '(';
        $i += 1;
        continue;
      }

      if ($char === ')')
      {
        $out .= $char;
        $expectTable = false;
        $parenDepth = max(0, $parenDepth - 1);
        if ($fromStack !== [])
        {
          $fromDepth = array_pop($fromStack);
          $inFrom = true;
        }
        elseif ($parenDepth < $fromDepth)
        {
          $inFrom = false;
        }
        $previous = ')';
        $i += 1;
        continue;
      }

      // A comma at the top level of a FROM/UPDATE table list starts the next table
      if ($char === ',' && $inFrom && $parenDepth === $fromDepth)
      {
        $out .= $char;
        $expectTable = true;
        $previous = ',';
        $i += 1;
        continue;
      }

      $out .= $char;
      if ($expectTable && $char !== '.')
      {
        $expectTable = false;
      }
      if ($char === ':' || $char === '@')
      {
        $parameter = true;
      }
      else
      {
        $parameter = false;
      }
      if (trim($char) !== '')
      {
        $previous = $char;
      }
      $i += 1;
    }

    return $out;
  }

  //---------------------------------------------------------------------------
  /**
   * Prefixes the table names of a schema or sample SQL file.
   *
   * In addition to sql(), this covers the literals that db_init.sql uses for information_schema checks
   * (table_name = 'users') and for the dynamic ALTER TABLE statements that are prepared and executed by MySQL.
   *
   * @param string $sql    The SQL file
   * @param string $prefix The configured prefix
   *
   * @return string
   */
  public static function schema(string $sql, string $prefix): string
  {
    if ($prefix === '' || $sql === '')
    {
      return $sql;
    }

    $sql = self::sql($sql, $prefix);

    // information_schema checks: table_name = 'users' and referenced_table_name = 'products'
    $sql = preg_replace_callback(
      '/\b(table_name|referenced_table_name)\s*=\s*\'([A-Za-z_][A-Za-z0-9_]*)\'/i',
      static function (array $matches) use ($prefix): string {
        if (!in_array(strtolower($matches[2]), self::TABLES, true))
        {
          return $matches[0];
        }

        return $matches[1] . " = '" . $prefix . $matches[2] . "'";
      },
      $sql
    ) ?? $sql;

    // Dynamic DDL that is stored in a string literal and prepared later: 'ALTER TABLE users ...'
    $sql = preg_replace_callback(
      '/\'((?:ALTER|CREATE|DROP|TRUNCATE|RENAME)\s+TABLE\b[^\']*)\'/i',
      static fn (array $matches): string => "'" . self::sql($matches[1], $prefix) . "'",
      $sql
    ) ?? $sql;

    // REFERENCES inside dynamic DDL fragments (for example a CONCAT() that adds a foreign key)
    $sql = preg_replace_callback(
      '/\'([^\']*\bREFERENCES\s+)([A-Za-z_][A-Za-z0-9_]*)([^\']*)\'/i',
      static function (array $matches) use ($prefix): string {
        if (!in_array(strtolower($matches[2]), self::TABLES, true))
        {
          return $matches[0];
        }

        return "'" . $matches[1] . $prefix . $matches[2] . $matches[3] . "'";
      },
      $sql
    ) ?? $sql;

    return $sql;
  }

  //---------------------------------------------------------------------------
  /**
   * MySQL line comments start with "--" followed by white space or a control character.
   *
   * @param string $sql   The statement
   * @param int    $index The character after "--"
   *
   * @return bool
   */
  private static function isCommentStart(string $sql, int $index): bool
  {
    $char = $sql[$index] ?? '';

    return $char === '' || ctype_space($char) || ord($char) < 32;
  }

  //---------------------------------------------------------------------------
  /**
   * @param string $char A character
   *
   * @return bool
   */
  private static function isIdentifierStart(string $char): bool
  {
    return ($char >= 'A' && $char <= 'Z') || ($char >= 'a' && $char <= 'z') || $char === '_';
  }

  //---------------------------------------------------------------------------
  /**
   * @param string $char A character
   *
   * @return bool
   */
  private static function isIdentifierPart(string $char): bool
  {
    return self::isIdentifierStart($char) || ($char >= '0' && $char <= '9') || $char === '$';
  }
}
