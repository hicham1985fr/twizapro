<?php
/**
 * TWIZA — Cooperative entity.
 *
 * A cooperative has a name + description (per language), an image, a territoire
 * (a reference to one of the theme's territoire CMS pages, e.g. 11=Khémisset,
 * 12=Bejaâd) and a set of assigned products. A product may belong to several
 * cooperatives, so a product can display one badge per cooperative it makes.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class Cooperative extends ObjectModel
{
    /** @var int territoire = CMS page id (see Configuration COOPMAKER_TERRITOIRES) */
    public $id_territoire;
    /** @var bool */
    public $active = 1;
    /** @var int */
    public $position;
    public $date_add;
    public $date_upd;

    /** @var string|array lang */
    public $name;
    /** @var string|array lang */
    public $description;
    /** @var string|array lang */
    public $link_rewrite;

    public static $definition = [
        'table' => 'cooperative',
        'primary' => 'id_cooperative',
        'multilang' => true,
        'fields' => [
            'id_territoire' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'position' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            // lang
            'name' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName', 'required' => true, 'size' => 128],
            'description' => ['type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml', 'size' => 4000],
            'link_rewrite' => ['type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isLinkRewrite', 'size' => 128],
        ],
    ];

    /* -------------------------------------------------------------------- */
    /* Product assignment                                                    */
    /* -------------------------------------------------------------------- */

    /** @return int[] ids of assigned products */
    public function getProductIds()
    {
        if (!$this->id) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative` = ' . (int) $this->id
        );

        return $rows ? array_map('intval', array_column($rows, 'id_product')) : [];
    }

    /**
     * Replace the product set for this cooperative. A product may belong to
     * several cooperatives, so this only touches the rows for this cooperative
     * and never detaches a product from the others.
     *
     * @param int[] $ids
     */
    public function setProducts(array $ids)
    {
        /* ── retired ────────────────────────────────────────────────────────
           Product assignment moved to twizasolidarity: an offer carries a
           price, a lead time and an execution mode, none of which this screen
           can capture. Writing to `cooperative_product` would succeed and
           change nothing anybody reads, which is worse than refusing — a
           silent no-op is discovered months later, by somebody wondering why
           their edit never took. */
        throw new PrestaShopException(
            'Product assignment now lives in twizasolidarity offers. '
            . 'This screen no longer writes.');
        if (!$this->id) {
            return false;
        }
        $db = Db::getInstance();
        $db->delete('cooperative_product', 'id_cooperative = ' . (int) $this->id);

        $ids = array_unique(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return true;
        }

        $pos = 0;
        $values = [];
        foreach ($ids as $idp) {
            $values[] = ['id_cooperative' => (int) $this->id, 'id_product' => $idp, 'position' => $pos++];
        }

        return $db->insert('cooperative_product', $values);
    }

    /**
     * Active cooperatives a given product is assigned to.
     *
     * @return array list of ['id_cooperative','name','link_rewrite']
     */
    public static function getProductCooperatives($id_product, $id_lang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT c.`id_ts_cooperative` AS id_cooperative,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                       ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . (int) $id_lang . '
              WHERE o.`id_product` = ' . (int) $id_product . ' AND c.`active` = 1
              ORDER BY name ASC'
        );

        return $rows ?: [];
    }

    /**
     * First active cooperative a product is assigned to (or null). Kept for
     * callers that only need a single cooperative.
     *
     * @return array|null ['id_cooperative','name','link_rewrite']
     */
    public static function getProductCooperative($id_product, $id_lang)
    {
        $rows = self::getProductCooperatives($id_product, $id_lang);

        return $rows ? $rows[0] : null;
    }

    /* -------------------------------------------------------------------- */
    /* Listing                                                               */
    /* -------------------------------------------------------------------- */

    /**
     * @return array list of cooperatives with their lang fields + territoire id
     */
    /**
     * The cooperative directory, read from twizasolidarity.
     *
     * ┌────────────────────────────────────────────────────────────────────┐
     * │  THIS MODULE NO LONGER OWNS THE COOPERATIVES. IT ONLY SHOWS THEM.  │
     * │                                                                    │
     * │  The 195 rows this module used to hold were migrated into          │
     * │  `ts_cooperative`, each with an account, before this module was    │
     * │  due for removal. Two jobs lived here: a registry and a public     │
     * │  page. The registry is now redundant; the page is not, and there   │
     * │  is no copy of it anywhere.                                        │
     * │                                                                    │
     * │  So the page stays and its data source moved. `qb0j_cooperative`   │
     * │  is no longer read by anything.                                    │
     * └────────────────────────────────────────────────────────────────────┘
     *
     * BEING LISTED HERE IS NOT BEING ALLOWED TO SUPPLY. This asks only for
     * `active`, while allocation additionally requires approved AND verified
     * (P17-E4). A cooperative can be shown on the site while its commercial
     * terms are still being negotiated — which is the case for 194 of them.
     */
    public static function getCooperatives($id_lang, $only_active = true, $limit = null)
    {
        $sql = 'SELECT c.`id_ts_cooperative` AS id_cooperative,
                       0 AS id_territoire,
                       c.`active`,
                       COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name,
                       cl.`short_description` AS description
                  FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
                  LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                         ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                        AND cl.`id_lang` = ' . (int) $id_lang
                . ($only_active ? ' WHERE c.`active` = 1' : '')
                . ' ORDER BY c.`legal_name` ASC';

        if ($limit !== null) {
            $sql .= ' LIMIT ' . (int) $limit;
        }

        $rows = Db::getInstance()->executeS($sql) ?: [];

        /* `ts_cooperative` has no slug: it is a supply record, not a page. The
           detail route keys on the id and carries the slug for readability
           only, so generating it here loses nothing. */
        foreach ($rows as &$row) {
            $row['link_rewrite'] = Tools::link_rewrite((string) $row['name']);
        }

        return $rows;
    }

    /** One cooperative by id, in the same shape as the list. */
    public static function getOne($id, $id_lang)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT c.`id_ts_cooperative` AS id_cooperative, 0 AS id_territoire, c.`active`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name,
                    cl.`short_description` AS description
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . (int) $id_lang . '
              WHERE c.`id_ts_cooperative` = ' . (int) $id . ' AND c.`active` = 1');

        if (!$rows) {
            return null;
        }

        $row = $rows[0];
        $row['link_rewrite'] = Tools::link_rewrite((string) $row['name']);

        return $row;
    }

    /** Count of products assigned to this cooperative */
    public function countProducts()
    {
        /* The 908 links became draft offers in twizasolidarity. Counting
           offers rather than the retired link table keeps the badge true
           as the catalogue changes. */
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative` = ' . (int) $this->id
        );
    }

    public function delete()
    {
        Db::getInstance()->delete('cooperative_product', 'id_cooperative = ' . (int) $this->id);
        @unlink(self::getImageDir() . (int) $this->id . '.jpg');

        return parent::delete();
    }

    /* -------------------------------------------------------------------- */
    /* Image                                                                 */
    /* -------------------------------------------------------------------- */

    /**
     * A lightweight stand-in carrying only what the card needs.
     *
     * `new Cooperative($id)` used to serve this, but the ids are
     * twizasolidarity's now and the ObjectModel is bound to the retired table.
     * Rather than load nothing and render a placeholder for all 196, this
     * returns an object that answers the two questions a card actually asks:
     * has it a photograph, and how many products does it offer.
     */
    public static function viewOf($id)
    {
        $view = new self();
        $view->id = (int) $id;

        return $view;
    }

    /** Products this cooperative offers, from twizasolidarity. */
    public static function productIdsFor($id)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT DISTINCT o.`id_product`
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
              WHERE o.`id_ts_cooperative` = ' . (int) $id);

        return $rows ? array_map('intval', array_column($rows, 'id_product')) : [];
    }
    public static function getImageDir()
    {
        /* Copied to twizasolidarity and renamed from the old id to the new
           one during the migration, so this module can be removed without
           taking 195 photographs with it. */
        return _PS_MODULE_DIR_ . 'twizasolidarity/views/img/cooperatives/';
    }

    public function hasImage()
    {
        return $this->id && file_exists(self::getImageDir() . (int) $this->id . '.jpg');
    }

    public function getImageUrl()
    {
        $base = _MODULE_DIR_ . 'twizasolidarity/views/img/cooperatives/';
        if ($this->hasImage()) {
            return $base . (int) $this->id . '.jpg?t=' . (int) @filemtime(self::getImageDir() . (int) $this->id . '.jpg');
        }

        return _MODULE_DIR_ . 'twizasolidarity/views/img/cooperatives/placeholder.svg';
    }
}
