<?php
/**
 * TWIZA Builder — data-access + resolution layer for the dynamic page builder.
 *
 * Storage (self-healing, created on demand — see ensureTables):
 *   twiza_page        (id, slug, active, position, date_add, date_upd)
 *   twiza_page_lang   (id_page, id_lang, title, meta_title, meta_description)
 *   twiza_section     (id, id_page, type, position, active, settings_json, img_json)
 *   twiza_section_lang(id_section, id_lang, payload_json)
 *
 * A page is an ordered list of section instances. Each section instance's TYPE
 * points at an entry in the section-type catalog (see Twizacontent::sectionCatalog),
 * which supplies its field schema + front template. Text lives per-language in
 * payload_json; images + layout settings are language-neutral (img_json / settings_json).
 *
 * Repeatable columns may be typed 'image' — those values live in img_json under the
 * key "{grp}__{index}__{col}" (never in the per-language payload), so galleries and
 * photo-cards work through the same engine as plain text repeatables.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaBuilder
{
    const UPLOAD_SUB = 'dyn';

    /* ---------- table helpers ---------- */
    public static function tPage()        { return _DB_PREFIX_ . 'twiza_page'; }
    public static function tPageLang()    { return _DB_PREFIX_ . 'twiza_page_lang'; }
    public static function tSection()     { return _DB_PREFIX_ . 'twiza_section'; }
    public static function tSectionLang() { return _DB_PREFIX_ . 'twiza_section_lang'; }

    public static function uploadDir()
    {
        return _PS_MODULE_DIR_ . 'twizacontent/uploads/' . self::UPLOAD_SUB . '/';
    }

    public static function uploadUrl()
    {
        return Context::getContext()->shop->getBaseURL(true) . 'modules/twizacontent/uploads/' . self::UPLOAD_SUB . '/';
    }

    /* =====================================================================
       SCHEMA
       ===================================================================== */
    public static function installTables()
    {
        $engine = _MYSQL_ENGINE_;
        $db = Db::getInstance();
        $ok = true;

        $ok &= $db->execute('CREATE TABLE IF NOT EXISTS `' . self::tPage() . '` (
            `id_twiza_page` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `slug` VARCHAR(191) NOT NULL,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `position` INT NOT NULL DEFAULT 0,
            `date_add` DATETIME NULL,
            `date_upd` DATETIME NULL,
            PRIMARY KEY (`id_twiza_page`),
            UNIQUE KEY `slug` (`slug`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;');

        $ok &= $db->execute('CREATE TABLE IF NOT EXISTS `' . self::tPageLang() . '` (
            `id_twiza_page` INT UNSIGNED NOT NULL,
            `id_lang` INT UNSIGNED NOT NULL,
            `title` VARCHAR(255) NOT NULL DEFAULT "",
            `meta_title` VARCHAR(255) NOT NULL DEFAULT "",
            `meta_description` VARCHAR(512) NOT NULL DEFAULT "",
            PRIMARY KEY (`id_twiza_page`, `id_lang`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;');

        $ok &= $db->execute('CREATE TABLE IF NOT EXISTS `' . self::tSection() . '` (
            `id_twiza_section` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_twiza_page` INT UNSIGNED NOT NULL,
            `type` VARCHAR(64) NOT NULL,
            `position` INT NOT NULL DEFAULT 0,
            `active` TINYINT(1) NOT NULL DEFAULT 1,
            `settings_json` LONGTEXT NULL,
            `img_json` LONGTEXT NULL,
            PRIMARY KEY (`id_twiza_section`),
            KEY `id_twiza_page` (`id_twiza_page`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;');

        $ok &= $db->execute('CREATE TABLE IF NOT EXISTS `' . self::tSectionLang() . '` (
            `id_twiza_section` INT UNSIGNED NOT NULL,
            `id_lang` INT UNSIGNED NOT NULL,
            `payload_json` LONGTEXT NULL,
            PRIMARY KEY (`id_twiza_section`, `id_lang`)
        ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4;');

        return (bool) $ok;
    }

    public static function tablesExist()
    {
        // NB: getValue()/getRow() append "LIMIT 1", which SHOW TABLES rejects —
        // use executeS and count rows instead.
        $rows = Db::getInstance()->executeS('SHOW TABLES LIKE "' . pSQL(self::tPage()) . '"');
        return is_array($rows) && count($rows) > 0;
    }

    /** Create tables if missing (self-heal for an already-installed module). */
    public static function ensureTables()
    {
        if (!self::tablesExist()) {
            self::installTables();
        }
    }

    /* =====================================================================
       PAGES
       ===================================================================== */
    public static function sanitizeSlug($s)
    {
        $s = Tools::strtolower(trim((string) $s));
        // Tools::str2url keeps it URL-safe & transliterated; fall back if empty.
        $slug = Tools::str2url($s);
        $slug = preg_replace('/[^a-z0-9\-]/', '', (string) $slug);
        $slug = trim(preg_replace('/-+/', '-', $slug), '-');
        return $slug;
    }

    /** Reserved slugs that would collide with real routes. */
    public static function slugReserved($slug)
    {
        return in_array($slug, ['', 'index', 'page', 'admin', 'modules', 'content'], true);
    }

    public static function slugExists($slug, $exceptId = 0)
    {
        $sql = 'SELECT COUNT(*) FROM `' . self::tPage() . '`
                WHERE `slug` = "' . pSQL($slug) . '" AND `id_twiza_page` <> ' . (int) $exceptId;
        return (bool) Db::getInstance()->getValue($sql);
    }

    /** @return array list of pages with a `titles` map (id_lang => title). */
    public static function getPages()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . self::tPage() . '` ORDER BY `position` ASC, `id_twiza_page` ASC'
        );
        if (!$rows) {
            return [];
        }
        $langTitles = [];
        foreach (Db::getInstance()->executeS('SELECT * FROM `' . self::tPageLang() . '`') as $lr) {
            $langTitles[(int) $lr['id_twiza_page']][(int) $lr['id_lang']] = $lr['title'];
        }
        foreach ($rows as &$r) {
            $id = (int) $r['id_twiza_page'];
            $r['titles'] = isset($langTitles[$id]) ? $langTitles[$id] : [];
            $r['section_count'] = (int) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . self::tSection() . '` WHERE `id_twiza_page` = ' . $id
            );
        }
        unset($r);
        return $rows;
    }

    public static function getPage($id)
    {
        $id = (int) $id;
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . self::tPage() . '` WHERE `id_twiza_page` = ' . $id
        );
        if (!$row) {
            return null;
        }
        $row['lang'] = [];
        foreach (Db::getInstance()->executeS(
            'SELECT * FROM `' . self::tPageLang() . '` WHERE `id_twiza_page` = ' . $id
        ) as $lr) {
            $row['lang'][(int) $lr['id_lang']] = $lr;
        }
        return $row;
    }

    public static function getPageBySlug($slug, $activeOnly = true)
    {
        $sql = 'SELECT id_twiza_page FROM `' . self::tPage() . '`
                WHERE `slug` = "' . pSQL($slug) . '"' . ($activeOnly ? ' AND `active` = 1' : '');
        $id = (int) Db::getInstance()->getValue($sql);
        return $id ? self::getPage($id) : null;
    }

    /** @return int new page id (0 on failure). */
    public static function createPage($slug, array $titlesPerLang)
    {
        $slug = self::sanitizeSlug($slug);
        if (self::slugReserved($slug) || self::slugExists($slug)) {
            return 0;
        }
        $now = date('Y-m-d H:i:s');
        $pos = (int) Db::getInstance()->getValue('SELECT IFNULL(MAX(position),0)+1 FROM `' . self::tPage() . '`');
        $ok = Db::getInstance()->insert('twiza_page', [
            'slug' => pSQL($slug),
            'active' => 1,
            'position' => $pos,
            'date_add' => pSQL($now),
            'date_upd' => pSQL($now),
        ]);
        if (!$ok) {
            return 0;
        }
        $id = (int) Db::getInstance()->Insert_ID();
        foreach (Language::getLanguages(false) as $l) {
            $idLang = (int) $l['id_lang'];
            $title = isset($titlesPerLang[$idLang]) ? $titlesPerLang[$idLang] : $slug;
            Db::getInstance()->insert('twiza_page_lang', [
                'id_twiza_page' => $id,
                'id_lang' => $idLang,
                'title' => pSQL($title),
                'meta_title' => pSQL($title),
                'meta_description' => '',
            ]);
        }
        return $id;
    }

    public static function updatePage($id, $slug, $active, array $titlesPerLang, array $metaTitle = [], array $metaDesc = [])
    {
        $id = (int) $id;
        $slug = self::sanitizeSlug($slug);
        if (self::slugReserved($slug) || self::slugExists($slug, $id)) {
            return false;
        }
        Db::getInstance()->update('twiza_page', [
            'slug' => pSQL($slug),
            'active' => (int) (bool) $active,
            'date_upd' => pSQL(date('Y-m-d H:i:s')),
        ], 'id_twiza_page = ' . $id);

        foreach (Language::getLanguages(false) as $l) {
            $idLang = (int) $l['id_lang'];
            $data = [
                'title' => pSQL(isset($titlesPerLang[$idLang]) ? $titlesPerLang[$idLang] : ''),
                'meta_title' => pSQL(isset($metaTitle[$idLang]) ? $metaTitle[$idLang] : ''),
                'meta_description' => pSQL(isset($metaDesc[$idLang]) ? $metaDesc[$idLang] : ''),
            ];
            $exists = (bool) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . self::tPageLang() . '` WHERE id_twiza_page=' . $id . ' AND id_lang=' . $idLang
            );
            if ($exists) {
                Db::getInstance()->update('twiza_page_lang', $data, 'id_twiza_page=' . $id . ' AND id_lang=' . $idLang);
            } else {
                Db::getInstance()->insert('twiza_page_lang', array_merge($data, [
                    'id_twiza_page' => $id, 'id_lang' => $idLang,
                ]));
            }
        }
        return true;
    }

    public static function togglePage($id)
    {
        $id = (int) $id;
        Db::getInstance()->execute(
            'UPDATE `' . self::tPage() . '` SET `active` = 1 - `active` WHERE `id_twiza_page` = ' . $id
        );
    }

    /** Delete a page, its sections, their per-lang rows, and all uploaded images. */
    public static function deletePage($id)
    {
        $id = (int) $id;
        foreach (self::getSections($id) as $s) {
            self::deleteSectionImages($s);
        }
        $secIds = Db::getInstance()->executeS(
            'SELECT id_twiza_section FROM `' . self::tSection() . '` WHERE id_twiza_page = ' . $id
        );
        if ($secIds) {
            $ids = implode(',', array_map(function ($r) { return (int) $r['id_twiza_section']; }, $secIds));
            Db::getInstance()->execute('DELETE FROM `' . self::tSectionLang() . '` WHERE id_twiza_section IN (' . $ids . ')');
        }
        Db::getInstance()->execute('DELETE FROM `' . self::tSection() . '` WHERE id_twiza_page = ' . $id);
        Db::getInstance()->execute('DELETE FROM `' . self::tPageLang() . '` WHERE id_twiza_page = ' . $id);
        Db::getInstance()->execute('DELETE FROM `' . self::tPage() . '` WHERE id_twiza_page = ' . $id);
        return true;
    }

    /* =====================================================================
       SECTIONS
       ===================================================================== */
    public static function getSections($idPage, $activeOnly = false)
    {
        $idPage = (int) $idPage;
        $where = 'id_twiza_page = ' . $idPage . ($activeOnly ? ' AND active = 1' : '');
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . self::tSection() . '` WHERE ' . $where . ' ORDER BY position ASC, id_twiza_section ASC'
        );
        if (!$rows) {
            return [];
        }
        foreach ($rows as &$r) {
            $r['settings'] = json_decode($r['settings_json'], true) ?: [];
            $r['images'] = json_decode($r['img_json'], true) ?: [];
            $r['payload'] = [];
            foreach (Db::getInstance()->executeS(
                'SELECT id_lang, payload_json FROM `' . self::tSectionLang() . '` WHERE id_twiza_section = ' . (int) $r['id_twiza_section']
            ) as $pr) {
                $r['payload'][(int) $pr['id_lang']] = json_decode($pr['payload_json'], true) ?: [];
            }
        }
        unset($r);
        return $rows;
    }

    public static function getSection($id)
    {
        $id = (int) $id;
        $r = Db::getInstance()->getRow('SELECT * FROM `' . self::tSection() . '` WHERE id_twiza_section = ' . $id);
        if (!$r) {
            return null;
        }
        $r['settings'] = json_decode($r['settings_json'], true) ?: [];
        $r['images'] = json_decode($r['img_json'], true) ?: [];
        $r['payload'] = [];
        foreach (Db::getInstance()->executeS(
            'SELECT id_lang, payload_json FROM `' . self::tSectionLang() . '` WHERE id_twiza_section = ' . $id
        ) as $pr) {
            $r['payload'][(int) $pr['id_lang']] = json_decode($pr['payload_json'], true) ?: [];
        }
        return $r;
    }

    public static function createSection($idPage, $type)
    {
        $idPage = (int) $idPage;
        $pos = (int) Db::getInstance()->getValue(
            'SELECT IFNULL(MAX(position),0)+1 FROM `' . self::tSection() . '` WHERE id_twiza_page = ' . $idPage
        );
        Db::getInstance()->insert('twiza_section', [
            'id_twiza_page' => $idPage,
            'type' => pSQL($type),
            'position' => $pos,
            'active' => 1,
            'settings_json' => '{}',
            'img_json' => '{}',
        ]);
        return (int) Db::getInstance()->Insert_ID();
    }

    public static function toggleSection($id)
    {
        $id = (int) $id;
        Db::getInstance()->execute(
            'UPDATE `' . self::tSection() . '` SET active = 1 - active WHERE id_twiza_section = ' . $id
        );
    }

    public static function deleteSection($id)
    {
        $s = self::getSection($id);
        if (!$s) {
            return false;
        }
        self::deleteSectionImages($s);
        $id = (int) $id;
        Db::getInstance()->execute('DELETE FROM `' . self::tSectionLang() . '` WHERE id_twiza_section = ' . $id);
        Db::getInstance()->execute('DELETE FROM `' . self::tSection() . '` WHERE id_twiza_section = ' . $id);
        return true;
    }

    private static function deleteSectionImages($section)
    {
        $imgs = is_array($section['images']) ? $section['images'] : (json_decode($section['img_json'], true) ?: []);
        $dir = self::uploadDir();
        foreach ($imgs as $file) {
            if ($file && file_exists($dir . $file)) {
                @unlink($dir . $file);
            }
        }
    }

    /** Move a section up/down within its page (swaps positions with the neighbour). */
    public static function moveSection($id, $dir)
    {
        $id = (int) $id;
        $s = self::getSection($id);
        if (!$s) {
            return false;
        }
        $idPage = (int) $s['id_twiza_page'];
        $pos = (int) $s['position'];
        $op = ($dir === 'up') ? '<' : '>';
        $order = ($dir === 'up') ? 'DESC' : 'ASC';
        // NB: Db::getRow() appends its own "LIMIT 1" — must not add one here.
        $neighbour = Db::getInstance()->getRow(
            'SELECT id_twiza_section, position FROM `' . self::tSection() . '`
             WHERE id_twiza_page = ' . $idPage . ' AND position ' . $op . ' ' . $pos . '
             ORDER BY position ' . $order
        );
        if (!$neighbour) {
            return false; // already at boundary
        }
        $nid = (int) $neighbour['id_twiza_section'];
        $npos = (int) $neighbour['position'];
        Db::getInstance()->execute('UPDATE `' . self::tSection() . '` SET position = ' . $npos . ' WHERE id_twiza_section = ' . $id);
        Db::getInstance()->execute('UPDATE `' . self::tSection() . '` SET position = ' . $pos . ' WHERE id_twiza_section = ' . $nid);
        return true;
    }

    /** Persist per-language payload + language-neutral settings for one section. */
    public static function saveSectionText($id, array $payloadPerLang, array $settings)
    {
        $id = (int) $id;
        Db::getInstance()->update('twiza_section', [
            'settings_json' => pSQL(json_encode($settings, JSON_UNESCAPED_UNICODE), true),
        ], 'id_twiza_section = ' . $id);

        foreach ($payloadPerLang as $idLang => $payload) {
            $idLang = (int) $idLang;
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            $exists = (bool) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . self::tSectionLang() . '` WHERE id_twiza_section=' . $id . ' AND id_lang=' . $idLang
            );
            if ($exists) {
                Db::getInstance()->update('twiza_section_lang', [
                    'payload_json' => pSQL($json, true),
                ], 'id_twiza_section=' . $id . ' AND id_lang=' . $idLang);
            } else {
                Db::getInstance()->insert('twiza_section_lang', [
                    'id_twiza_section' => $id,
                    'id_lang' => $idLang,
                    'payload_json' => pSQL($json, true),
                ]);
            }
        }
    }

    /** Persist the whole image map (slot => filename) for one section. */
    public static function saveSectionImages($id, array $imgMap)
    {
        Db::getInstance()->update('twiza_section', [
            'img_json' => pSQL(json_encode($imgMap, JSON_UNESCAPED_UNICODE), true),
        ], 'id_twiza_section = ' . (int) $id);
    }

    /* =====================================================================
       FRONT RESOLUTION
       Merge stored payload/settings/images into a flat view-model the section
       template consumes. $typeDef is the catalog entry for this section type.
       ===================================================================== */
    public static function resolveSection($section, $idLang, array $typeDef)
    {
        $idLang = (int) $idLang;
        $payload = isset($section['payload'][$idLang]) ? $section['payload'][$idLang] : [];
        $settings = is_array($section['settings']) ? $section['settings'] : [];
        $imgMap = is_array($section['images']) ? $section['images'] : [];
        $uplUrl = self::uploadUrl();
        $dir = self::uploadDir();

        $vm = [];

        // scalar fields
        foreach (isset($typeDef['fields']) ? $typeDef['fields'] : [] as $f) {
            $k = $f['key'];
            $vm[$k] = isset($payload[$k]) ? $payload[$k] : (isset($f['default']) ? $f['default'] : '');
        }

        // fixed image slots
        foreach (isset($typeDef['images']) ? $typeDef['images'] : [] as $im) {
            $slot = $im['slot'];
            $file = isset($imgMap[$slot]) ? $imgMap[$slot] : '';
            $vm[$slot] = ($file && file_exists($dir . $file)) ? ($uplUrl . $file) : '';
        }

        // repeatable groups (text/textarea cols from payload; image cols from img_json)
        foreach (isset($typeDef['repeat']) ? $typeDef['repeat'] : [] as $rep) {
            $grp = $rep['grp'];
            $rows = isset($payload[$grp]) && is_array($payload[$grp]) ? $payload[$grp] : [];
            // image-only groups have no text payload — derive row count from img keys
            $imgRowCount = 0;
            foreach ($imgMap as $key => $_) {
                if (strpos($key, $grp . '__') === 0) {
                    $n = (int) explode('__', $key)[1];
                    $imgRowCount = max($imgRowCount, $n + 1);
                }
            }
            $count = max(count($rows), $imgRowCount);
            $out = [];
            for ($i = 0; $i < $count; $i++) {
                $row = [];
                foreach ($rep['cols'] as $col) {
                    $ck = $col[0];
                    $type = isset($col[2]) ? $col[2] : 'text';
                    if ($type === 'image') {
                        $file = isset($imgMap[$grp . '__' . $i . '__' . $ck]) ? $imgMap[$grp . '__' . $i . '__' . $ck] : '';
                        $row[$ck] = ($file && file_exists($dir . $file)) ? ($uplUrl . $file) : '';
                    } else {
                        $row[$ck] = isset($rows[$i][$ck]) ? $rows[$i][$ck] : '';
                    }
                }
                $out[] = $row;
            }
            $vm[$grp] = $out;
        }

        // settings (layout options)
        foreach (isset($typeDef['settings']) ? $typeDef['settings'] : [] as $st) {
            $k = $st['key'];
            $vm['opt_' . $k] = isset($settings[$k]) ? $settings[$k] : (isset($st['default']) ? $st['default'] : '');
        }

        return $vm;
    }
}
