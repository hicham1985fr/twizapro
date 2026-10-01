<?php
/**
 * TWIZA Solidarity — demo: each role's own functions (ADR-304 … ADR-314).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE ROW OF EACH STATE WORTH SEEING, WRITTEN THROUGH THE SERVICES.      │
 * │                                                                        │
 * │    DEMO-C04  référenceur   five producer files: one under review,     │
 * │                            one accepted (→ DEMO-C03), one already     │
 * │                            known, one declined, one withdrawn          │
 * │    DEMO-C07  agrégateur    two producers in its network, one of them  │
 * │                            since removed by TWIZA with a reason        │
 * │    DEMO-C06  exploitant    a shelf count checked, a restock taken     │
 * │    DEMO-C05  exposant      a restock declined with a reason           │
 * │    DEMO-C08  revendeur     two proposals naming the maker — one made  │
 * │                            into an offer, whose maker it proves        │
 * │    TWIZA                   a product put out to C01, C03 and C08:     │
 * │                            C03's answer accepted, C08's not retained  │
 * │    DEMO-C03  artisan       an advance on that answer, approved, paid  │
 * │    DEMO-C01  unité         its workshop checked; a floor applied, one │
 * │                            refused, one waiting                        │
 * │    DEMO-C08  revendeur     its selling link (ADR-315) — which brings  │
 * │                            no order: a demo code is never live         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * EACH ITEM KNOWS ITSELF BY A KEY: sha1(token | item) in the row's own
 * `client_key` — the column every one of these tables already has so a
 * double click writes once. The two without one (a proposal, a call) are
 * known by their name. So `existing()` looks, and a half-undone demo is
 * completed rather than doubled.
 *
 * WHAT IT DOES NOT SEED: a supplier's answer to a supply request (ADR-306).
 * That answers an ASSIGNMENT on a real order line, and a demo creates no
 * order. The answers on the counter sales of 2026-09-25/26 were made by
 * hand and stay as they are.
 *
 * Nothing is sent.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Advance\AdvanceRequestService;
use Twiza\Solidarity\Application\Advance\AdvanceReviewService;
use Twiza\Solidarity\Application\Offer\OfferMakerReviewService;
use Twiza\Solidarity\Application\Offer\OfferMakerService;
use Twiza\Solidarity\Application\ProductionUnit\ProductionUnitReviewService;
use Twiza\Solidarity\Application\ProductionUnit\ProductionUnitService;
use Twiza\Solidarity\Application\Proposal\CooperativeProductProposalService;
use Twiza\Solidarity\Application\Proposal\ProductProposalReviewService;
use Twiza\Solidarity\Application\Referral\PartnerReferralService;
use Twiza\Solidarity\Application\Referral\ReferralReviewService;
use Twiza\Solidarity\Application\SalesPoint\PointReportReviewService;
use Twiza\Solidarity\Application\SalesPoint\PointReportService;
use Twiza\Solidarity\Application\SupplyCall\SupplyCallAnswerService;
use Twiza\Solidarity\Application\SupplyCall\SupplyCallService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class RoleFunctionsStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** code => external id, as the partner steps created them */
    private const PARTNERS = [
        'DEMO-C01' => 1, 'DEMO-C02' => 2, 'DEMO-C03' => 3, 'DEMO-C04' => 4,
        'DEMO-C05' => 5, 'DEMO-C06' => 6, 'DEMO-C07' => 7, 'DEMO-C08' => 8,
    ];

    /** The product put out, and the teapot DEMO-C08 proposes. */
    private const CALL_PRODUCT = 1260;
    private const TEAPOT_PRODUCT = 1249;
    private const CALL_TITLE = 'كأس نحاسي مطروق يدويًا (ديمو)';

    /** @var CooperativeRepository */
    private $repository;

    public function __construct(?CooperativeRepository $repository = null)
    {
        $this->repository = $repository ?? new CooperativeRepository();
    }

    public function key(): string
    {
        return 'role-functions';
    }

    public function title(): string
    {
        return 'Each role\'s own functions, one row of each state';
    }

    /** The key an item's row carries in `client_key`. */
    public static function keyOf(string $item): string
    {
        return sha1(DemoSeedGuard::TOKEN . '|role-functions|' . $item);
    }

    /**
     * The producer files. `by` is the partner that sends, `then` what TWIZA
     * does with it.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function files(): array
    {
        return [
            'ref-review' => ['by' => 'DEMO-C04', 'then' => 'review', 'fields' => ['producer_name' => 'ورشة الحسين للنحاس', 'producer_kind' => 'artisan',
                'craft' => 'صواني وأباريق نحاس منقوش', 'locality' => 'تارودانت', 'phone' => '0661 23 45 67', 'contact_name' => 'الحسين',
                'note' => 'يعمل مع ابنيه، ويبيع الآن في سوق تارودانت فقط.']],
            'ref-known' => ['by' => 'DEMO-C04', 'then' => 'duplicate', 'reason' => 'رواق المدينة بمراكش شريك لدى تويزا من قبل، بصفته بائعًا عارضًا.',
                'fields' => ['producer_name' => 'رواق المدينة', 'producer_kind' => 'production_unit', 'craft' => 'زرابي', 'locality' => 'مراكش',
                'phone' => '+212 524 00 00 05']],
            'ref-withdrawn' => ['by' => 'DEMO-C04', 'then' => 'withdraw', 'fields' => ['producer_name' => 'تعاونية نساء إملشيل',
                'producer_kind' => 'production_unit', 'craft' => 'حنبل وأغطية صوف', 'locality' => 'إملشيل', 'phone' => '0677 88 99 00']],
            'ref-accepted' => ['by' => 'DEMO-C04', 'then' => 'accept', 'partner' => 'DEMO-C03', 'fields' => ['producer_name' => 'Coopérative Chefchaouen du Tissage',
                'producer_kind' => 'production_unit', 'craft' => 'Couvertures et foutas tissées', 'locality' => 'Chefchaouen', 'phone' => '0539 98 76 54']],
            'ref-declined' => ['by' => 'DEMO-C04', 'then' => 'reject', 'reason' => 'إنتاج آلي؛ تويزا تقبل الإنتاج الحِرفي وحده.',
                'fields' => ['producer_name' => 'مصنع الأواني العصرية', 'producer_kind' => 'production_unit', 'craft' => 'أوانٍ مقولبة بالآلة',
                'locality' => 'سلا', 'phone' => '0661 00 11 22']],
            'net-active' => ['by' => 'DEMO-C07', 'then' => 'accept', 'partner' => 'DEMO-C01', 'fields' => ['producer_name' => 'Coopérative Azilal du Tapis (démo)',
                'producer_kind' => 'production_unit', 'craft' => 'زرابي أزيلال', 'locality' => 'Azilal', 'phone' => '0523 45 67 89']],
            'net-ended' => ['by' => 'DEMO-C07', 'then' => 'accept', 'partner' => 'DEMO-C03', 'end' => 'انتقلت التعاونية إلى البيع لتويزا مباشرة.',
                'fields' => ['producer_name' => 'تعاونية تيغدوين للصوف', 'producer_kind' => 'production_unit', 'craft' => 'حنبل وأغطية',
                'locality' => 'ميدلت', 'phone' => '0662 11 22 33']],
        ];
    }

    /**
     * Every item, in the order the story happens: what it is called, and
     * whether it is there.
     *
     * @return array<string, string> item => sentence
     */
    public static function items(): array
    {
        $out = [];

        foreach (self::files() as $item => $f) {
            $out[$item] = $f['by'] . ' — producer file « ' . $f['fields']['producer_name'] . ' », then ' . $f['then'];
        }

        return $out + [
            'count-c06' => 'DEMO-C06 — a blind shelf count at its point, checked by TWIZA',
            'restock-c06' => 'DEMO-C06 — a restock request, taken into the demo replenishment',
            'restock-c05' => 'DEMO-C05 — a restock request, declined with a reason',
            'hours-c06' => 'DEMO-C06 — proposes its point\'s weekly hours; TWIZA applies them (ADR-322)',
            'proposal-tray' => 'DEMO-C08 — proposes a copper tray, naming the maker',
            'proposal-teapot' => 'DEMO-C08 — proposes a copper teapot, made into a draft offer',
            'maker-c08' => 'DEMO-C08 — proves the maker of the teapot offer; TWIZA records it',
            'call' => 'TWIZA — puts the hammered copper cup out to DEMO-C01, C03 and C08',
            'answer-c03' => 'DEMO-C03 — answers the call; accepted into a draft offer',
            'answer-c08' => 'DEMO-C08 — answers the call; not retained, with a reason',
            'answer-c01-recorded' => 'DEMO-C01 — answers by telephone; TWIZA records it for it (ADR-320)',
            'advance-c03' => 'DEMO-C03 — asks an advance on its accepted answer; approved and paid',
            'workshop-c01' => 'DEMO-C01 — declares its workshop; TWIZA checks it',
            'floor-applied' => 'DEMO-C01 — a floor of 16 on its argan oil, applied',
            'floor-refused' => 'DEMO-C01 — a floor of 2 500 on its rug, not applied',
            'floor-waiting' => 'DEMO-C01 — a floor of 2 500 on its argan oil, waiting',
            'link-c08' => 'DEMO-C08 — asks for its selling link',
            'speciality-c03' => 'DEMO-C03 — declares « Art du Métal » as its speciality; TWIZA approves',
            'proposal-c07' => 'DEMO-C07 — proposes an Azilal rug, made into a draft offer',
            'maker-c07' => 'DEMO-C07 — names DEMO-C01, of its network, as the maker; TWIZA records it (ADR-321)',
        ];
    }

    public function existing(): array
    {
        $present = array_keys(array_filter($this->presence()));

        return ['present' => count($present) . ' of ' . count(self::items()), 'missing' => array_values(array_diff(array_keys(self::items()), $present))];
    }

    public function plan(): array
    {
        $ids = $this->ids();

        if (count($ids) < count(self::PARTNERS)) {
            return ['the demo partners are not all there — run cooperatives, accounts and partner-roles first'];
        }

        $plan = [];

        foreach ($this->presence() as $item => $there) {
            if (!$there) {
                $plan[] = self::items()[$item];
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $w = [];
        $x = [];
        $ids = $this->ids();

        if (count($ids) < count(self::PARTNERS)) {
            return ['written' => [], 'refused' => ['the demo partners are not all there']];
        }

        $there = $this->presence();

        /* 1 · producer files and the network */
        $files = new PartnerReferralService();
        $review = new ReferralReviewService();

        foreach (self::files() as $item => $f) {
            if ($there[$item]) {
                continue;
            }

            $s = $files->submit($this->as($f['by'], $ids[$f['by']]), $f['fields'] + ['consent' => 1, 'no_promise' => 1], self::keyOf($item));

            if ($s['status'] !== PartnerReferralService::OK) {
                $x[] = $item . ' — ' . $s['status'] . ' ' . implode(',', $s['errors']);
                continue;
            }

            $id = (int) $s['id'];
            $r = ['ok' => true, 'message' => ''];

            switch ($f['then']) {
                case 'review':
                    $r = $review->startReview(self::EMPLOYEE, $id);
                    break;
                case 'duplicate':
                    $r = $review->markDuplicate(self::EMPLOYEE, $id, (string) $f['reason']);
                    break;
                case 'reject':
                    $r = $review->reject(self::EMPLOYEE, $id, (string) $f['reason']);
                    break;
                case 'withdraw':
                    $wd = $files->withdraw($this->as($f['by'], $ids[$f['by']]), $id);
                    $r = ['ok' => $wd['status'] === PartnerReferralService::OK, 'message' => $wd['status']];
                    break;
                case 'accept':
                    $r = $review->accept(self::EMPLOYEE, $id, $ids[(string) $f['partner']]);

                    if ($r['ok'] && isset($f['end'])) {
                        $link = (int) \Db::getInstance()->getValue('SELECT `id_ts_partner_network` FROM `' . _DB_PREFIX_ . 'ts_partner_network`
                             WHERE `id_ts_referral_submission` = ' . $id);
                        $r = $review->endNetworkLink(self::EMPLOYEE, $link, (string) $f['end']);
                    }
                    break;
            }

            $r['ok'] ? $w[] = $item . ' — file ' . $id . ', ' . $f['then'] : $x[] = $item . ' — ' . $r['message'];
        }

        /* 2 · the points: a count, two restock requests */
        $points = new PointReportService();
        $pointReview = new PointReportReviewService();
        /* The points the two showroom partners run — never an id written here. */
        $c05Point = $this->pointOf($ids['DEMO-C05']);
        $c06Point = $this->pointOf($ids['DEMO-C06']);

        if (!$there['count-c06']) {
            $c = $points->recordCount($this->as('DEMO-C06', $ids['DEMO-C06']), $c06Point,
                $this->onShelf($c06Point, ['1253:0' => '17', '1347:0' => '18']), '', self::keyOf('count-c06'));
            $ok = $c['status'] === PointReportService::OK
                && $pointReview->reviewCount(self::EMPLOYEE, (int) $c['id'], 'على الأرجح سوار مباع لم يُسجَّل في الشبّاك؛ نتحقّق منه قبل أي تسوية.')['ok'];
            $ok ? $w[] = 'count-c06 — count ' . $c['id'] . ' checked' : $x[] = 'count-c06 — ' . $c['status'];
        }

        if (!$there['restock-c06']) {
            $c = $points->requestRestock($this->as('DEMO-C06', $ids['DEMO-C06']), $c06Point,
                $this->onShelf($c06Point, ['1347:0' => '12']), '', self::keyOf('restock-c06'));
            $req = (string) \Db::getInstance()->getValue('SELECT `code` FROM `' . _DB_PREFIX_ . 'ts_replenishment_request`
                 WHERE `notes_internal` LIKE \'' . pSQL(DemoSeedGuard::TOKEN) . '%\' AND `id_ts_sales_point` = ' . $c06Point . '
                 ORDER BY `id_ts_replenishment_request` ASC');
            $ok = $c['status'] === PointReportService::OK && $req !== ''
                && $pointReview->takeRestock(self::EMPLOYEE, (int) $c['id'], $req)['ok'];
            $ok ? $w[] = 'restock-c06 — taken into ' . $req : $x[] = 'restock-c06 — ' . $c['status'] . ($req === '' ? ', no demo replenishment' : '');
        }

        if (!$there['restock-c05']) {
            $c = $points->requestRestock($this->as('DEMO-C05', $ids['DEMO-C05']), $c05Point,
                $this->onShelf($c05Point, ['1831:0' => '10', '1776:0' => '4']), 'نفدت الجلابيات الزرقاء قبل العيد.', self::keyOf('restock-c05'));
            $ok = $c['status'] === PointReportService::OK && $pointReview->declineRestock(self::EMPLOYEE, (int) $c['id'],
                'عطر «Sauvage» لم يعد في الكتالوج؛ الجلابيات تصل مع الشحنة القادمة.')['ok'];
            $ok ? $w[] = 'restock-c05 — declined' : $x[] = 'restock-c05 — ' . $c['status'];
        }

        if (!$there['hours-c06']) {
            $week = [];

            foreach (range(1, 7) as $day) {
                $week[$day] = $day === 7 ? ['closed' => '1'] : ['opens' => '10:00', 'closes' => '20:00'];
            }

            $h = $points->requestHours($this->as('DEMO-C06', $ids['DEMO-C06']), $c06Point, $week,
                'ديمو: نقترح الفتح من العاشرة إلى الثامنة، والأحد مغلق.', self::keyOf('hours-c06'));
            $ok = $h['status'] === PointReportService::OK && $pointReview->applyHours(self::EMPLOYEE, (int) $h['id'])['ok'];
            $ok ? $w[] = 'hours-c06 — applied' : $x[] = 'hours-c06 — ' . $h['status'];
        }

        /* 3 · the revendeur: two proposals naming the maker, one made an offer, its maker proved */
        $c08 = $this->as('DEMO-C08', $ids['DEMO-C08']);
        $proposals = new CooperativeProductProposalService();
        $proposalReview = new ProductProposalReviewService();
        $base = ['proposed_category_hint' => 'نحاسيات', 'proposed_maker_name' => 'ورشة الصفّارين — فاس', 'currency_iso' => 'MAD',
            'default_supply_mode' => 'purchased'];

        if (!$there['proposal-tray']) {
            $d = $proposals->createDraft($c08, $base + ['proposed_name' => 'صينية نحاس منقوشة — فاس', 'cooperative_reference' => 'DT-FES-014',
                'proposed_description' => 'صينية نحاس بقطر 40 سم، منقوشة يدويًا بزخارف فاسية. (ديمو)', 'requested_purchase_price' => '380',
                'preparation_days_min' => '3', 'preparation_days_max' => '7']);
            $ok = !empty($d['id']) && !empty($proposals->submit($c08, (int) $d['id'])['ok']);
            $ok ? $w[] = 'proposal-tray — submitted' : $x[] = 'proposal-tray — ' . json_encode($d);
        }

        if (!$there['proposal-teapot']) {
            $d = $proposals->createDraft($c08, $base + ['proposed_name' => 'إبريق شاي نحاسي مطروق — فاس', 'cooperative_reference' => 'DT-FES-021',
                'proposed_description' => 'إبريق شاي من النحاس المطروق يدويًا، سعة لتر واحد. (ديمو)', 'requested_purchase_price' => '260',
                'preparation_days_min' => '2', 'preparation_days_max' => '5']);
            $id = (int) ($d['id'] ?? 0);
            $ok = $id > 0 && !empty($proposals->submit($c08, $id)['ok'])
                && $proposalReview->beginReview($id, self::EMPLOYEE)['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED
                && $proposalReview->approve($id, self::EMPLOYEE, 'ديمو')['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED
                && $proposalReview->materialize($id, self::EMPLOYEE, self::TEAPOT_PRODUCT)['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED;
            $ok ? $w[] = 'proposal-teapot — made into a draft offer' : $x[] = 'proposal-teapot — ' . json_encode($d);
        }

        if (!$this->presence()['maker-c08']) {
            $offer = (int) \Db::getInstance()->getValue('SELECT `id_ts_cooperative_product_offer` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
                 WHERE `id_ts_cooperative` = ' . $ids['DEMO-C08'] . ' AND `id_product` = ' . self::TEAPOT_PRODUCT);
            $proof = tempnam(sys_get_temp_dir(), 'twzmkr');
            file_put_contents($proof, SharedSpaceStep::pdf('Facture - Atelier des dinandiers, Fes (demo)',
                ['Document de demonstration.', 'Theiere en cuivre martele, 20 pieces.', 'Ce document n a aucune valeur.']));
            $m = (new OfferMakerService())->declare($c08, ['id_offer' => (string) $offer, 'maker_name' => 'ورشة الصفّارين',
                'maker_locality' => 'فاس — ساحة الصفّارين', 'production_type' => 'handmade', 'note' => ''], $proof, 'facture-seffarine-demo.pdf', self::keyOf('maker-c08'));
            @unlink($proof);
            $ok = $m['status'] === OfferMakerService::OK && (new OfferMakerReviewService())->approve(self::EMPLOYEE, (int) $m['id'])['ok'];
            $ok ? $w[] = 'maker-c08 — the maker is on the offer' : $x[] = 'maker-c08 — ' . $m['status'] . ' ' . implode(',', $m['errors'] ?? []);
        }

        /* 4 · a product put out, two answers, and an advance on the accepted one */
        $calls = new SupplyCallService();
        $answers = new SupplyCallAnswerService();
        $idCall = $this->callId(true);
        $c05Point = $this->pointOf($ids['DEMO-C05']);
        $c06Point = $this->pointOf($ids['DEMO-C06']);

        /* A missing answer needs a call still OPEN to answers: the demo call
           closes after two weeks, so a later reseed opens a fresh one. */
        if ($idCall === 0 && (!$there['call'] || !$there['answer-c03'] || !$there['answer-c08'])) {
            $o = $calls->open(self::EMPLOYEE, self::CALL_PRODUCT, self::CALL_TITLE,
                "نبحث عن صنّاع لكأس نحاسي مطروق يدويًا، سعته 25 سل، بتشطيب عتيق.\nالتغليف فردي في ورق كرافت. (ديمو)", 60,
                date('Y-m-d', strtotime('+14 days')), [$ids['DEMO-C01'] => 'invited', $ids['DEMO-C03'] => 'invited', $ids['DEMO-C08'] => 'invited']);
            $idCall = $o['ok'] ? $this->callId(true) : 0;
            $o['ok'] ? $w[] = 'call — opened' : $x[] = 'call — ' . $o['message'];
        }

        $givenAnswers = [
            'answer-c03' => ['DEMO-C03', ['price' => '85.50', 'lead_min' => '7', 'lead_max' => '12', 'capacity_quantity' => '15', 'capacity_period' => 'week',
                'quantity' => '40', 'id_point' => (string) $c06Point, 'note' => 'نطرق النحاس يدويًا في شفشاون، ونستطيع التسليم على دفعتين.'], 'accept'],
            'answer-c08' => ['DEMO-C08', ['price' => '95', 'lead_min' => '10', 'lead_max' => '15', 'capacity_quantity' => '30', 'capacity_period' => 'week',
                'quantity' => '60', 'id_point' => (string) $c05Point, 'note' => 'نشتريه من ورشة الصفّارين بفاس.'], 'decline'],
        ];

        foreach ($givenAnswers as $item => [$code, $answer, $then]) {
            if ($there[$item] || $idCall === 0) {
                continue;
            }

            $a = $answers->answer($this->as($code, $ids[$code]), $idCall, $answer, [$c05Point, $c06Point], self::keyOf($item));

            if ($a['status'] !== SupplyCallAnswerService::OK) {
                $x[] = $item . ' — ' . $a['status'] . ' ' . implode(',', $a['errors']);
                continue;
            }

            $d = $then === 'accept' ? $calls->accept(self::EMPLOYEE, (int) $a['id'])
                : $calls->decline(self::EMPLOYEE, (int) $a['id'], 'نفضّل صانعًا يصنع بنفسه لهذا المنتج؛ عرضكم محفوظ لطرح قادم.');
            $d['ok'] ? $w[] = $item . ' — ' . $then : $x[] = $item . ' — ' . $d['message'];
        }

        if (!$there['answer-c01-recorded'] && $idCall > 0) {
            $r = $answers->recordFor(self::EMPLOYEE, $idCall, $ids['DEMO-C01'], ['price' => '90', 'lead_min' => '8', 'lead_max' => '14',
                'capacity_quantity' => '10', 'capacity_period' => 'week', 'quantity' => '30', 'id_point' => (string) $c06Point,
                'note' => 'ديمو: أجاب بالهاتف، يصنع الكأس بالقالب ثم يطرقه يدويًا.'], [$c05Point, $c06Point], 'phone', date('Y-m-d'));
            $r['ok'] ? $w[] = 'answer-c01-recorded — by telephone' : $x[] = 'answer-c01-recorded — ' . $r['message'] . implode(',', $r['errors']);
        }

        if (!$this->presence()['advance-c03']) {
            $c03 = $this->as('DEMO-C03', $ids['DEMO-C03']);
            $answer = (int) \Db::getInstance()->getValue('SELECT `id_ts_supply_call_answer` FROM `' . _DB_PREFIX_ . 'ts_supply_call_answer`
                 WHERE `client_key` = \'' . pSQL(self::keyOf('answer-c03')) . '\' AND `status` = \'accepted\'');
            $a = (new AdvanceRequestService())->request($c03, 1, ['basis' => 'call_answer:' . $answer, 'purpose' => 'raw_materials',
                'amount' => '1500', 'note' => 'شراء صفائح النحاس للكمية المتفق عليها'], self::keyOf('advance-c03'));
            $advances = new AdvanceReviewService();
            $ok = $a['status'] === AdvanceRequestService::OK
                && $advances->approve(self::EMPLOYEE, (int) $a['id'], '1200', 'نمنح 1200 درهم الآن، والباقي عند التسليم.')['ok']
                && $advances->recordPayment(self::EMPLOYEE, (int) $a['id'], date('Y-m-d'), 'DEMO-VIR-0001')['ok'];
            $ok ? $w[] = 'advance-c03 — approved 1 200 and paid' : $x[] = 'advance-c03 — ' . $a['status'] . ' ' . implode(',', $a['errors']);
        }

        /* 5 · the production unit: its workshop, and three floors */
        $c01 = $this->as('DEMO-C01', $ids['DEMO-C01']);
        $units = new ProductionUnitService();
        $unitReview = new ProductionUnitReviewService();

        if (!$there['workshop-c01']) {
            $d = $units->declareWorkshop($c01, ['locality' => 'تمصلوحت، إقليم الحوز', 'premises' => 'rented', 'surface' => '120',
                'equipment' => 'مكبسان يدويان للعصر، مطحنة حجرية، ثلاث طاولات تجفيف', 'people' => '9', 'women' => '7',
                'processes' => 'تكسير يدوي ثم تحميص خفيف وعصر بارد، وتصفية على مرحلتين'], self::keyOf('workshop-c01'));
            $ok = $d['status'] === ProductionUnitService::OK
                && $unitReview->verifyWorkshop(self::EMPLOYEE, (int) $d['id'], 'ديمو: صور الورشة ومكالمة مع المسيّرة')['ok'];
            $ok ? $w[] = 'workshop-c01 — checked' : $x[] = 'workshop-c01 — ' . $d['status'] . ' ' . implode(',', $d['errors']);
        }

        $argan = $this->offerOf($ids['DEMO-C01'], 'DEMO-O-01');
        $rug = $this->offerOf($ids['DEMO-C01'], 'DEMO-O-03');
        $floors = [
            'floor-applied' => [$argan, '16', 'apply', 'ديمو'],
            'floor-refused' => [$rug, '2500', 'reject', 'السعر الساري 2100 درهم أقلّ من الحدّ المقترح؛ اقترحوا تعديل السعر أولًا.'],
            'floor-waiting' => [$argan, '2500', 'wait', ''],
        ];

        foreach ($floors as $item => [$offer, $floor, $then, $note]) {
            if ($there[$item]) {
                continue;
            }

            $p = $units->proposeFloor($c01, 1, ['id_offer' => (string) $offer, 'floor' => $floor, 'note' => ''], self::keyOf($item));

            if ($p['status'] !== ProductionUnitService::OK) {
                $x[] = $item . ' — ' . $p['status'] . ' ' . implode(',', $p['errors']);
                continue;
            }

            $r = $then === 'apply' ? $unitReview->applyFloor(self::EMPLOYEE, (int) $p['id'], $note)
                : ($then === 'reject' ? $unitReview->rejectFloor(self::EMPLOYEE, (int) $p['id'], $note) : ['ok' => true, 'message' => '']);
            $r['ok'] ? $w[] = $item . ' — ' . $then : $x[] = $item . ' — ' . $r['message'];
        }

        /* 7 · the artisan's speciality (ADR-318), named by its category, never its id */
        if (!$there['speciality-c03']) {
            $metal = (int) \Db::getInstance()->getValue('SELECT `id_category` FROM `' . _DB_PREFIX_ . 'category_lang`
                 WHERE `name` = \'Art du Métal\' ORDER BY `id_category` ASC');
            $sp = new \Twiza\Solidarity\Application\Speciality\SpecialityService();
            $d = $sp->declare($this->as('DEMO-C03', $ids['DEMO-C03']), 1, 'add', $metal, 'كؤوس وصواني من النحاس المطروق', self::keyOf('speciality-c03'));
            $ok = $d['status'] === \Twiza\Solidarity\Application\Speciality\SpecialityService::OK && $sp->approve(self::EMPLOYEE, (int) $d['id'])['ok'];
            $ok ? $w[] = 'speciality-c03 — approved' : $x[] = 'speciality-c03 — ' . $d['status'] . ' ' . implode(',', $d['errors']);
        }

        /* 8 · the agrégateur: an offer, and its maker named from its network (ADR-321) */
        $c07 = $this->as('DEMO-C07', $ids['DEMO-C07']);
        $rugProduct = (int) \Db::getInstance()->getValue('SELECT `id_product` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative_product_offer` = ' . $this->offerOf($ids['DEMO-C01'], 'DEMO-O-03'));

        if (!$there['proposal-c07'] && $rugProduct > 0) {
            $d = $proposals->createDraft($c07, ['proposed_name' => 'زربية أزيلال من شبكتنا (ديمو)', 'proposed_category_hint' => 'زرابي',
                'proposed_description' => 'زربية أزيلال من صنع تعاونية في شبكتنا. (ديمو)', 'proposed_maker_name' => 'Coopérative Azilal (démo)',
                'cooperative_reference' => 'AG-AZL-01', 'requested_purchase_price' => '1900', 'currency_iso' => 'MAD',
                'preparation_days_min' => '10', 'preparation_days_max' => '20', 'default_supply_mode' => 'purchased']);
            $id = (int) ($d['id'] ?? 0);
            $ok = $id > 0 && !empty($proposals->submit($c07, $id)['ok'])
                && $proposalReview->beginReview($id, self::EMPLOYEE)['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED
                && $proposalReview->approve($id, self::EMPLOYEE, 'ديمو')['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED
                && $proposalReview->materialize($id, self::EMPLOYEE, $rugProduct)['outcome'] === ProductProposalReviewService::OUTCOME_RECORDED;
            $ok ? $w[] = 'proposal-c07 — made into a draft offer' : $x[] = 'proposal-c07 — ' . json_encode($d);
        }

        if (!$this->presence()['maker-c07']) {
            $offer = (int) \Db::getInstance()->getValue('SELECT `id_ts_cooperative_product_offer` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
                 WHERE `id_ts_cooperative` = ' . $ids['DEMO-C07'] . ' AND `id_product` = ' . $rugProduct);
            $m = (new OfferMakerService())->declare($c07, ['id_offer' => (string) $offer, 'maker_partner' => (string) $ids['DEMO-C01'],
                'maker_locality' => 'أزيلال', 'production_type' => 'handmade', 'note' => ''], '', '', self::keyOf('maker-c07'));
            $ok = $m['status'] === OfferMakerService::OK && (new OfferMakerReviewService())->approve(self::EMPLOYEE, (int) $m['id'])['ok'];
            $ok ? $w[] = 'maker-c07 — DEMO-C01 recorded on the offer' : $x[] = 'maker-c07 — ' . $m['status'] . ' ' . implode(',', $m['errors'] ?? []);
        }

        /* 6 · the revendeur's selling link */
        if (!$there['link-c08']) {
            $l = (new \Twiza\Solidarity\Application\SellerLink\SellerLinkService())->create($c08);
            $l['ok'] ? $w[] = 'link-c08 — its selling link' : $x[] = 'link-c08 — ' . $l['reason'];
        }

        return ['written' => $w, 'refused' => $x];
    }

    /**
     * Which items are there — by their key, or their name for the two
     * tables without one.
     *
     * @return array<string, bool>
     */
    private function presence(): array
    {
        $db = \Db::getInstance();
        $byKey = static function (string $table, string $item) use ($db): bool {
            return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . $table . '`
                 WHERE `client_key` = \'' . pSQL(self::keyOf($item)) . '\'') > 0;
        };
        $proposal = static function (string $name) use ($db): bool {
            return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_product_proposal`
                 WHERE `proposed_name` = \'' . pSQL($name) . '\'') > 0;
        };
        $out = [];

        foreach (array_keys(self::files()) as $item) {
            $out[$item] = $byKey('ts_referral_submission', $item);
        }

        return $out + [
            'count-c06' => $byKey('ts_point_count', 'count-c06'),
            'restock-c06' => $byKey('ts_point_restock', 'restock-c06'),
            'restock-c05' => $byKey('ts_point_restock', 'restock-c05'),
            'hours-c06' => $byKey('ts_point_hours_request', 'hours-c06'),
            'proposal-tray' => $proposal('صينية نحاس منقوشة — فاس'),
            'proposal-teapot' => $proposal('إبريق شاي نحاسي مطروق — فاس'),
            'maker-c08' => $byKey('ts_offer_maker_declaration', 'maker-c08'),
            'call' => $this->callId() > 0,
            'answer-c03' => $byKey('ts_supply_call_answer', 'answer-c03'),
            'answer-c08' => $byKey('ts_supply_call_answer', 'answer-c08'),
            /* Recorded by an employee: no client key of the producer's — known by how it came. */
            'answer-c01-recorded' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_supply_call_answer` a
                 JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = a.`id_ts_cooperative`
                 WHERE c.`code` = \'DEMO-C01\' AND a.`received_via` IS NOT NULL') > 0,
            'advance-c03' => $byKey('ts_advance_request', 'advance-c03'),
            'workshop-c01' => $byKey('ts_partner_workplace_declaration', 'workshop-c01'),
            'floor-applied' => $byKey('ts_offer_floor_declaration', 'floor-applied'),
            'floor-refused' => $byKey('ts_offer_floor_declaration', 'floor-refused'),
            'floor-waiting' => $byKey('ts_offer_floor_declaration', 'floor-waiting'),
            'speciality-c03' => $byKey('ts_speciality_declaration', 'speciality-c03'),
            'proposal-c07' => $proposal('زربية أزيلال من شبكتنا (ديمو)'),
            'maker-c07' => $byKey('ts_offer_maker_declaration', 'maker-c07'),
            /* One link per partner: known by its partner, not a key. */
            'link-c08' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_seller_link` l
                 JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c ON c.`id_ts_cooperative` = l.`id_ts_cooperative`
                 WHERE c.`code` = \'DEMO-C08\'') > 0,
        ];
    }

    /** The demo call — or, `$answerable`, the latest one still open to answers today. */
    private function callId(bool $answerable = false): int
    {
        return (int) \Db::getInstance()->getValue('SELECT `id_ts_supply_call` FROM `' . _DB_PREFIX_ . 'ts_supply_call`
             WHERE `title` = \'' . pSQL(self::CALL_TITLE) . '\''
            . ($answerable ? ' AND `status` = \'open\' AND `closes_on` >= CURDATE()' : '') . '
             ORDER BY `id_ts_supply_call` ' . ($answerable ? 'DESC' : 'ASC'));
    }

    /**
     * The products to count or ask for: those wanted when the point has
     * them, else the first ones it has — the same quantities, in order.
     *
     * @param array<string, string> $wanted « id:attribute » => quantity
     *
     * @return array<string, string>
     */
    private function onShelf(int $idPoint, array $wanted): array
    {
        $balances = (new \Twiza\Solidarity\Application\Availability\AvailabilityService())->sellableTotals($idPoint);
        $known = array_keys(array_column((new \Twiza\Solidarity\Infrastructure\Persistence\PointSalesRepository())
            ->productsAt($idPoint, 1, $balances), 'physical', 'key'));
        $present = array_intersect_key($wanted, array_flip($known));

        if ($present !== []) {
            return $present;
        }

        $n = min(count($known), count($wanted));

        return $n === 0 ? [] : array_combine(array_slice($known, 0, $n), array_slice(array_values($wanted), 0, $n));
    }

    private function pointOf(int $idPartner): int
    {
        return (int) \Db::getInstance()->getValue('SELECT `id_ts_sales_point` FROM `' . _DB_PREFIX_ . 'ts_sales_point`
             WHERE `operator_partner_id` = ' . $idPartner . ' ORDER BY `id_ts_sales_point` ASC');
    }

    private function offerOf(int $idPartner, string $code): int
    {
        return (int) \Db::getInstance()->getValue('SELECT `id_ts_cooperative_product_offer` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
             WHERE `id_ts_cooperative` = ' . $idPartner . ' AND `code` = \'' . pSQL($code) . '\'');
    }

    /** @return array<string, int> code => id, for the demo partners that exist */
    private function ids(): array
    {
        $ids = [];

        foreach (self::PARTNERS as $code => $external) {
            $id = $this->repository->idByExternalLink(DemoSeedGuard::TOKEN, $external);

            if ($id > 0) {
                $ids[$code] = $id;
            }
        }

        return $ids;
    }

    /** The owner's sign-in of a demo partner, as the space would resolve it. */
    private function as(string $code, int $idPartner): CooperativeContext
    {
        foreach (AccountsStep::definitions() as $d) {
            if (($d['key'] ?? $d['cooperative']) !== $code) {
                continue;
            }

            $idCustomer = (int) \Db::getInstance()->getValue('SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'customer`
                 WHERE `email` = \'' . pSQL((string) $d['email']) . '\' AND `deleted` = 0');

            return $idCustomer > 0
                ? CooperativeContext::granted($idCustomer, $idPartner, (string) $d['role'])
                : CooperativeContext::denied('no_demo_account');
        }

        return CooperativeContext::denied('no_demo_account');
    }
}
