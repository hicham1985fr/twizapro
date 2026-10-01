<?php
/**
 * TWIZA Solidarity — demo: the roles that supply nothing, and their commission.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY NEW FEATURE OF 1.49.0 AND 1.50.0, EXERCISED ON DEMO ROWS ONLY.  │
 * │                                                                        │
 * │  Seven demo partners, marked `TWIZA-DEMO-2026` like the other three:   │
 * │    DEMO-C04  Référenceur       — referred DEMO-C01, C02 and C03        │
 * │    DEMO-C05  Vendeur exposant  — runs the Marrakech showroom           │
 * │    DEMO-C06  Exploitant        — runs the Casablanca showroom          │
 * │    DEMO-C07  Agrégateur        — commission on what is accepted        │
 * │    DEMO-C08  Revendeur         — buys and sells on, names the maker    │
 * │  and, since 2026-10-01, the last two kinds, each with a sign-in:       │
 * │    DEMO-C09  Partenaire TWIZA  — its role not yet stated               │
 * │    DEMO-C10  Association       — its members make what it supplies     │
 * │  and one signed agreement per rule, plus a digital-channel agreement   │
 * │  that must accrue NOTHING (owner decision 3). Then the pass runs.      │
 * │                                                                        │
 * │  NO REAL PARTNER IS TOUCHED. The two showrooms are TWIZA's own pilot    │
 * │  points; naming a demo operator on them is reversible with remove().   │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * DEMO-C01 and C02 were active with approved offers on 2026-09-25 before
 * wave A7 hid them; `activated_at` records that moment, which is exactly the
 * fact the référenceur's bonus is paid on. C03 never had an approved offer,
 * so its referral stays unpaid — the space shows both cases.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Commission\CommissionAccrualPass;
use Twiza\Solidarity\Application\Commission\CommissionAgreementService;
use Twiza\Solidarity\Application\Partner\PartnerRoleService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Commission\CommissionRule;
use Twiza\Solidarity\Domain\Commission\CommissionScope;
use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerRolesStep implements DemoStep
{
    private const EMPLOYEE = 1;
    private const NOTE = 'TWIZA-DEMO-2026';

    /** The two TWIZA showrooms, by code — never by id. */
    private const MARRAKECH = 'SHOWROOM-MRK-01';
    private const CASABLANCA = 'SHOWROOM-CAS-01';

    /** @var CooperativeRepository */
    private $repository;

    public function __construct(?CooperativeRepository $repository = null)
    {
        $this->repository = $repository ?? new CooperativeRepository();
    }

    public function key(): string
    {
        return 'partner-roles';
    }

    public function title(): string
    {
        return 'Référenceur, exposant, exploitant, agrégateur — their spaces and their commission';
    }

    /** @return array<int, array<string, mixed>> */
    public static function definitions(): array
    {
        return [
            ['external_id' => 4, 'code' => 'DEMO-C04', 'kind' => PartnerKind::REFERRER, 'active' => 1, 'geo' => [9, 93, 1849], /* Agadir */
             'legal_name' => 'Référenceur Souss (démo)', 'ar' => 'مُحيل سوس (ديمو)',
             'fr_desc' => 'Référenceur de démonstration : a amené trois producteurs.',
             'ar_desc' => 'مُحيل تجريبي: جاء بثلاثة منتجين.', 'email' => 'demo-c04@twiza.invalid'],
            ['external_id' => 5, 'code' => 'DEMO-C05', 'kind' => PartnerKind::EXHIBITOR, 'active' => 1, 'geo' => [7, 134, 2767], /* Marrakech */
             'legal_name' => 'Galerie Médina Marrakech (démo)', 'ar' => 'رواق المدينة مراكش (ديمو)',
             'fr_desc' => 'Vendeur exposant de démonstration : expose et vend au showroom de Marrakech.',
             'ar_desc' => 'بائع عارض تجريبي: يعرض ويبيع في معرض مراكش.', 'email' => 'demo-c05@twiza.invalid'],
            ['external_id' => 6, 'code' => 'DEMO-C06', 'kind' => PartnerKind::OPERATOR, 'active' => 1, 'geo' => [6, 106, 2299], /* Casablanca */
             'legal_name' => 'TWIZA Corner Casablanca — exploitant (démo)', 'ar' => 'ركن تويزا الدار البيضاء — مستغِلّ (ديمو)',
             'fr_desc' => 'Exploitant de démonstration : exploite le showroom de Casablanca.',
             'ar_desc' => 'مستغِلّ تجريبي: يشغّل معرض الدار البيضاء.', 'email' => 'demo-c06@twiza.invalid'],
            ['external_id' => 7, 'code' => 'DEMO-C07', 'kind' => PartnerKind::AGGREGATOR, 'active' => 0, 'geo' => [8, 138, 2814], /* Midelt */
             'legal_name' => 'Réseau Atlas Agrégation (démo)', 'ar' => 'شبكة الأطلس للتجميع (ديمو)',
             'fr_desc' => 'Agrégateur de démonstration : commission sur la valeur acceptée à la réception.',
             'ar_desc' => 'مُجمِّع تجريبي: عمولة على القيمة المقبولة عند الاستلام.', 'email' => 'demo-c07@twiza.invalid'],
            /* 2026-09-30 (ADR-303) — the seventh role, so every role has a space to try. */
            ['external_id' => 8, 'code' => 'DEMO-C08', 'kind' => PartnerKind::RESELLER, 'active' => 0, 'geo' => [3, 120, 2431], /* Fès */
             'legal_name' => 'Dar Tijara Fès — revendeur (démo)', 'ar' => 'دار التجارة فاس — معيد بيع (ديمو)',
             'fr_desc' => 'Revendeur de démonstration : achète et revend, en nommant chaque fois le producteur.',
             'ar_desc' => 'معيد بيع تجريبي: يشتري ويبيع، ويسمّي المنتِج في كل مرة.', 'email' => 'demo-c08@twiza.invalid'],
            /* 2026-10-01 — the last two kinds of the list, so that every
               kind has a space to sign in to. Created already active: like
               the others, the demo marker keeps them off the storefront. */
            ['external_id' => 9, 'code' => 'DEMO-C09', 'kind' => PartnerKind::UNSPECIFIED, 'active' => 1, 'geo' => [2, 146, 2918], /* Oujda */
             'legal_name' => 'Partenaire TWIZA de l\'Oriental (démo)', 'ar' => 'شريك تويزا من الشرق (ديمو)',
             'fr_desc' => 'Partenaire de démonstration dont le rôle n\'est pas encore renseigné.',
             'ar_desc' => 'شريك تجريبي لم يُحدَّد دوره بعد.', 'email' => 'demo-c09@twiza.invalid'],
            ['external_id' => 10, 'code' => 'DEMO-C10', 'kind' => PartnerKind::ASSOCIATION, 'active' => 1, 'geo' => [5, 99, 2165], /* Beni Mellal */
             'legal_name' => 'Association Femmes du Tadla (démo)', 'ar' => 'جمعية نساء تادلة (ديمو)',
             'fr_desc' => 'Association partenaire de démonstration : ses membres fabriquent ce qu\'elle fournit.',
             'ar_desc' => 'جمعية شريكة تجريبية: يصنع أعضاؤها ما تورّده.', 'email' => 'demo-c10@twiza.invalid'],
        ];
    }

    /** The agreements, by partner code. `valid_from` precedes every demo event. */
    public static function agreements(): array
    {
        return [
            ['partner' => 'DEMO-C04', 'rule' => CommissionRule::FIXED_ONCE, 'fixed_amount' => '150',
             'scope_type' => CommissionScope::GLOBAL_SCOPE],
            ['partner' => 'DEMO-C05', 'rule' => CommissionRule::PCT_OF_NET_SALES_COLLECTED, 'rate_percent' => '12',
             'scope_type' => CommissionScope::SALES_POINT, 'point' => self::MARRAKECH],
            ['partner' => 'DEMO-C06', 'rule' => CommissionRule::PCT_OF_NET_SALES_COLLECTED, 'rate_percent' => '8',
             'scope_type' => CommissionScope::SALES_POINT_CHANNEL, 'point' => self::CASABLANCA, 'channel' => 'pos_counter'],
            /* Decision 3: a digital channel may be signed and accrues nothing. */
            ['partner' => 'DEMO-C06', 'rule' => CommissionRule::PCT_OF_NET_SALES_COLLECTED, 'rate_percent' => '5',
             'scope_type' => CommissionScope::SALES_POINT_CHANNEL, 'point' => self::CASABLANCA, 'channel' => 'assisted_kiosk'],
            ['partner' => 'DEMO-C07', 'rule' => CommissionRule::PCT_OF_PURCHASE_RECEIVED, 'rate_percent' => '10',
             'scope_type' => CommissionScope::GLOBAL_SCOPE],
        ];
    }

    public function existing(): array
    {
        $partners = [];

        foreach (self::definitions() as $d) {
            $id = $this->repository->idByExternalLink(DemoSeedGuard::TOKEN, $d['external_id']);

            if ($id > 0) {
                $partners[$d['code']] = $id;
            }
        }

        $db = \Db::getInstance();
        $ids = $partners === [] ? '0' : implode(',', $partners);

        return [
            'partners' => $partners,
            'agreements' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_commission_agreement`
                 WHERE `id_ts_cooperative` IN (' . $ids . ') AND `notes_internal` = \'' . self::NOTE . '\''),
            'referrals' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative`
                 WHERE `referred_by_partner_id` IN (' . $ids . ')'),
            'points_run' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_sales_point`
                 WHERE `operator_partner_id` IN (' . $ids . ')'),
            'accruals' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_commission_accrual`
                 WHERE `id_ts_cooperative_snapshot` IN (' . $ids . ')'),
        ];
    }

    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $d) {
            if (!isset($state['partners'][$d['code']])) {
                $plan[] = $d['code'] . ' — create « ' . $d['legal_name'] . ' » as ' . $d['kind'];
            }
        }

        if ($state['referrals'] < 3) {
            $plan[] = 'record DEMO-C04 as the référenceur of DEMO-C01, C02, C03';
        }

        if ($state['points_run'] < 2) {
            $plan[] = 'name DEMO-C05 on ' . self::MARRAKECH . ' and DEMO-C06 on ' . self::CASABLANCA;
        }

        if ($state['agreements'] < count(self::agreements())) {
            $plan[] = 'draft and sign ' . (count(self::agreements()) - $state['agreements']) . ' agreement(s)';
        }

        /* The pass is planned only when it would record something: an
           item that is always « outstanding » reads as a step that never
           finishes. */
        $pending = (new CommissionAccrualPass())->run(false);
        $events = ($pending['partner_activated'] ?? 0) + ($pending['receipt_accepted'] ?? 0)
            + ($pending['sale_collected'] ?? 0) + ($pending['sale_refunded'] ?? 0);

        if ($events > 0) {
            $plan[] = 'run the commission pass — ' . $events . ' event(s) to record';
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];

        /* 1 · the partners */
        foreach (self::definitions() as $d) {
            if ($this->repository->idByExternalLink(DemoSeedGuard::TOKEN, $d['external_id']) > 0) {
                continue;
            }

            if ($this->repository->idByCode($d['code']) > 0) {
                $refused[] = $d['code'] . ' exists and is not marked as ours';
                continue;
            }

            $id = $this->repository->save(0, [
                'code' => $d['code'], 'legal_name' => $d['legal_name'], 'display_name_fallback' => $d['legal_name'],
                'partner_kind' => $d['kind'], 'id_ts_geo_region' => $d['geo'][0], 'id_ts_geo_province' => $d['geo'][1], 'id_ts_geo_city' => $d['geo'][2],
                'status' => CooperativeStatus::APPROVED, 'verification_status' => VerificationStatus::VERIFIED,
                'active' => $d['active'], 'email' => $d['email'],
                'external_source' => DemoSeedGuard::TOKEN, 'external_id' => $d['external_id'],
            ], [
                2 => ['display_name' => $d['legal_name'], 'short_description' => $d['fr_desc']],
                3 => ['display_name' => $d['ar'], 'short_description' => $d['ar_desc']],
            ]);

            $id > 0 ? $written[] = $d['code'] . ' created, id ' . $id : $refused[] = $d['code'] . ' could not be written';
        }

        $ids = [];

        foreach (array_merge(self::definitions(), [['external_id' => 1, 'code' => 'DEMO-C01'],
                ['external_id' => 2, 'code' => 'DEMO-C02'], ['external_id' => 3, 'code' => 'DEMO-C03']]) as $d) {
            $ids[$d['code']] = $this->repository->idByExternalLink(DemoSeedGuard::TOKEN, $d['external_id']);
        }

        $db = \Db::getInstance();
        $roles = new PartnerRoleService();

        /* 2 · the referrals, through the service and its refusals */
        foreach (['DEMO-C01', 'DEMO-C02', 'DEMO-C03'] as $code) {
            if ($ids[$code] < 1 || $ids['DEMO-C04'] < 1) {
                $refused[] = $code . ' — run the cooperatives step first';
                continue;
            }

            $result = $roles->setReferrer($ids[$code], $ids['DEMO-C04']);
            $result['ok'] ? $written[] = $code . ' referred by DEMO-C04' : $refused[] = $code . ' — ' . $result['message'];
        }

        /* C01 and C02 were activated on the day their offers were approved,
           before A7 hid them. Written only if empty: activated_at never moves. */
        foreach (['DEMO-C01', 'DEMO-C02'] as $code) {
            $first = (string) $db->getValue('SELECT MIN(`updated_at`) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
                 WHERE `id_ts_cooperative` = ' . (int) $ids[$code] . ' AND `status` = \'approved\'');

            if ($first !== '' && $db->update('ts_cooperative', ['activated_at' => pSQL($first)],
                    '`id_ts_cooperative` = ' . (int) $ids[$code] . ' AND `activated_at` IS NULL')
                && $db->Affected_Rows() === 1) {
                $written[] = $code . ' activated_at = ' . $first;
            }
        }

        /* 3 · the points */
        foreach (['DEMO-C05' => self::MARRAKECH, 'DEMO-C06' => self::CASABLANCA] as $code => $point) {
            $idPoint = $this->pointId($point);
            $result = $roles->setPointOperator($idPoint, $ids[$code]);
            $result['ok'] ? $written[] = $code . ' runs ' . $point : $refused[] = $code . ' — ' . $result['message'];
        }

        /* 4 · the agreements, drafted and signed through the service */
        $service = new CommissionAgreementService();

        foreach (self::agreements() as $a) {
            $idPartner = (int) $ids[$a['partner']];
            $idPoint = isset($a['point']) ? $this->pointId($a['point']) : 0;
            $exists = (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_commission_agreement`
                 WHERE `id_ts_cooperative` = ' . $idPartner . ' AND `rule` = \'' . pSQL($a['rule']) . '\'
                   AND IFNULL(`scope_sales_channel`, \'\') = \'' . pSQL($a['channel'] ?? '') . '\'
                   AND `notes_internal` = \'' . self::NOTE . '\'');

            if ($exists > 0) {
                continue;
            }

            $draft = $service->draft([
                'id_ts_cooperative' => $idPartner, 'rule' => $a['rule'],
                'rate_percent' => $a['rate_percent'] ?? '', 'fixed_amount' => $a['fixed_amount'] ?? '',
                'scope_type' => $a['scope_type'], 'scope_id_ts_sales_point' => $idPoint,
                'scope_sales_channel' => $a['channel'] ?? '', 'valid_from' => '2026-09-01',
                'notes_internal' => self::NOTE,
            ], self::EMPLOYEE);

            if (!$draft['ok']) {
                $refused[] = $a['partner'] . ' ' . $a['rule'] . ' — ' . $draft['message'];
                continue;
            }

            $signed = $service->sign((int) $draft['id'], self::EMPLOYEE);
            $signed['ok'] ? $written[] = $a['partner'] . ' agreement ' . $a['rule'] . ($a['channel'] ?? '') . ' signed'
                : $refused[] = $a['partner'] . ' — ' . $signed['message'];
        }

        /* 5 · the pass */
        $report = (new CommissionAccrualPass())->run(true);
        $written[] = 'pass: ' . json_encode(array_filter($report));

        return ['written' => $written, 'refused' => $refused];
    }

    /**
     * Take everything this step wrote back out: agreements and their
     * accruals (demo rows only), the two showrooms back to TWIZA, the
     * referrals of the three demo cooperatives. The demo partners stay,
     * marked, like the other demo rows.
     *
     * @return string[]
     */
    public function remove(): array
    {
        $db = \Db::getInstance();
        $state = $this->existing();
        $ids = $state['partners'] === [] ? '0' : implode(',', $state['partners']);
        $done = [];

        $agreements = array_map('intval', array_column((array) $db->executeS('SELECT `id_ts_commission_agreement`
             FROM `' . _DB_PREFIX_ . 'ts_commission_agreement`
             WHERE `id_ts_cooperative` IN (' . $ids . ') AND `notes_internal` = \'' . self::NOTE . '\''), 'id_ts_commission_agreement'));

        if ($agreements !== []) {
            $db->delete('ts_commission_accrual', '`id_ts_commission_agreement` IN (' . implode(',', $agreements) . ')');
            $done[] = 'accruals removed: ' . $db->Affected_Rows();
            $db->delete('ts_commission_agreement', '`id_ts_commission_agreement` IN (' . implode(',', $agreements) . ')');
            $done[] = 'agreements removed: ' . $db->Affected_Rows();
        }

        $db->update('ts_sales_point', ['operator_partner_id' => null], '`operator_partner_id` IN (' . $ids . ')', 0, true);
        $done[] = 'showrooms back to TWIZA: ' . $db->Affected_Rows();
        $db->update('ts_cooperative', ['referred_by_partner_id' => null, 'referred_at' => null],
            '`referred_by_partner_id` IN (' . $ids . ')', 0, true);
        $done[] = 'referrals cleared: ' . $db->Affected_Rows();

        return $done;
    }

    private function pointId(string $code): int
    {
        return (int) \Db::getInstance()->getValue('SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . 'ts_sales_point`
             WHERE `code` = \'' . pSQL($code) . '\'');
    }
}
