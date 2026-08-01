<?php
/**
 * TWIZA Solidarity — an in-memory stand-in for PrestaShop's `Db`.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS TOUCHES NO DATABASE. NOT THE STORE'S, NOT ANY OTHER.              │
 * │                                                                         │
 * │  It exists so the created/adopted rollback contract can be proven by    │
 * │  EXECUTION rather than by reading the code — without using the live     │
 * │  store as a disposable database, and without a CREATE/DROP cycle on a   │
 * │  production server.                                                     │
 * │                                                                         │
 * │  It understands exactly the four things SchemaInstaller does:           │
 * │  `SHOW TABLES LIKE`, `CREATE TABLE`, `DROP TABLE` and error reporting.  │
 * │  Anything else returns a harmless empty result, because anything else   │
 * │  is outside what this proof is about.                                   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

final class InMemoryDb extends Db
{
    /** @var array<string, bool> table name (with prefix) => exists */
    private $tables = [];

    /** @var string[] every statement this double was asked to run */
    private $statements = [];

    /** @var string */
    private $error = '';

    /**
     * Tables that must refuse to be created, so a failure can be induced at a
     * chosen point rather than by breaking something real.
     *
     * @var array<string, bool>
     */
    private $failCreateFor = [];

    /**
     * @param string[] $existingTables tables present BEFORE the run, without prefix
     */
    public function __construct(array $existingTables = [])
    {
        /* Deliberately no parent::__construct(): that would open a connection. */
        foreach ($existingTables as $table) {
            $this->tables[_DB_PREFIX_ . $table] = true;
        }
    }

    /** Make `CREATE TABLE` fail for this table, to induce a controlled failure. */
    public function failCreateOf(string $tableWithoutPrefix): void
    {
        $this->failCreateFor[_DB_PREFIX_ . $tableWithoutPrefix] = true;
    }

    /** @return string[] tables present now, without the prefix */
    public function tableNames(): array
    {
        $out = [];
        foreach (array_keys($this->tables) as $full) {
            $out[] = substr($full, strlen(_DB_PREFIX_));
        }
        sort($out);

        return $out;
    }

    /** @return string[] */
    public function statements(): array
    {
        return $this->statements;
    }

    /* ═══════════════════ The four behaviours that matter ═══════════════════ */

    public function execute($sql, $use_cache = true)
    {
        $sql = (string) $sql;
        $this->statements[] = $sql;
        $this->error = '';

        if (preg_match('/CREATE TABLE(?: IF NOT EXISTS)? `([^`]+)`/i', $sql, $m) === 1) {
            $table = $m[1];

            if (isset($this->failCreateFor[$table])) {
                $this->error = 'Induced failure creating ' . $table;

                return false;
            }

            $this->tables[$table] = true;

            return true;
        }

        if (preg_match('/DROP TABLE(?: IF EXISTS)? `([^`]+)`/i', $sql, $m) === 1) {
            unset($this->tables[$m[1]]);

            return true;
        }

        return true;
    }

    public function executeS($sql, $array = true, $use_cache = true)
    {
        $sql = (string) $sql;
        $this->statements[] = $sql;

        if (preg_match('/SHOW TABLES LIKE \'([^\']+)\'/i', $sql, $m) === 1) {
            $pattern = $m[1];

            /* SHOW TABLES LIKE takes a LIKE pattern, so `_` is a single-character
               wildcard. The module escapes it as `\_`; treat both forms. */
            $regex = '/^' . str_replace(['\\_', '%', '_'], ['_', '.*', '.'], preg_quote($pattern, '/')) . '$/i';
            $regex = str_replace(['\\.\\*', '\\.'], ['.*', '.'], $regex);

            $rows = [];
            foreach (array_keys($this->tables) as $table) {
                if (preg_match($regex, $table) === 1) {
                    $rows[] = ['Tables_in_test' => $table];
                }
            }

            return $rows;
        }

        return [];
    }

    public function getValue($sql, $use_cache = true)
    {
        $this->statements[] = (string) $sql;

        return false;
    }

    public function getRow($sql, $use_cache = true)
    {
        $this->statements[] = (string) $sql;

        return false;
    }

    public function getMsgError($query = false)
    {
        return $this->error;
    }

    /* ═══════════════════ Inert implementations ═══════════════════ */

    public function connect()
    {
        return null;
    }

    public function disconnect()
    {
        return null;
    }

    protected function _query($sql)
    {
        return false;
    }

    protected function _numRows($result)
    {
        return 0;
    }

    public function Insert_ID()
    {
        return 0;
    }

    public function Affected_Rows()
    {
        return 0;
    }

    public function nextRow($result = false)
    {
        return false;
    }

    protected function getAll($result = false)
    {
        return [];
    }

    public function getVersion()
    {
        return 'in-memory';
    }

    public function _escape($str)
    {
        return addslashes((string) $str);
    }

    public function getNumberError()
    {
        return 0;
    }

    public function set_db($db_name)
    {
        return true;
    }

    public function getBestEngine()
    {
        return 'InnoDB';
    }
}
