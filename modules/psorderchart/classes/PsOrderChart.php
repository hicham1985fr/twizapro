<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class PsOrderChartData
{
    /**
     * Returns the status group map keyed by group slug.
     * Each group maps to integer id_order_state IDs from the native ps_orders table.
     * No slug-based lookup — all filtering is by id_order_state IN (...).
     * If ever added new PS order statuses later, only need to add their integer ID to the relevant group in the mapping array — nothing else changes
     */
    protected static function getStatusGroupMap()
    {
        return array(
            'en_cours' => array(
                'label'  => 'En cours',
                'color'  => '#F5C518',
                'ids'    => array(1, 2, 3, 4, 9, 10, 11, 13, 14, 18, 19, 20, 24),
            ),
            'livree' => array(
                'label'  => 'Livrée',
                'color'  => '#59A14F',
                'ids'    => array(5),
            ),
            'annulee' => array(
                'label'  => 'Commande annulée',
                'color'  => '#E15759',
                'ids'    => array(6, 8, 12, 15, 16, 17),
            ),
            'livraison_annulee' => array(
                'label'  => 'Livraison annulée',
                'color'  => '#9E9E9E',
                'ids'    => array(7, 21, 22, 23),
            ),
        );
    }

    /**
     * Builds a SQL IN clause string (e.g. "(1,2,3)") from the integer IDs of a group.
     */
    protected static function buildInClause(array $ids)
    {
        if (empty($ids)) {
            return '(0)';
        }
        return '(' . implode(',', array_map('intval', $ids)) . ')';
    }

    /**
     * Builds a reverse lookup: id_order_state (int) => group key (string).
     */
    protected static function buildIdToGroupMap()
    {
        $groupMap = self::getStatusGroupMap();
        $idToGroup = array();
        foreach ($groupMap as $groupKey => $groupDef) {
            foreach ($groupDef['ids'] as $id) {
                $idToGroup[(int) $id] = $groupKey;
            }
        }
        return $idToGroup;
    }

    // ─────────────────────────────────────────────
    //  Admin Dashboard Data
    // ─────────────────────────────────────────────

    public static function getAdminDashboardData($date_from, $date_to, $id_order_state, $id_lang)
    {
        $filters = self::normalizeDateFilters($date_from, $date_to);
        $filters['id_order_state'] = ($id_order_state !== null && $id_order_state !== '') ? $id_order_state : null;

        $fromTs = strtotime((string) $filters['date_from']);
        $toTs = strtotime((string) $filters['date_to']);
        $days = 1;
        if ($fromTs !== false && $toTs !== false) {
            $days = (int) ceil(($toTs - $fromTs) / 86400);
            if ($days < 1) {
                $days = 1;
            }
        }
        $filters['days'] = $days;

        $groupMap = self::getStatusGroupMap();

        $where = " o.date_add >= '" . pSQL($filters['date_from']) . " 00:00:00'"
            . " AND o.date_add <= '" . pSQL($filters['date_to']) . " 23:59:59'";

        // Apply status filter — support both group key and raw numeric id_order_state
        if ($filters['id_order_state'] !== null) {
            $filterVal = (string) $filters['id_order_state'];
            if (isset($groupMap[$filterVal])) {
                $inClause = self::buildInClause($groupMap[$filterVal]['ids']);
                $where .= ' AND o.current_state IN ' . $inClause;
            } elseif (is_numeric($filterVal)) {
                $where .= ' AND o.current_state = ' . (int) $filterVal;
            }
        }

        $totalsSql = 'SELECT'
            . ' COUNT(o.id_order) AS total_orders,'
            . ' COALESCE(SUM(o.total_paid_tax_incl), 0) AS total_paid,'
            . ' COALESCE(AVG(o.total_paid_tax_incl), 0) AS avg_total'
            . ' FROM ' . _DB_PREFIX_ . 'orders o'
            . ' WHERE ' . $where;

        $totals = Db::getInstance()->getRow($totalsSql);
        $totalOrders = isset($totals['total_orders']) ? (int) $totals['total_orders'] : 0;

        $distSql = 'SELECT'
            . ' o.current_state AS id_order_state,'
            . ' osl.name AS name,'
            . ' COUNT(o.id_order) AS nb'
            . ' FROM ' . _DB_PREFIX_ . 'orders o'
            . ' LEFT JOIN ' . _DB_PREFIX_ . 'order_state_lang osl'
            . ' ON (o.current_state = osl.id_order_state AND osl.id_lang = ' . (int) $id_lang . ')'
            . ' WHERE ' . $where
            . ' GROUP BY o.current_state, osl.name'
            . ' ORDER BY nb DESC';

        $rows = Db::getInstance()->executeS($distSql);

        $groupDist = self::groupDistributionByBucket($rows, $totalOrders);
        $distribution = $groupDist['distribution'];
        $topStatus = $groupDist['top_status'];

        $avgOrdersPerDay = 0.0;
        $globalSql = 'SELECT'
            . ' MIN(o.date_add) AS first_date,'
            . ' COUNT(o.id_order) AS total_orders'
            . ' FROM ' . _DB_PREFIX_ . 'orders o';
        $global = Db::getInstance()->getRow($globalSql);
        if (!empty($global) && !empty($global['first_date'])) {
            $firstTs = strtotime((string) $global['first_date']);
            $nowTs = time();
            if ($firstTs !== false && $nowTs > $firstTs) {
                $daysSinceStart = (int) ceil(($nowTs - $firstTs) / 86400);
                if ($daysSinceStart < 1) {
                    $daysSinceStart = 1;
                }
                $avgOrdersPerDay = ((int) ($global['total_orders'] ?? 0)) / $daysSinceStart;
            }
        }

        // Build status_options from the 4 broad groups
        $statusOptions = array();
        foreach ($groupMap as $groupKey => $groupDef) {
            $statusOptions[] = array(
                'id_order_state' => $groupKey,
                'name'           => $groupDef['label'],
            );
        }

        return array(
            'filters'       => $filters,
            'totals'        => array(
                'total_orders' => $totalOrders,
                'total_paid'   => null,
                'avg_total'    => (float) $avgOrdersPerDay,
            ),
            'top_status'    => $topStatus,
            'distribution'  => $distribution,
            'status_options' => $statusOptions,
            'source'        => 'ps_orders',
        );
    }

    // ─────────────────────────────────────────────
    //  Admin Product Stats
    // ─────────────────────────────────────────────

    public static function getAdminProductStats($date_from, $date_to, $id_order_state, $id_lang, $id_feature_value, $min_orders = 0)
    {
        $filters = self::normalizeDateFilters($date_from, $date_to);
        $filters['id_order_state'] = ($id_order_state !== null && $id_order_state !== '') ? $id_order_state : null;
        $filters['min_orders'] = (int) $min_orders;
        if ($filters['min_orders'] < 0) {
            $filters['min_orders'] = 0;
        }

        $fromTs = strtotime((string) $filters['date_from']);
        $toTs = strtotime((string) $filters['date_to']);
        $days = 1;
        if ($fromTs !== false && $toTs !== false) {
            $days = (int) ceil(($toTs - $fromTs) / 86400);
            if ($days < 1) {
                $days = 1;
            }
        }
        $filters['days'] = $days;

        $idFeatureValue = ($id_feature_value !== null && $id_feature_value !== '') ? (int) $id_feature_value : null;

        return self::getPsOrdersAdminProductStats($filters, (int) $id_lang, $idFeatureValue);
    }

    // ─────────────────────────────────────────────
    //  KPI Dashboard Data — PS orders only
    // ─────────────────────────────────────────────

    public static function getKpiDashboardData($date_from, $date_to)
    {
        $filters = self::normalizeDateFilters($date_from, $date_to);

        $fromTs = strtotime((string) $filters['date_from']);
        $toTs   = strtotime((string) $filters['date_to']);
        $days   = 1;
        if ($fromTs !== false && $toTs !== false) {
            $days = (int) ceil(($toTs - $fromTs) / 86400);
            if ($days < 1) {
                $days = 1;
            }
        }
        $filters['days'] = $days;

        return self::getPsOrdersKpiData($filters);
    }

    protected static function getPsOrdersKpiData($filters)
    {
        $from = pSQL($filters['date_from']);
        $to   = pSQL($filters['date_to']);
        $where = "o.date_add >= '$from 00:00:00' AND o.date_add <= '$to 23:59:59'";
        $days  = $filters['days'] ?? 1;

        $groupMap = self::getStatusGroupMap();

        $inEnCours  = self::buildInClause($groupMap['en_cours']['ids']);
        $inLivree   = self::buildInClause($groupMap['livree']['ids']);
        $inAnnulee  = self::buildInClause($groupMap['annulee']['ids']);
        $inLivAnn   = self::buildInClause($groupMap['livraison_annulee']['ids']);

        // Current period totals
        $totSql = "SELECT
            COUNT(1) AS total,
            SUM(CASE WHEN o.current_state IN $inEnCours THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN o.current_state IN $inLivree  THEN 1 ELSE 0 END) AS livree,
            SUM(CASE WHEN o.current_state IN $inAnnulee THEN 1 ELSE 0 END) AS annulee,
            SUM(CASE WHEN o.current_state IN $inLivAnn  THEN 1 ELSE 0 END) AS livraison_annulee
            FROM " . _DB_PREFIX_ . "orders o WHERE $where";
        $cur = Db::getInstance()->getRow($totSql);
        $total = (int)($cur['total'] ?? 0);

        $prevFilters = self::computePreviousPeriodFilters($filters);
        $prevFrom    = $prevFilters ? pSQL($prevFilters['date_from']) : $from;
        $prevTo      = $prevFilters ? pSQL($prevFilters['date_to'])   : $to;
        $prevWhere   = "o.date_add >= '$prevFrom 00:00:00' AND o.date_add <= '$prevTo 23:59:59'";
        $prev = Db::getInstance()->getRow(
            "SELECT COUNT(1) AS total,
            SUM(CASE WHEN o.current_state IN $inEnCours THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN o.current_state IN $inLivree  THEN 1 ELSE 0 END) AS livree,
            SUM(CASE WHEN o.current_state IN $inAnnulee THEN 1 ELSE 0 END) AS annulee,
            SUM(CASE WHEN o.current_state IN $inLivAnn  THEN 1 ELSE 0 END) AS livraison_annulee
            FROM " . _DB_PREFIX_ . "orders o WHERE $prevWhere"
        );
        $prevTotal = (int)($prev['total'] ?? 0);

        $enCours = (int)($cur['en_cours']          ?? 0);
        $livree  = (int)($cur['livree']             ?? 0);
        $annulee = (int)($cur['annulee']            ?? 0);
        $livAnn  = (int)($cur['livraison_annulee']  ?? 0);

        $prevEnCours = (int)($prev['en_cours']         ?? 0);
        $prevLivree  = (int)($prev['livree']            ?? 0);
        $prevAnnulee = (int)($prev['annulee']           ?? 0);

        $ordersPerDay     = $days > 0 ? round($total / $days, 2) : 0;
        $prevOrdersPerDay = $days > 0 ? round($prevTotal / $days, 2) : 0;

        $tauxConfirmation = $total > 0 ? round(($livree + $enCours) / $total * 100, 1) : 0;
        $prevTauxConf     = $prevTotal > 0 ? round(($prevLivree + $prevEnCours) / $prevTotal * 100, 1) : 0;

        $tauxLivraison    = ($livree + $livAnn) > 0
            ? round($livree / max(1, $livree + $livAnn) * 100, 1)
            : 0;
        $prevTauxLiv      = ($prevLivree + (int)($prev['livraison_annulee'] ?? 0)) > 0
            ? round($prevLivree / max(1, $prevLivree + (int)($prev['livraison_annulee'] ?? 0)) * 100, 1)
            : 0;

        $tauxAnnulation   = $total > 0 ? round(($annulee + $livAnn) / $total * 100, 1) : 0;
        $prevTauxAnn      = $prevTotal > 0 ? round(($prevAnnulee + (int)($prev['livraison_annulee'] ?? 0)) / $prevTotal * 100, 1) : 0;

        // Daily breakdown
        $dailySql = "SELECT
            DATE(o.date_add) AS day,
            SUM(CASE WHEN o.current_state IN $inEnCours THEN 1 ELSE 0 END) AS en_cours,
            SUM(CASE WHEN o.current_state IN $inLivree  THEN 1 ELSE 0 END) AS livree,
            SUM(CASE WHEN o.current_state IN $inAnnulee THEN 1 ELSE 0 END) AS annulee,
            SUM(CASE WHEN o.current_state IN $inLivAnn  THEN 1 ELSE 0 END) AS livraison_annulee,
            COUNT(1) AS total
            FROM " . _DB_PREFIX_ . "orders o
            WHERE $where
            GROUP BY DATE(o.date_add)
            ORDER BY day ASC";
        $dailyRows = Db::getInstance()->executeS($dailySql);

        $dailyData = array();
        $peakDay   = array('day' => '', 'total' => 0);
        foreach ($dailyRows as $row) {
            $dayTotal = (int)($row['total'] ?? 0);
            $entry = array(
                'day'               => (string)$row['day'],
                'total'             => $dayTotal,
                'en_cours'          => (int)($row['en_cours']          ?? 0),
                'livree'            => (int)($row['livree']             ?? 0),
                'annulee'           => (int)($row['annulee']            ?? 0),
                'livraison_annulee' => (int)($row['livraison_annulee']  ?? 0),
            );
            $dailyData[] = $entry;
            if ($dayTotal > $peakDay['total']) {
                $peakDay = array('day' => $row['day'], 'total' => $dayTotal);
            }
        }

        // ── Carrier breakdown per week (livree + livraison_annulee only) ──
        $carrierTable = _DB_PREFIX_ . 'carrier';
        $allLivIds = array_merge(
            $groupMap['livree']['ids'],
            $groupMap['livraison_annulee']['ids']
        );
        $inAllLiv = '(' . implode(',', array_map('intval', $allLivIds)) . ')';
        $carrierSql = "SELECT
            DATE(o.date_add) AS cday,
            COALESCE(c.name, 'Inconnu') AS carrier_name,
            CASE
                WHEN o.current_state IN $inLivree THEN 'livree'
                WHEN o.current_state IN $inLivAnn THEN 'livraison_annulee'
            END AS status_group,
            COUNT(1) AS cnt
            FROM " . _DB_PREFIX_ . "orders o
            LEFT JOIN `{$carrierTable}` c ON c.id_carrier = o.id_carrier
            WHERE $where
              AND o.current_state IN $inAllLiv
            GROUP BY cday, carrier_name, status_group
            ORDER BY cday ASC";
        $carrierRows = Db::getInstance()->executeS($carrierSql);
        $carrierByWeek = self::bucketCarriersByWeek($carrierRows, 'cday', 'carrier_name', 'status_group', 'cnt');

        // Peak hour
        $hourSql = "SELECT HOUR(o.date_add) AS h, COUNT(1) AS cnt
            FROM " . _DB_PREFIX_ . "orders o WHERE $where
            GROUP BY h ORDER BY cnt DESC";
        $peakHourRow = Db::getInstance()->getRow($hourSql);
        $peakHour = $peakHourRow
            ? array('hour' => (int)$peakHourRow['h'], 'count' => (int)$peakHourRow['cnt'])
            : null;

        return array(
            'period'      => array('from' => $filters['date_from'], 'to' => $filters['date_to'], 'days' => $days),
            'prev_period' => $prevFilters,
            'kpis'        => array(
                'orders_per_day'    => array('value' => $ordersPerDay,    'prev' => $prevOrdersPerDay,  'label' => 'Commandes/j'),
                'taux_confirmation' => array('value' => $tauxConfirmation,'prev' => $prevTauxConf,      'label' => 'Taux de confirmation', 'unit' => '%'),
                'taux_livraison'    => array('value' => $tauxLivraison,   'prev' => $prevTauxLiv,       'label' => 'Taux de livraison',    'unit' => '%'),
                'taux_annulation'   => array('value' => $tauxAnnulation,  'prev' => $prevTauxAnn,       'label' => "Taux d'annulation",   'unit' => '%'),
            ),
            'avg_confirmation_delay_min' => null,
            'funnel' => array(
                array('label' => 'Total commandes', 'count' => $total),
                array('label' => 'Confirmées',      'count' => $livree + $enCours),
                array('label' => 'Livrées',         'count' => $livree),
            ),
            'daily'          => $dailyData,
            'carrier_weekly' => $carrierByWeek,
            'peak_day'       => $peakDay,
            'peak_hour'      => $peakHour,
            'totals_by_group' => array(
                'en_cours'          => $enCours,
                'livree'            => $livree,
                'annulee'           => $annulee,
                'livraison_annulee' => $livAnn,
            ),
            'source' => 'ps_orders',
        );
    }

    /**
     * Groups carrier+day rows into Monday-start weekly buckets.
     * Returns [ 'YYYY-MM-DD' => ['livree'=>[['name'=>..,'count'=>..,'percent'=>..],..], 'livraison_annulee'=>[..]] ]
     * where the key is the ISO Monday of that week.
     */
    protected static function bucketCarriersByWeek(array $carrierRows, $dayKey, $carrierKey, $groupKey, $countKey)
    {
        $raw = array(); // 'monday' => 'group' => 'carrier' => count
        foreach ($carrierRows as $row) {
            $date  = (string)($row[$dayKey]     ?? '');
            $name  = (string)($row[$carrierKey] ?? 'Inconnu');
            $group = (string)($row[$groupKey]   ?? '');
            $cnt   = (int)($row[$countKey]      ?? 0);
            if (strlen($date) < 10 || !$group) { continue; }

            // Compute ISO Monday of this date
            $ts  = strtotime($date);
            $dow = (int) date('N', $ts) - 1; // 0=Mon … 6=Sun
            $monday = date('Y-m-d', $ts - $dow * 86400);

            if (!isset($raw[$monday][$group][$name])) {
                $raw[$monday][$group][$name] = 0;
            }
            $raw[$monday][$group][$name] += $cnt;
        }

        // Normalise into percent arrays, sorted by count desc
        $result = array();
        foreach ($raw as $monday => $groups) {
            foreach ($groups as $grp => $carriers) {
                $total = array_sum($carriers);
                $out = array();
                foreach ($carriers as $n => $c) {
                    $out[] = array(
                        'name'    => $n,
                        'count'   => $c,
                        'percent' => $total > 0 ? (int) round($c / $total * 100) : 0,
                    );
                }
                usort($out, function ($a, $b) { return $b['count'] - $a['count']; });
                $result[$monday][$grp] = $out;
            }
        }

        return $result;
    }

    protected static function computePreviousPeriodFilters($filters)
    {
        $fromTs = strtotime((string) $filters['date_from']);
        $toTs = strtotime((string) $filters['date_to']);
        if ($fromTs === false || $toTs === false) {
            return null;
        }

        $days = (int) ceil(($toTs - $fromTs) / 86400);
        if ($days < 1) {
            $days = 1;
        }

        $prevToTs = $fromTs - 86400;
        $prevFromTs = $prevToTs - (($days - 1) * 86400);

        return array(
            'date_from' => date('Y-m-d', $prevFromTs),
            'date_to'   => date('Y-m-d', $prevToTs),
        );
    }

    protected static function classifyPerformanceSignal($ordersCount, $growthPct)
    {
        $ordersPerDay = (float) $ordersCount;
        $growth = ($growthPct === null) ? null : (float) $growthPct;

        $thScalingGrowth = (float) Configuration::get('PSORDERCHART_TH_SCALING_GROWTH', 25.0);

        if ($ordersPerDay >= 10 || ($growth !== null && $growth >= $thScalingGrowth)) {
            return array('key' => 'performant', 'label' => 'Performant', 'icon' => '🔥');
        }

        if ($ordersPerDay >= 3 && $ordersPerDay < 10) {
            if ($growth !== null && $growth >= -20 && $growth < $thScalingGrowth) {
                return array('key' => 'stable', 'label' => 'Stable', 'icon' => '⚠️');
            }
        }

        if ($ordersPerDay < 3 && $growth !== null && $growth < -($thScalingGrowth)) {
            return array('key' => 'faible', 'label' => 'Faible', 'icon' => '❄️');
        }

        return array('key' => 'stable', 'label' => 'Stable', 'icon' => '⚠️');
    }

    protected static function computeAutoProductStatus($volume7dPerDay, $baselinePerDayGlobal, $growthPct, $signalKey)
    {
        $v7 = ($volume7dPerDay === null) ? null : (float) $volume7dPerDay;
        $base = ($baselinePerDayGlobal === null) ? null : (float) $baselinePerDayGlobal;
        $growth = ($growthPct === null) ? null : (float) $growthPct;
        $signal = (string) $signalKey;

        $thScalingVol    = (float) Configuration::get('PSORDERCHART_TH_SCALING_VOL', 1.0);
        $thScalingGrowth = (float) Configuration::get('PSORDERCHART_TH_SCALING_GROWTH', 25.0);
        $thUnderVol      = (float) Configuration::get('PSORDERCHART_TH_UNDER_VOL', 0.2);
        $thDeclineRatio  = (float) Configuration::get('PSORDERCHART_TH_DECLINE_RATIO', 0.5);

        if ($v7 !== null && $v7 > 0 && ($base === null || $base < $thUnderVol)) {
            return array('key' => 'new', 'label' => 'Nouveau', 'category' => 'test');
        }

        if ($v7 !== null && $base !== null && $base >= ($thScalingVol * 0.5) && $v7 < ($base * $thDeclineRatio)) {
            return array('key' => 'decline', 'label' => 'En déclin', 'category' => 'under');
        }

        if ($signal === 'performant' || ($v7 !== null && $v7 >= $thScalingVol) || ($growth !== null && $growth >= $thScalingGrowth)) {
            return array('key' => 'scaling', 'label' => 'À scaler', 'category' => 'scaling');
        }

        if ($signal === 'faible' || ($v7 !== null && $v7 < $thUnderVol)) {
            return array('key' => 'under', 'label' => 'Sous-performant', 'category' => 'under');
        }

        return array('key' => 'stable', 'label' => 'Stable', 'category' => 'test');
    }

    protected static function normalizeManualIntentCategory($manualStatus)
    {
        $s = Tools::strtolower(trim((string) $manualStatus));
        if ($s === '') {
            return 'unknown';
        }
        if (strpos($s, 'tester') !== false || strpos($s, 'test') !== false) {
            return 'test';
        }
        if (strpos($s, 'scaling') !== false || strpos($s, 'scale') !== false) {
            return 'scaling';
        }
        if (strpos($s, 'sous') !== false || strpos($s, 'under') !== false || strpos($s, 'perform') !== false) {
            return 'under';
        }
        return 'unknown';
    }

    protected static function attachManualIntentAging(&$products)
    {
        if (empty($products) || !is_array($products)) {
            return;
        }

        $ids = array();
        foreach ($products as $p) {
            if (!empty($p['id_product'])) {
                $ids[] = (int) $p['id_product'];
            }
        }

        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) {
            return;
        }

        $intentMap = array();
        $sql = 'SELECT id_product, id_feature_value, date_upd FROM `' . _DB_PREFIX_ . 'psorderchart_product_intent`'
            . ' WHERE id_product IN (' . implode(',', array_map('intval', $ids)) . ')';
        try {
            $rows = Db::getInstance()->executeS($sql);
        } catch (Exception $e) {
            $rows = array();
        }
        foreach ($rows as $r) {
            $intentMap[(int) $r['id_product']] = array(
                'id_feature_value' => isset($r['id_feature_value']) ? (int) $r['id_feature_value'] : null,
                'date_upd' => isset($r['date_upd']) ? (string) $r['date_upd'] : null,
            );
        }

        $todayTs = strtotime(date('Y-m-d'));
        foreach ($products as &$p) {
            $id = (int) ($p['id_product'] ?? 0);
            $dateUpd = null;
            if ($id && isset($intentMap[$id])) {
                $dateUpd = $intentMap[$id]['date_upd'];
            }
            $ageDays = null;
            if ($dateUpd) {
                $d = substr($dateUpd, 0, 10);
                $ts = strtotime($d);
                if ($ts !== false && $todayTs !== false) {
                    $ageDays = (int) floor(($todayTs - $ts) / 86400);
                    if ($ageDays < 0) {
                        $ageDays = 0;
                    }
                }
            }
            $p['manual_status_age_days']  = $ageDays;
            $p['manual_status_age_label'] = ($ageDays === null) ? null : ((int) $ageDays) . 'J';
            if ($ageDays === null) {
                $p['manual_status_age_level'] = 'neutral';
            } elseif ($ageDays <= 7) {
                $p['manual_status_age_level'] = 'neutral';
            } elseif ($ageDays <= 14) {
                $p['manual_status_age_level'] = 'warn';
            } else {
                $p['manual_status_age_level'] = 'critical';
            }
        }
        unset($p);
    }

    protected static function syncManualIntentDates($products)
    {
        if (empty($products) || !is_array($products)) {
            return;
        }

        $ids = array();
        foreach ($products as $p) {
            if (!empty($p['id_product'])) {
                $ids[] = (int) $p['id_product'];
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) {
            return;
        }

        $existing = array();
        $sql = 'SELECT id_product, id_feature_value FROM `' . _DB_PREFIX_ . 'psorderchart_product_intent`'
            . ' WHERE id_product IN (' . implode(',', array_map('intval', $ids)) . ')';
        try {
            $rows = Db::getInstance()->executeS($sql);
        } catch (Exception $e) {
            return;
        }
        foreach ($rows as $r) {
            $existing[(int) $r['id_product']] = isset($r['id_feature_value']) ? (int) $r['id_feature_value'] : null;
        }

        $toUpsert = array();
        $toSeed = array();
        foreach ($products as $p) {
            $id = (int) ($p['id_product'] ?? 0);
            $fv = isset($p['manual_status_id']) ? (int) $p['manual_status_id'] : 0;
            if (!$id || $fv <= 0) {
                continue;
            }
            if (!array_key_exists($id, $existing)) {
                $toSeed[] = array($id, $fv);
                continue;
            }

            if ((int) $existing[$id] !== $fv) {
                $toUpsert[] = array($id, $fv);
            }
        }

        if (!empty($toSeed)) {
            $idsToSeed = array();
            foreach ($toSeed as $pair) {
                $idsToSeed[] = (int) $pair[0];
            }
            $idsToSeed = array_values(array_unique(array_filter($idsToSeed)));

            $productDates = array();
            if (!empty($idsToSeed)) {
                $rows = Db::getInstance()->executeS(
                    'SELECT id_product, date_upd FROM ' . _DB_PREFIX_ . 'product'
                    . ' WHERE id_product IN (' . implode(',', array_map('intval', $idsToSeed)) . ')'
                );
                foreach ($rows as $r) {
                    $productDates[(int) $r['id_product']] = isset($r['date_upd']) ? (string) $r['date_upd'] : null;
                }
            }

            foreach ($toSeed as $pair) {
                $idProduct = (int) $pair[0];
                $idFv = (int) $pair[1];
                $date = null;
                if (isset($productDates[$idProduct]) && $productDates[$idProduct]) {
                    $date = pSQL($productDates[$idProduct]);
                }

                if ($date) {
                    Db::getInstance()->execute(
                        'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'psorderchart_product_intent` (id_product, id_feature_value, date_upd)'
                        . ' VALUES (' . (int) $idProduct . ', ' . (int) $idFv . ', "' . $date . '")'
                    );
                } else {
                    Db::getInstance()->execute(
                        'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'psorderchart_product_intent` (id_product, id_feature_value, date_upd)'
                        . ' VALUES (' . (int) $idProduct . ', ' . (int) $idFv . ', NOW())'
                    );
                }
            }
        }

        if (empty($toUpsert)) {
            return;
        }

        foreach ($toUpsert as $pair) {
            Db::getInstance()->execute(
                'REPLACE INTO `' . _DB_PREFIX_ . 'psorderchart_product_intent` (id_product, id_feature_value, date_upd)'
                . ' VALUES (' . (int) $pair[0] . ', ' . (int) $pair[1] . ', NOW())'
            );
        }
    }

    /**
     * Groups a raw distribution array (from ps_orders by id_order_state) into the 4 broad buckets.
     */
    protected static function groupDistributionByBucket(array $rows, $totalOrders)
    {
        $groupMap  = self::getStatusGroupMap();
        $idToGroup = self::buildIdToGroupMap();

        // Accumulate counts per group
        $buckets = array();
        foreach ($groupMap as $groupKey => $groupDef) {
            $buckets[$groupKey] = array(
                'id_order_state' => $groupKey,
                'name'           => $groupDef['label'],
                'color'          => $groupDef['color'],
                'count'          => 0,
                'percent'        => 0.0,
            );
        }

        foreach ($rows as $row) {
            $count = (int) ($row['nb'] ?? 0);
            $stateId = isset($row['id_order_state']) ? (int) $row['id_order_state'] : 0;

            if (isset($idToGroup[$stateId])) {
                $buckets[$idToGroup[$stateId]]['count'] += $count;
            }
        }

        // Calculate percentages and build output
        $distribution = array();
        $topStatus = array('id_order_state' => '', 'name' => '-', 'count' => 0);
        foreach ($buckets as $bucket) {
            if ($bucket['count'] === 0) {
                continue;
            }
            $bucket['percent'] = $totalOrders > 0 ? ($bucket['count'] / $totalOrders) * 100 : 0.0;
            $distribution[] = $bucket;
            if ($bucket['count'] > $topStatus['count']) {
                $topStatus = array(
                    'id_order_state' => $bucket['id_order_state'],
                    'name'           => $bucket['name'],
                    'count'          => $bucket['count'],
                );
            }
        }

        usort($distribution, function ($a, $b) {
            return $b['count'] - $a['count'];
        });

        return array(
            'distribution' => $distribution,
            'top_status'   => $topStatus,
        );
    }

    // ─────────────────────────────────────────────
    //  Product Status Feature Detection
    // ─────────────────────────────────────────────

    public static function getProductStatusOptions($id_lang)
    {
        $idFeature = (int) self::detectProductStatusFeature((int) $id_lang);
        if ($idFeature <= 0) {
            return array();
        }

        $sql = 'SELECT fv.id_feature_value, fvl.value AS name'
            . ' FROM ' . _DB_PREFIX_ . 'feature_value fv'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'feature_value_lang fvl'
            . ' ON (fvl.id_feature_value = fv.id_feature_value AND fvl.id_lang = ' . (int) $id_lang . ')'
            . ' WHERE fv.id_feature = ' . (int) $idFeature
            . ' ORDER BY name ASC';

        $rows = Db::getInstance()->executeS($sql);
        $out = array();
        foreach ($rows as $row) {
            if (empty($row['id_feature_value'])) {
                continue;
            }
            $name = isset($row['name']) ? trim((string) $row['name']) : '';
            if ($name === '') {
                continue;
            }
            $out[] = array(
                'id_feature_value' => (int) $row['id_feature_value'],
                'name'             => $name,
            );
        }

        return $out;
    }

    protected static function detectProductStatusFeature($id_lang)
    {
        $sql = 'SELECT fl.id_feature'
            . ' FROM ' . _DB_PREFIX_ . 'feature_lang fl'
            . ' WHERE fl.id_lang = ' . (int) $id_lang
            . ' AND LOWER(fl.name) LIKE "%statut du produit%"'
            . ' ORDER BY fl.id_feature ASC';

        $id = Db::getInstance()->getValue($sql);
        return $id ? (int) $id : 0;
    }

    // ─────────────────────────────────────────────
    //  PS Orders Product Stats
    // ─────────────────────────────────────────────

    protected static function getPsOrdersAdminProductStats($filters, $id_lang, $idFeatureValue)
    {
        $groupMap   = self::getStatusGroupMap();
        $idToGroup  = self::buildIdToGroupMap();

        // Build a WHERE clause for order state if filter is a group key or numeric ID
        $stateWhere = '';
        if ($filters['id_order_state'] !== null) {
            $filterVal = (string) $filters['id_order_state'];
            if (isset($groupMap[$filterVal])) {
                $inClause    = self::buildInClause($groupMap[$filterVal]['ids']);
                $stateWhere  = ' AND o.current_state IN ' . $inClause;
            } elseif (is_numeric($filterVal)) {
                $stateWhere = ' AND o.current_state = ' . (int) $filterVal;
            }
        }

        $context = Context::getContext();
        $idShop  = (isset($context->shop) && isset($context->shop->id)) ? (int) $context->shop->id : 1;

        $prev     = self::computePreviousPeriodFilters($filters);
        $prevFrom = $prev ? $prev['date_from'] : $filters['date_from'];
        $prevTo   = $prev ? $prev['date_to']   : $filters['date_to'];

        $where = " o.date_add >= '" . pSQL($filters['date_from']) . " 00:00:00'"
            . " AND o.date_add <= '" . pSQL($filters['date_to']) . " 23:59:59'"
            . $stateWhere;

        $joinFeature    = '';
        $selectFeature  = "'' AS product_status";
        $selectFeatureId = '0 AS product_status_id';
        $idFeature = (int) self::detectProductStatusFeature((int) $id_lang);
        if ($idFeature > 0) {
            $joinFeature = ' LEFT JOIN ' . _DB_PREFIX_ . 'feature_product fp'
                . ' ON (fp.id_product = od.product_id AND fp.id_feature = ' . (int) $idFeature . ')'
                . ' LEFT JOIN ' . _DB_PREFIX_ . 'feature_value_lang fvl'
                . ' ON (fvl.id_feature_value = fp.id_feature_value AND fvl.id_lang = ' . (int) $id_lang . ')';

            $selectFeature  = 'MAX(COALESCE(fvl.value, "")) AS product_status';
            $selectFeatureId = 'MAX(COALESCE(fp.id_feature_value, 0)) AS product_status_id';

            if ($idFeatureValue !== null && $idFeatureValue > 0) {
                $where .= ' AND fp.id_feature_value = ' . (int) $idFeatureValue;
            }
        }

        $prevWhere = " o2.date_add >= '" . pSQL($prevFrom) . " 00:00:00'"
            . " AND o2.date_add <= '" . pSQL($prevTo) . " 23:59:59'"
            . ($stateWhere ? str_replace(' AND o.', ' AND o2.', $stateWhere) : '');

        $prevSub = ' LEFT JOIN ('
            . ' SELECT od2.product_id AS product_id, COUNT(DISTINCT o2.id_order) AS orders_prev'
            . ' FROM ' . _DB_PREFIX_ . 'orders o2'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'order_detail od2 ON (od2.id_order = o2.id_order)'
            . ' WHERE ' . $prevWhere
            . ' GROUP BY od2.product_id'
            . ' ) prev ON (prev.product_id = od.product_id)';

        $sql = 'SELECT'
            . ' od.product_id AS id_product,'
            . ' COALESCE(pl.name, CONCAT("#", od.product_id)) AS name,'
            . ' SUM(od.product_quantity) AS qty,'
            . ' COUNT(DISTINCT o.id_order) AS orders_count,'
            . ' COALESCE(prev.orders_prev, 0) AS orders_prev,'
            . ' COALESCE(SUM(od.total_price_tax_incl), 0) AS revenue,'
            . ' MIN(o.date_add) AS first_order_date,'
            . ' ' . $selectFeature
            . ', ' . $selectFeatureId
            . ' FROM ' . _DB_PREFIX_ . 'orders o'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON (od.id_order = o.id_order)'
            . ' LEFT JOIN ' . _DB_PREFIX_ . 'product_lang pl'
            . ' ON (pl.id_product = od.product_id AND pl.id_lang = ' . (int) $id_lang . ' AND pl.id_shop = ' . (int) $idShop . ')'
            . $joinFeature
            . $prevSub
            . ' WHERE ' . $where
            . ' GROUP BY od.product_id, pl.name'
            . ' HAVING orders_count >= ' . (int) ($filters['min_orders'] ?? 0)
            . ' ORDER BY qty DESC'
            . ' LIMIT 200';

        $rows = Db::getInstance()->executeS($sql);
        $products = array();
        foreach ($rows as $row) {
            $ordersCount = (int) ($row['orders_count'] ?? 0);
            $ordersPrev  = (int) ($row['orders_prev']  ?? 0);
            $days = (int) ($filters['days'] ?? 1);
            if ($days < 1) {
                $days = 1;
            }

            $ordersPerDay = $days > 0 ? ($ordersCount / $days) : (float) $ordersCount;
            $prevPerDay   = $days > 0 ? ($ordersPrev   / $days) : (float) $ordersPrev;

            // Volume: last 7 days (fixed window)
            $volume7dPerDay = null;
            $volumeFrom = date('Y-m-d', strtotime('-6 days', strtotime((string) $filters['date_to'])));
            $volumeWhere = " o3.date_add >= '" . pSQL($volumeFrom) . " 00:00:00'"
                . " AND o3.date_add <= '" . pSQL($filters['date_to']) . " 23:59:59'"
                . ' AND od3.product_id = ' . (int) ($row['id_product'] ?? 0)
                . $stateWhere;
            $volumeSql = 'SELECT COUNT(DISTINCT o3.id_order)'
                . ' FROM ' . _DB_PREFIX_ . 'orders o3'
                . ' INNER JOIN ' . _DB_PREFIX_ . 'order_detail od3 ON (od3.id_order = o3.id_order)'
                . ' WHERE ' . str_replace(' AND o.', ' AND o3.', $volumeWhere);
            $orders7d = (int) Db::getInstance()->getValue($volumeSql);
            $volume7dPerDay = $orders7d / 7;

            // Baseline: since start (first order date for this product)
            $baselinePerDayGlobal = null;
            $firstOrderDate = isset($row['first_order_date']) ? (string) $row['first_order_date'] : '';
            $firstTs = $firstOrderDate !== '' ? strtotime($firstOrderDate) : false;
            $toTs    = strtotime((string) $filters['date_to'] . ' 23:59:59');
            if ($firstTs !== false && $toTs !== false) {
                $baselineDays = (int) ceil(($toTs - $firstTs) / 86400);
                if ($baselineDays < 1) {
                    $baselineDays = 1;
                }
                $baselinePerDayGlobal = $ordersCount / $baselineDays;
            }

            $growthPct = null;
            $isNew = false;
            if ($prevPerDay > 0) {
                $growthPct = (($ordersPerDay - $prevPerDay) / $prevPerDay) * 100;
            } elseif ($ordersPerDay > 0) {
                $growthPct = null;
                $isNew = true;
            }

            $signal        = self::classifyPerformanceSignal($ordersPerDay, $growthPct);
            $manualStatus  = (string) ($row['product_status'] ?? '');
            $manualCategory = self::normalizeManualIntentCategory($manualStatus);
            $inconsistency = ($manualCategory === 'scaling' && $signal['key'] === 'faible') || ($manualCategory === 'under' && $signal['key'] === 'performant');

            $autoStatus    = self::computeAutoProductStatus($volume7dPerDay, $baselinePerDayGlobal, $growthPct, (string) ($signal['key'] ?? ''));
            $hasManual     = trim($manualStatus) !== '';
            $statusCategory = $hasManual ? $manualCategory : (string) ($autoStatus['category'] ?? 'test');

            $products[] = array(
                'id_product'             => (int) ($row['id_product'] ?? 0),
                'name'                   => (string) ($row['name'] ?? ''),
                'qty'                    => (int) ($row['qty'] ?? 0),
                'orders_count'           => $ordersCount,
                'orders_prev'            => $ordersPrev,
                'orders_growth_pct'      => ($growthPct === null) ? null : (float) $growthPct,
                'orders_per_day'         => (float) $ordersPerDay,
                'orders_prev_per_day'    => (float) $prevPerDay,
                'volume_7d_per_day'      => ($volume7dPerDay === null) ? null : (float) $volume7dPerDay,
                'baseline_per_day_global'=> ($baselinePerDayGlobal === null) ? null : (float) $baselinePerDayGlobal,
                'revenue'                => (float) ($row['revenue'] ?? 0),
                'manual_status'          => $manualStatus,
                'manual_status_id'       => (int) ($row['product_status_id'] ?? 0),
                'manual_category'        => $manualCategory,
                'auto_status_label'      => (string) ($autoStatus['label'] ?? ''),
                'auto_category'          => (string) ($autoStatus['category'] ?? ''),
                'status_category'        => $statusCategory,
                'signal_key'             => $signal['key'],
                'signal_label'           => $signal['label'],
                'signal_icon'            => $signal['icon'],
                'inconsistency'          => (bool) $inconsistency,
            );
        }

        self::syncManualIntentDates($products);
        self::attachManualIntentAging($products);

        return array(
            'filters'  => $filters,
            'products' => $products,
            'source'   => 'ps_orders',
        );
    }

    // ─────────────────────────────────────────────
    //  Radar Stratégique — Product Trend Trajectories
    // ─────────────────────────────────────────────

    /**
     * Returns weekly order/revenue data for the given product IDs over the last N weeks.
     * Each week uses ISO-8601 numbering (Mon–Sun, YEARWEEK mode 3).
     *
     * @param int[]  $productIds  List of product IDs to fetch (max 10 sanitised internally)
     * @param int    $weeks       Number of complete weeks to look back (2–52)
     * @param string $dateTo      End date in Y-m-d format
     * @param int    $idLang      PS language ID for product name resolution
     * @return array{products:array,weeks:array,series:array,date_from:string,date_to:string}
     */
    public static function getProductTrends(array $productIds, $weeks, $dateTo, $idLang)
    {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if (empty($productIds)) {
            return array('products' => array(), 'weeks' => array(), 'series' => array(), 'date_from' => '', 'date_to' => '');
        }

        // Cap to 10 products to avoid overloading the response
        $productIds = array_slice($productIds, 0, 10);
        $weeks = max(2, min(52, (int) $weeks));

        $toTs = strtotime((string) $dateTo . ' 23:59:59');
        if (!$toTs) {
            $toTs = time();
        }
        $dateTo   = date('Y-m-d', $toTs);
        $fromTs   = $toTs - ($weeks * 7 * 86400);
        $dateFrom = date('Y-m-d', $fromTs);

        $context = Context::getContext();
        $idShop  = (isset($context->shop) && isset($context->shop->id)) ? (int) $context->shop->id : 1;
        $inClause = '(' . implode(',', $productIds) . ')';

        // YEARWEEK(date, 3) => ISO-8601: Monday-based weeks, returns YYYYww
        $sql = 'SELECT'
            . ' od.product_id,'
            . ' MAX(COALESCE(pl.name, CONCAT("#", od.product_id))) AS name,'
            . ' YEARWEEK(o.date_add, 3) AS yw,'
            . ' COUNT(DISTINCT o.id_order) AS orders_count,'
            . ' SUM(od.product_quantity) AS qty,'
            . ' COALESCE(SUM(od.total_price_tax_incl), 0) AS revenue'
            . ' FROM ' . _DB_PREFIX_ . 'orders o'
            . ' INNER JOIN ' . _DB_PREFIX_ . 'order_detail od ON (od.id_order = o.id_order)'
            . ' LEFT JOIN ' . _DB_PREFIX_ . 'product_lang pl'
            . ' ON (pl.id_product = od.product_id AND pl.id_lang = ' . (int) $idLang . ' AND pl.id_shop = ' . (int) $idShop . ')'
            . " WHERE o.date_add >= '" . pSQL($dateFrom) . " 00:00:00'"
            . " AND o.date_add <= '" . pSQL($dateTo) . " 23:59:59'"
            . ' AND od.product_id IN ' . $inClause
            . ' GROUP BY od.product_id, YEARWEEK(o.date_add, 3)'
            . ' ORDER BY yw ASC';

        $rows = Db::getInstance()->executeS($sql);
        if (!$rows) {
            $rows = array();
        }

        // Build ordered ISO week list from dateFrom to dateTo
        $weekList    = array();
        $cursor      = new DateTime(date('Y-m-d', $fromTs));
        $dow         = (int) $cursor->format('N'); // 1=Mon … 7=Sun
        if ($dow > 1) {
            $cursor->modify('-' . ($dow - 1) . ' days'); // rewind to Monday
        }
        $endDt = new DateTime($dateTo);
        while ($cursor <= $endDt) {
            $isoYW = (int) $cursor->format('oW'); // ISO year × 100 + ISO week, e.g., 202408
            $weekList[$isoYW] = array(
                'key'   => $isoYW,
                'yr'    => (int) $cursor->format('o'),
                'wk'    => (int) $cursor->format('W'),
                'label' => 'S' . (int) $cursor->format('W') . ' (' . $cursor->format('d/m') . ')',
                'date'  => $cursor->format('Y-m-d'),
            );
            $cursor->modify('+7 days');
        }

        // Index raw rows by [product_id][yw]
        $productNames = array();
        $rawData      = array();
        foreach ($rows as $row) {
            $pid = (int) $row['product_id'];
            $yw  = (int) $row['yw'];
            $productNames[$pid] = (string) $row['name'];
            if (!isset($rawData[$pid])) {
                $rawData[$pid] = array();
            }
            $ordersCount = (int) $row['orders_count'];
            $rawData[$pid][$yw] = array(
                'orders'  => $ordersCount,
                'qty'     => (int) $row['qty'],
                'revenue' => (float) $row['revenue'],
                'volume'  => ($ordersCount > 0) ? round($ordersCount / 7, 3) : 0.0,
            );
        }

        // Build ordered point series for each requested product
        $series   = array();
        $weekKeys = array_keys($weekList);
        foreach ($productIds as $pid) {
            $name = isset($productNames[$pid]) ? $productNames[$pid] : null;
            if ($name === null) {
                continue; // product had no orders in this period
            }
            $points = array();
            foreach ($weekKeys as $yw) {
                $d = isset($rawData[$pid][$yw])
                    ? $rawData[$pid][$yw]
                    : array('orders' => 0, 'qty' => 0, 'revenue' => 0.0, 'volume' => 0.0);
                $points[] = $d;
            }
            $series[(string) $pid] = $points;
        }

        return array(
            'products'  => $productNames,
            'weeks'     => array_values($weekList),
            'series'    => $series,
            'date_from' => $dateFrom,
            'date_to'   => $dateTo,
        );
    }

    // ─────────────────────────────────────────────
    //  Customer-level helpers (front controller)
    // ─────────────────────────────────────────────

    public static function getCustomerOrderStats($id_customer, $days = 30)
    {
        $sql = 'SELECT
                    o.id_order,
                    o.reference,
                    o.date_add,
                    osl.name as status_name,
                    o.total_paid,
                    o.current_state
                FROM ' . _DB_PREFIX_ . 'orders o
                LEFT JOIN ' . _DB_PREFIX_ . 'order_state_lang osl ON (o.current_state = osl.id_order_state)
                WHERE o.id_customer = ' . (int) $id_customer . '
                AND o.date_add >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $days . ' DAY)
                AND osl.id_lang = ' . (int) Context::getContext()->language->id . '
                ORDER BY o.date_add DESC';

        return Db::getInstance()->executeS($sql);
    }

    public static function getOrdersByStatus($id_customer, $days = 30)
    {
        $sql = 'SELECT
                    osl.name as status,
                    COUNT(o.id_order) as count,
                    SUM(o.total_paid) as total
                FROM ' . _DB_PREFIX_ . 'orders o
                LEFT JOIN ' . _DB_PREFIX_ . 'order_state_lang osl ON (o.current_state = osl.id_order_state)
                WHERE o.id_customer = ' . (int) $id_customer . '
                AND o.date_add >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $days . ' DAY)
                AND osl.id_lang = ' . (int) Context::getContext()->language->id . '
                GROUP BY o.current_state, osl.name
                ORDER BY count DESC';

        return Db::getInstance()->executeS($sql);
    }

    public static function getOrdersByDate($id_customer, $days = 30)
    {
        $sql = 'SELECT
                    DATE(o.date_add) as date,
                    COUNT(o.id_order) as count,
                    SUM(o.total_paid) as total
                FROM ' . _DB_PREFIX_ . 'orders o
                WHERE o.id_customer = ' . (int) $id_customer . '
                AND o.date_add >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $days . ' DAY)
                GROUP BY DATE(o.date_add)
                ORDER BY date ASC';

        return Db::getInstance()->executeS($sql);
    }

    public static function getOrdersByMonth($id_customer, $months = 12)
    {
        $sql = 'SELECT
                    DATE_FORMAT(o.date_add, "%Y-%m") as month,
                    COUNT(o.id_order) as count,
                    SUM(o.total_paid) as total
                FROM ' . _DB_PREFIX_ . 'orders o
                WHERE o.id_customer = ' . (int) $id_customer . '
                AND o.date_add >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $months . ' MONTH)
                GROUP BY DATE_FORMAT(o.date_add, "%Y-%m")
                ORDER BY month ASC';

        return Db::getInstance()->executeS($sql);
    }

    public static function getCustomerSummary($id_customer, $days = 30)
    {
        $sql = 'SELECT
                    COUNT(o.id_order) as total_orders,
                    SUM(o.total_paid) as total_amount,
                    AVG(o.total_paid) as avg_amount,
                    MIN(o.date_add) as first_order,
                    MAX(o.date_add) as last_order
                FROM ' . _DB_PREFIX_ . 'orders o
                WHERE o.id_customer = ' . (int) $id_customer . '
                AND o.date_add >= DATE_SUB(CURDATE(), INTERVAL ' . (int) $days . ' DAY)';

        $result = Db::getInstance()->getRow($sql);

        if ($result) {
            $result['total_amount'] = $result['total_amount'] ?: 0;
            $result['avg_amount']   = $result['avg_amount']   ?: 0;
        }

        return $result;
    }

    public static function getChartData($id_customer, $type = 'status', $period = 30)
    {
        switch ($type) {
            case 'status':
                return self::getOrdersByStatus($id_customer, $period);
            case 'daily':
                return self::getOrdersByDate($id_customer, $period);
            case 'monthly':
                return self::getOrdersByMonth($id_customer, $period);
            default:
                return array();
        }
    }

    // ─────────────────────────────────────────────────────────────────
    //  All-Time Status Evolution  (no date filter — full history)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Returns all-time order-status data aggregated by month, with raw daily
     * rows nested inside each month entry.  Targets ps_orders exclusively
     * using id_order_state IN (...) filters derived from getStatusGroupMap().
     *
     * Return structure:
     * [
     *   'firstOrderDate' => 'YYYY-MM-DD',
     *   'months' => [
     *     [
     *       'year'   => int,
     *       'month'  => int,
     *       'label'  => 'Nov 24',
     *       'totals' => ['en_cours'=>int, 'livree'=>int, 'annulee'=>int, 'livraison_annulee'=>int],
     *       'days'   => [['date'=>string, 'en_cours'=>int, ...], ...]
     *     ],
     *     ...
     *   ]
     * ]
     */
    public static function getAllTimeEvolutionData()
    {
        return self::getPsOrdersAllTimeEvolutionData();
    }

    /**
     * All-time evolution for the native PS orders table using integer ID filters.
     * Includes per-month carrier breakdown for livree + livraison_annulee.
     */
    protected static function getPsOrdersAllTimeEvolutionData()
    {
        $groupMap = self::getStatusGroupMap();

        $inEnCours = self::buildInClause($groupMap['en_cours']['ids']);
        $inLivree  = self::buildInClause($groupMap['livree']['ids']);
        $inAnnulee = self::buildInClause($groupMap['annulee']['ids']);
        $inLivAnn  = self::buildInClause($groupMap['livraison_annulee']['ids']);

        $ordersTable = _DB_PREFIX_ . 'orders';
        $carrierTable = _DB_PREFIX_ . 'carrier';

        $monthlySql = "
            SELECT
                YEAR(o.date_add)  AS yr,
                MONTH(o.date_add) AS mo,
                SUM(o.current_state IN $inEnCours) AS en_cours,
                SUM(o.current_state IN $inLivree)  AS livree,
                SUM(o.current_state IN $inAnnulee) AS annulee,
                SUM(o.current_state IN $inLivAnn)  AS livraison_annulee
            FROM `$ordersTable` o
            GROUP BY YEAR(o.date_add), MONTH(o.date_add)
            ORDER BY yr ASC, mo ASC";

        $monthlyRows = Db::getInstance()->executeS($monthlySql);

        $dailySql = "
            SELECT
                DATE(o.date_add) AS dt,
                SUM(o.current_state IN $inEnCours) AS en_cours,
                SUM(o.current_state IN $inLivree)  AS livree,
                SUM(o.current_state IN $inAnnulee) AS annulee,
                SUM(o.current_state IN $inLivAnn)  AS livraison_annulee
            FROM `$ordersTable` o
            GROUP BY DATE(o.date_add)
            ORDER BY dt ASC";

        $dailyRows = Db::getInstance()->executeS($dailySql);

        // ── Carrier breakdown per month (livree + livraison_annulee) ─────
        $allLivIds = array_merge(
            $groupMap['livree']['ids'],
            $groupMap['livraison_annulee']['ids']
        );
        $inAllLiv = '(' . implode(',', array_map('intval', $allLivIds)) . ')';
        $carrierAllSql = "
            SELECT
                YEAR(o.date_add)  AS yr,
                MONTH(o.date_add) AS mo,
                COALESCE(c.name, 'Inconnu') AS carrier_name,
                CASE
                    WHEN o.current_state IN $inLivree THEN 'livree'
                    WHEN o.current_state IN $inLivAnn THEN 'livraison_annulee'
                END AS status_group,
                COUNT(1) AS cnt
            FROM `$ordersTable` o
            LEFT JOIN `$carrierTable` c ON c.id_carrier = o.id_carrier
            WHERE o.current_state IN $inAllLiv
            GROUP BY yr, mo, carrier_name, status_group
            ORDER BY yr ASC, mo ASC";
        $carrierAllRows = Db::getInstance()->executeS($carrierAllSql);

        // Build monthly carrier lookup: 'YYYY-MM' => ['livree'=>[..], 'livraison_annulee'=>[..]]
        $carrierByMonth = array();
        foreach ($carrierAllRows as $row) {
            $key   = sprintf('%04d-%02d', (int)$row['yr'], (int)$row['mo']);
            $group = (string)($row['status_group'] ?? '');
            $name  = (string)($row['carrier_name'] ?? 'Inconnu');
            $cnt   = (int)($row['cnt'] ?? 0);
            if (!$group) { continue; }
            if (!isset($carrierByMonth[$key][$group][$name])) {
                $carrierByMonth[$key][$group][$name] = 0;
            }
            $carrierByMonth[$key][$group][$name] += $cnt;
        }
        // Normalise into percent arrays
        foreach ($carrierByMonth as $mkey => &$groups) {
            foreach ($groups as $grp => &$carriers) {
                $total = array_sum($carriers);
                $out = array();
                foreach ($carriers as $n => $c) {
                    $out[] = array(
                        'name'    => $n,
                        'count'   => $c,
                        'percent' => $total > 0 ? (int) round($c / $total * 100) : 0,
                    );
                }
                usort($out, function ($a, $b) { return $b['count'] - $a['count']; });
                $carriers = $out;
            }
            unset($carriers);
        }
        unset($groups);

        // ── Carrier breakdown per day (for drilled-month weekly tooltip) ───
        $carrierDaySql2 = "
            SELECT
                DATE(o.date_add) AS cday,
                COALESCE(c.name, 'Inconnu') AS carrier_name,
                CASE
                    WHEN o.current_state IN $inLivree THEN 'livree'
                    WHEN o.current_state IN $inLivAnn THEN 'livraison_annulee'
                END AS status_group,
                COUNT(1) AS cnt
            FROM `$ordersTable` o
            LEFT JOIN `$carrierTable` c ON c.id_carrier = o.id_carrier
            WHERE o.current_state IN $inAllLiv
            GROUP BY cday, carrier_name, status_group
            ORDER BY cday ASC";
        $carrierDayRows2 = Db::getInstance()->executeS($carrierDaySql2);

        // Build per-day carrier lookup: 'YYYY-MM-DD' => ['livree'=>[..], 'livraison_annulee'=>[..]]
        $carrierByDay = array();
        foreach ($carrierDayRows2 as $row) {
            $dt    = (string)($row['cday']         ?? '');
            $group = (string)($row['status_group'] ?? '');
            $name  = (string)($row['carrier_name'] ?? 'Inconnu');
            $cnt   = (int)($row['cnt']             ?? 0);
            if (!$dt || !$group) { continue; }
            if (!isset($carrierByDay[$dt][$group][$name])) { $carrierByDay[$dt][$group][$name] = 0; }
            $carrierByDay[$dt][$group][$name] += $cnt;
        }
        foreach ($carrierByDay as $dt => &$dGroups) {
            foreach ($dGroups as $grp => &$dCarriers) {
                $total = array_sum($dCarriers);
                $out2 = array();
                foreach ($dCarriers as $n => $c) {
                    $out2[] = array('name' => $n, 'count' => $c,
                        'percent' => $total > 0 ? (int)round($c / $total * 100) : 0);
                }
                usort($out2, function ($a, $b) { return $b['count'] - $a['count']; });
                $dCarriers = $out2;
            }
            unset($dCarriers);
        }
        unset($dGroups);

        return self::buildEvolutionResult($monthlyRows, $dailyRows, 'yr', 'mo', 'dt', $carrierByMonth, $carrierByDay);
    }

    /**
     * Shared builder: merges monthly + daily results, fills zero-order months,
     * attaches French short labels, and returns the canonical structure.
     */
    protected static function buildEvolutionResult(array $monthlyRows, array $dailyRows, $yrKey, $moKey, $dtKey, array $carrierByMonth = array(), array $carrierByDay = array())
    {
        $frMonths = array(
            1  => 'Jan',  2  => 'Fév',  3  => 'Mar',  4  => 'Avr',
            5  => 'Mai',  6  => 'Juin', 7  => 'Juil', 8  => 'Aoû',
            9  => 'Sep',  10 => 'Oct',  11 => 'Nov',  12 => 'Déc',
        );

        if (empty($monthlyRows)) {
            return array('firstOrderDate' => null, 'months' => array());
        }

        $firstRow = $monthlyRows[0];
        $lastRow  = $monthlyRows[count($monthlyRows) - 1];

        $firstYear  = (int) $firstRow[$yrKey];
        $firstMonth = (int) $firstRow[$moKey];
        $lastYear   = (int) $lastRow[$yrKey];
        $lastMonth  = (int) $lastRow[$moKey];

        $monthLookup = array();
        foreach ($monthlyRows as $row) {
            $key = sprintf('%04d-%02d', (int) $row[$yrKey], (int) $row[$moKey]);
            $monthLookup[$key] = array(
                'en_cours'          => (int) ($row['en_cours']          ?? 0),
                'livree'            => (int) ($row['livree']             ?? 0),
                'annulee'           => (int) ($row['annulee']            ?? 0),
                'livraison_annulee' => (int) ($row['livraison_annulee']  ?? 0),
            );
        }

        $dayLookup = array();
        foreach ($dailyRows as $row) {
            $date = (string) ($row[$dtKey] ?? '');
            if (strlen($date) < 10) {
                continue;
            }
            $monthKey = substr($date, 0, 7);
            $dayLookup[$monthKey][] = array(
                'date'              => $date,
                'en_cours'          => (int) ($row['en_cours']          ?? 0),
                'livree'            => (int) ($row['livree']             ?? 0),
                'annulee'           => (int) ($row['annulee']            ?? 0),
                'livraison_annulee' => (int) ($row['livraison_annulee']  ?? 0),
                // Per-day carrier breakdown — used by JS aggregateWeeksFromCache()
                'carriers'          => isset($carrierByDay[$date]) ? $carrierByDay[$date] : array(),
            );
        }

        $months = array();
        $yr = $firstYear;
        $mo = $firstMonth;

        while ($yr < $lastYear || ($yr === $lastYear && $mo <= $lastMonth)) {
            $key   = sprintf('%04d-%02d', $yr, $mo);
            $label = $frMonths[$mo] . ' ' . substr((string) $yr, 2);

            $totals = isset($monthLookup[$key])
                ? $monthLookup[$key]
                : array('en_cours' => 0, 'livree' => 0, 'annulee' => 0, 'livraison_annulee' => 0);

            $days = isset($dayLookup[$key]) ? $dayLookup[$key] : array();

            $monthKey2 = sprintf('%04d-%02d', $yr, $mo);
            $carriers  = isset($carrierByMonth[$monthKey2]) ? $carrierByMonth[$monthKey2] : array();

            $months[] = array(
                'year'     => $yr,
                'month'    => $mo,
                'label'    => $label,
                'totals'   => $totals,
                'days'     => $days,
                'carriers' => $carriers,
            );

            $mo++;
            if ($mo > 12) {
                $mo = 1;
                $yr++;
            }
        }

        $firstOrderDate = sprintf('%04d-%02d-01', $firstYear, $firstMonth);

        return array(
            'firstOrderDate' => $firstOrderDate,
            'months'         => $months,
        );
    }

    // ─────────────────────────────────────────────
    //  Date Helpers
    // ─────────────────────────────────────────────

    protected static function normalizeDateFilters($date_from, $date_to)
    {
        $from = self::normalizeDate($date_from);
        $to   = self::normalizeDate($date_to);

        if (!$from) {
            $from = date('Y-m-d');
        }
        if (!$to) {
            $to = date('Y-m-d');
        }

        if (strtotime($from) > strtotime($to)) {
            $tmp  = $from;
            $from = $to;
            $to   = $tmp;
        }

        return array(
            'date_from' => $from,
            'date_to'   => $to,
        );
    }

    protected static function normalizeDate($value)
    {
        if (!$value || !is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }

        return date('Y-m-d', $ts);
    }
}

