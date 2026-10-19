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

/* ADR-343 — the fair allocator is twizaallocation's; its classes are still
   exercised here until its topics move to that module's own suite. */
if (is_file(dirname(__DIR__, 2) . '/twizaallocation/config/autoload.php')) {
    require_once dirname(__DIR__, 2) . '/twizaallocation/config/autoload.php';
}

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

        /**
         * PrestaShop's tag normaliser, reproduced for the suite.
         *
         * The real one strips accents through a table of replacements. The
         * taxonomy compares on its output, so a stub that behaved differently
         * would let a test pass on a normalisation the shop does not use — the
         * exact defect `TaxonomyWordPolicy` exists to prevent. Only the
         * characters this catalogue actually contains are mapped, and the test
         * that matters asserts the POLICY and the ENGINE call the same
         * function rather than that this stub is complete.
         */
        public static function replaceAccentedChars($str)
        {
            $patterns = [
                '/[\x{00C0}-\x{00C5}\x{1E00}\x{0100}\x{0102}\x{0104}\x{00E0}-\x{00E5}\x{1E01}\x{0101}\x{0103}\x{0105}\x{0430}\x{00E6}\x{00C6}]/u' => 'a',
                '/[\x{00C7}\x{0106}\x{0108}\x{010A}\x{010C}\x{00E7}\x{0107}\x{0109}\x{010B}\x{010D}\x{0446}]/u' => 'c',
                '/[\x{00C8}-\x{00CB}\x{0112}\x{0114}\x{0116}\x{0118}\x{011A}\x{00E8}-\x{00EB}\x{0113}\x{0115}\x{0117}\x{0119}\x{011B}\x{0435}\x{044D}]/u' => 'e',
                '/[\x{00CC}-\x{00CF}\x{0128}\x{012A}\x{012C}\x{012E}\x{0130}\x{00EC}-\x{00EF}\x{0129}\x{012B}\x{012D}\x{012F}\x{0131}\x{0438}\x{0456}\x{0457}\x{0439}]/u' => 'i',
                '/[\x{00D1}\x{0143}\x{0145}\x{0147}\x{014A}\x{00F1}\x{0144}\x{0146}\x{0148}\x{014B}\x{043D}]/u' => 'n',
                '/[\x{00D2}-\x{00D6}\x{00D8}\x{014C}\x{014E}\x{0150}\x{00F2}-\x{00F6}\x{00F8}\x{014D}\x{014F}\x{0151}\x{043E}]/u' => 'o',
                '/[\x{00D9}-\x{00DC}\x{0168}\x{016A}\x{016C}\x{016E}\x{0170}\x{0172}\x{00F9}-\x{00FC}\x{0169}\x{016B}\x{016D}\x{016F}\x{0171}\x{0173}\x{0443}]/u' => 'u',
                '/[\x{00DD}\x{0176}\x{0178}\x{00FD}\x{00FF}\x{0177}\x{044B}]/u' => 'y',
                '/[\x{015A}\x{015C}\x{015E}\x{0160}\x{015B}\x{015D}\x{015F}\x{0161}\x{0441}]/u' => 's',
                '/[\x{0179}\x{017B}\x{017D}\x{017A}\x{017C}\x{017E}\x{0437}]/u' => 'z',
            ];

            return (string) preg_replace(array_keys($patterns), array_values($patterns), (string) $str);
        }    }
}
