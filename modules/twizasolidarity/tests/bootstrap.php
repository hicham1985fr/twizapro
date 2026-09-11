<?php
/**
 * TWIZA Solidarity — test bootstrap.
 *
 * The store has no isolated PrestaShop test environment and its database is the
 * live production one. These tests therefore run WITHOUT PrestaShop and WITHOUT
 * any database connection: they exercise pure PHP structure, contracts and
 * static policy.
 *
 * Anything that genuinely needs a live PrestaShop is covered instead by the
 * controlled lifecycle verification documented in docs/P1_MODULE_LIFECYCLE.md.
 *
 * No test in this suite may connect to a database, truncate a table, reset
 * PrestaShop, remove a module, or touch customer or order data.
 *
 * @license Proprietary
 */

declare(strict_types=1);

if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.2.0');
}
if (!defined('_PS_USE_SQL_SLAVE_')) {
    /* PrestaShop passes this to Db::getInstance() to pick a read replica.
       There is no replica here; the constant only has to exist. */
    define('_PS_USE_SQL_SLAVE_', false);
}

if (!defined('_DB_PREFIX_')) {
    define('_DB_PREFIX_', 'test_');
}
if (!defined('_MYSQL_ENGINE_')) {
    define('_MYSQL_ENGINE_', 'InnoDB');
}
if (!defined('_PS_ROOT_DIR_')) {
    define('_PS_ROOT_DIR_', dirname(__DIR__, 3));
}
if (!defined('_PS_MODULE_DIR_')) {
    define('_PS_MODULE_DIR_', dirname(__DIR__, 2) . '/');
}
if (!defined('_PS_MODE_DEV_')) {
    define('_PS_MODE_DEV_', false);
}

/* Register the module's own PSR-4 autoloader — the object under test. */
require_once dirname(__DIR__) . '/config/autoload.php';

/**
 * Minimal stand-ins so that classes referencing PrestaShop's API can be loaded
 * and reflected upon. They are deliberately inert: none performs I/O.
 */
if (!class_exists('Module')) {
    abstract class Module
    {
        public $name = '';
        public $version = '';
        public $tab = '';
        public $author = '';
        public $need_instance = 0;
        public $bootstrap = false;
        public $displayName = '';
        public $description = '';
        public $confirmUninstall = '';
        public $ps_versions_compliancy = [];
        public $_errors = [];
        public $context;

        public function __construct()
        {
        }

        public function trans($id, array $parameters = [], $domain = null, $locale = null)
        {
            return $id;
        }

        public function l($string, $specific = false)
        {
            return $string;
        }

        public function install()
        {
            return true;
        }

        public function uninstall()
        {
            return true;
        }

        public function enable($force_all = false)
        {
            return true;
        }

        public function disable($force_all = false)
        {
            return true;
        }

        public function registerHook($hook)
        {
            return true;
        }

        public function unregisterHook($hook)
        {
            return true;
        }

        public function getPathUri()
        {
            return '/modules/' . $this->name . '/';
        }

        public static function isInstalled($name)
        {
            return false;
        }

        public static function isEnabled($name)
        {
            return false;
        }

        public static function getModuleIdByName($name)
        {
            return 0;
        }
    }
}

if (!class_exists('Db')) {
    class Db
    {
        public const INSERT_IGNORE = 1;

        public static function getInstance($master = false)
        {
            return new self();
        }

        public function execute($sql)
        {
            return true;
        }

        public function executeS($sql)
        {
            return [];
        }

        public function getValue($sql)
        {
            return false;
        }

        /* Added when the counter gate asked the row behind a sales point.
           `false` is the right answer for a stub that holds no data: the gate
           reads it as "no such point", which is what a suite with no database
           must say. */
        public function getRow($sql, $useCache = true)
        {
            return false;
        }

        public function insert($table, $data, $nullValues = false, $useCache = true, $type = 0)
        {
            return true;
        }

        public function getMsgError()
        {
            return '';
        }
    }
}

/*
 * A Cookie that remembers, without PrestaShop's encryption machinery.
 *
 * `PlanTokenChannel` type-hints the real `\Cookie`, so the tests need
 * something that IS one. The real class needs a running shop; this one needs
 * nothing, and the only behaviour under test is "does it hold a value and
 * give it back".
 */
if (!class_exists('Cookie')) {
    class Cookie
    {
        /** @var array<string, mixed> */
        private $data = [];

        /** @var int how many times write() was called — some tests count it */
        public $writes = 0;

        public function __get($key)
        {
            return $this->data[$key] ?? null;
        }

        public function __set($key, $value)
        {
            $this->data[$key] = $value;
        }

        public function __isset($key)
        {
            return isset($this->data[$key]);
        }

        public function __unset($key)
        {
            unset($this->data[$key]);
        }

        public function write()
        {
            ++$this->writes;

            return true;
        }
    }
}

if (!class_exists('Configuration')) {
    class Configuration
    {
        /** @var array<string,string> */
        public static $store = [];

        public static function get($key, $idLang = null, $idShopGroup = null, $idShop = null, $default = false)
        {
            return self::$store[$key] ?? false;
        }

        public static function updateValue($key, $value)
        {
            self::$store[$key] = (string) $value;

            return true;
        }

        public static function deleteByName($key)
        {
            unset(self::$store[$key]);

            return true;
        }
    }
}

/**
 * PrestaShop's `Validate`, reduced to the one method this module asks of it.
 *
 * The real `isEmail` runs Symfony's loose-mode Email constraint AND
 * egulias' RFC + SwiftMailer validators. Reimplementing that here would be
 * a second, divergent definition of a valid address — the invitation would
 * accept what `Customer` then refuses, or the reverse. `filter_var` is the
 * closest single-expression stand-in, and it is only ever the stand-in:
 * inside PrestaShop the real class exists and this block never defines one.
 */
if (!class_exists('Validate')) {
    class Validate
    {
        public static function isEmail($email)
        {
            if (empty($email)) {
                return false;
            }

            return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
        }
    }
}

if (!function_exists('pSQL')) {
    function pSQL($string, $htmlOK = false)
    {
        return addslashes((string) $string);
    }
}

if (!function_exists('bqSQL')) {
    function bqSQL($string)
    {
        return str_replace('`', '\\`', (string) $string);
    }
}

/**
 * PrestaShop's `Tools`, reduced to the one thing this module asks of it.
 *
 * `PlanTokenChannel` guards every call with `class_exists('\Tools')` so it
 * degrades safely outside PrestaShop — which meant that without this double
 * the POST transport was untestable and silently resolved to "no token"
 * (P8.5). A stand-in that reads the superglobals is enough, and matches what
 * the real one does for a plain scalar.
 */
if (!class_exists('Tools')) {
    class Tools
    {
        public static function getValue($key, $defaultValue = false)
        {
            if (!is_string($key) || $key === '') {
                return false;
            }

            if (isset($_POST[$key])) {
                return $_POST[$key];
            }

            if (isset($_GET[$key])) {
                return $_GET[$key];
            }

            return $defaultValue;
        }

        public static function isSubmit($key)
        {
            return isset($_POST[$key]) || isset($_GET[$key]);
        }
    }
}
