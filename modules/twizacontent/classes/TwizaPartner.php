<?php
/**
 * TWIZA Partner — storage + vocabulary for the « Devenir partenaire » requests.
 *
 * One table, created on demand (the module is already installed on the live
 * shop, so install() will never run again — same self-healing pattern as
 * TwizaBuilder::ensureTables).
 *
 *   twiza_partner_request (who they are, what they want, the free-text pitch,
 *                          the optional deck, and whether the notification mail
 *                          actually went out)
 *
 * The uploaded deck does NOT live under modules/ — it goes to _PS_UPLOAD_DIR_,
 * which ships an Apache "deny from all", so a file that slips past the
 * extension whitelist still cannot be fetched, let alone executed.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaPartner
{
    /** Sub-directory of _PS_UPLOAD_DIR_ holding the presentation decks. */
    const UPLOAD_SUB = 'twiza_partner';

    /** Hard ceiling on the deck, in bytes (the form says « Max. 10 Mo »). */
    const MAX_UPLOAD = 10485760;

    /** Free-text pitch ceiling — mirrors the counter the form draws. */
    const MAX_MESSAGE = 2000;

    /** Submissions accepted from one IP per hour before we start refusing. */
    const RATE_LIMIT = 5;

    /** Configuration key holding the notification recipient. */
    const CONF_EMAIL = 'TWIZA_PARTNER_EMAIL';

    public static function table()
    {
        return _DB_PREFIX_ . 'twiza_partner_request';
    }

    /* =====================================================================
       VOCABULARY
       The keys are what lands in the database and in the mail; the labels are
       rendered by the template, which owns FR/AR copy (see partner.tpl).
       Keeping the keys here means a stored row stays readable after a wording
       change, and the controller can validate a POST without knowing any copy.
       ===================================================================== */
    public static function profiles()
    {
        return ['artisan', 'territoire', 'entreprise', 'autre'];
    }

    public static function partnershipTypes()
    {
        return [
            'referencement',
            'distribution',
            'sourcing',
            'accompagnement',
            'financement',
            'institutionnel',
            'media',
            'autre',
        ];
    }

    /** Extensions accepted for the optional deck — checked against the real name. */
    public static function allowedExtensions()
    {
        return ['pdf', 'ppt', 'pptx', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    }

    /* =====================================================================
       SCHEMA
       ===================================================================== */
    public static function installTable()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . self::table() . '` (
            `id_twiza_partner_request` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_shop` INT UNSIGNED NOT NULL DEFAULT 1,
            `id_lang` INT UNSIGNED NOT NULL DEFAULT 0,
            `profile` VARCHAR(32) NOT NULL DEFAULT "",
            `organisation` VARCHAR(191) NOT NULL DEFAULT "",
            `manager` VARCHAR(191) NOT NULL DEFAULT "",
            `email` VARCHAR(191) NOT NULL DEFAULT "",
            `phone` VARCHAR(64) NOT NULL DEFAULT "",
            `city` VARCHAR(191) NOT NULL DEFAULT "",
            `partnership` VARCHAR(32) NOT NULL DEFAULT "",
            `message` TEXT NULL,
            `document` VARCHAR(255) NOT NULL DEFAULT "",
            `document_name` VARCHAR(255) NOT NULL DEFAULT "",
            `ip` VARCHAR(45) NOT NULL DEFAULT "",
            `mail_sent` TINYINT(1) NOT NULL DEFAULT 0,
            `date_add` DATETIME NULL,
            PRIMARY KEY (`id_twiza_partner_request`),
            KEY `date_add` (`date_add`),
            KEY `email` (`email`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

        return (bool) Db::getInstance()->execute($sql);
    }

    public static function tableExists()
    {
        // getValue()/getRow() append "LIMIT 1", which SHOW TABLES rejects.
        $rows = Db::getInstance()->executeS('SHOW TABLES LIKE "' . pSQL(self::table()) . '"');

        return is_array($rows) && count($rows) > 0;
    }

    /** Create the table if missing (self-heal for an already-installed module). */
    public static function ensureTable()
    {
        if (!self::tableExists()) {
            self::installTable();
        }
    }

    /* =====================================================================
       UPLOAD DIRECTORY
       ===================================================================== */
    public static function uploadDir()
    {
        return _PS_UPLOAD_DIR_ . self::UPLOAD_SUB . '/';
    }

    public static function ensureUploadDir()
    {
        $dir = self::uploadDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && !file_exists($dir . 'index.php')) {
            @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\n");
        }

        return is_dir($dir) && is_writable($dir);
    }

    /* =====================================================================
       WRITES
       ===================================================================== */
    /**
     * @param array $data already-validated values, keyed like the columns
     *
     * @return int the new row id, or 0 on failure
     */
    public static function add(array $data)
    {
        self::ensureTable();

        $row = [
            'id_shop' => (int) Context::getContext()->shop->id,
            'id_lang' => (int) Context::getContext()->language->id,
            'profile' => pSQL($data['profile']),
            'organisation' => pSQL($data['organisation']),
            'manager' => pSQL($data['manager']),
            'email' => pSQL($data['email']),
            'phone' => pSQL($data['phone']),
            'city' => pSQL($data['city']),
            'partnership' => pSQL($data['partnership']),
            'message' => pSQL($data['message'], true),
            'document' => pSQL($data['document']),
            'document_name' => pSQL($data['document_name']),
            'ip' => pSQL(self::clientIp()),
            'mail_sent' => 0,
            'date_add' => date('Y-m-d H:i:s'),
        ];

        if (!Db::getInstance()->insert('twiza_partner_request', $row)) {
            return 0;
        }

        return (int) Db::getInstance()->Insert_ID();
    }

    public static function markMailSent($id)
    {
        return Db::getInstance()->update(
            'twiza_partner_request',
            ['mail_sent' => 1],
            'id_twiza_partner_request = ' . (int) $id
        );
    }

    /* =====================================================================
       READS
       ===================================================================== */
    /** How many requests this IP has filed in the last hour. */
    public static function recentCountForIp()
    {
        self::ensureTable();

        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . self::table() . '`
             WHERE `ip` = "' . pSQL(self::clientIp()) . '"
               AND `date_add` > DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
    }

    /** Human-facing reference for a stored request — quoted back on the mail. */
    public static function reference($id)
    {
        return 'PT-' . date('Y') . '-' . str_pad((string) (int) $id, 5, '0', STR_PAD_LEFT);
    }

    /** Where partnership requests are sent. Falls back to the shop's own address. */
    public static function notifyEmail()
    {
        $configured = trim((string) Configuration::get(self::CONF_EMAIL));
        if ($configured !== '' && Validate::isEmail($configured)) {
            return $configured;
        }

        return (string) Configuration::get('PS_SHOP_EMAIL');
    }

    private static function clientIp()
    {
        $ip = Tools::getRemoteAddr();

        return is_string($ip) ? substr($ip, 0, 45) : '';
    }
}
