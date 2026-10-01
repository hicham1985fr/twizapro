<?php
/**
 * TWIZA Solidarity — demo: every shared function of the partner space, for
 * every role (ADR-300 … ADR-303).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EIGHT DEMO PARTNERS, SEVEN ROLES, ONE ROW OF EACH KIND WORTH SEEING.  │
 * │                                                                        │
 * │    DEMO-C01  unité de production   DEMO-C05  vendeur exposant          │
 * │    DEMO-C02  unité de production   DEMO-C06  exploitant                │
 * │    DEMO-C03  artisan               DEMO-C07  agrégateur                │
 * │    DEMO-C04  référenceur           DEMO-C08  revendeur                 │
 * │                                                                        │
 * │  DEMO-C09 (partenaire TWIZA) and DEMO-C10 (association), added on      │
 * │  2026-10-01 with a sign-in, are not seeded here: their space opens     │
 * │  empty, as a new partner's does.                                       │
 * │                                                                        │
 * │  Each gets a message and a report (some answered by TWIZA, one closed), │
 * │  a conflict-of-interest declaration, TWIZA's documents for its role    │
 * │  and its own contract; some propose bank details, approved, refused    │
 * │  or still waiting. Everything goes through the services a person uses, │
 * │  with their refusals — a demo that wrote the rows itself would show    │
 * │  rules it had just walked around.                                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE PARTNERS ARE SWITCHED ON HERE, and only here: the space opens only for
 * an active partner. They stay off the storefront because every public read
 * refuses the demo marker (PublicVisibility, test 991) — `active` means « may
 * work », the marker « never public ».
 *
 * WHAT IT DOES NOT SEED: a statement. A settlement period is a window of
 * time, and every window that holds the demo commission also holds a real
 * partner's sales, which a demo must not settle. The statements that exist
 * (C02, C05) and the commission waiting for its statement (C04, C06) show
 * that function.
 *
 * Nothing is sent: the news is read from these events, never pushed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Application\Messaging\PartnerMessagingService;
use Twiza\Solidarity\Application\PartnerSpace\PartnerDeclarationService;
use Twiza\Solidarity\Application\PartnerSpace\PartnerDocumentService;
use Twiza\Solidarity\Application\PartnerSpace\ProfileChangeReviewService;
use Twiza\Solidarity\Application\Profile\VendorProfileService;
use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Messaging\ThreadKind;
use Twiza\Solidarity\Domain\PartnerSpace\PartnerDocumentRules;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SharedSpaceStep implements DemoStep
{
    private const EMPLOYEE = 1;

    /** code => external id, as the two partner steps created them */
    private const PARTNERS = [
        'DEMO-C01' => 1, 'DEMO-C02' => 2, 'DEMO-C03' => 3, 'DEMO-C04' => 4,
        'DEMO-C05' => 5, 'DEMO-C06' => 6, 'DEMO-C07' => 7, 'DEMO-C08' => 8,
    ];

    /** @var CooperativeRepository */
    private $repository;

    public function __construct(?CooperativeRepository $repository = null)
    {
        $this->repository = $repository ?? new CooperativeRepository();
    }

    public function key(): string
    {
        return 'shared-space';
    }

    public function title(): string
    {
        return 'Every shared function of the partner space, for every role';
    }

    /**
     * What each partner says and is told. `by` names the sign-in that writes
     * (a key of AccountsStep::definitions()), `reply` is TWIZA's answer.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function scenario(): array
    {
        return [
            'DEMO-C01' => [
                'message' => ['subject' => 'موعد الشحنة القادمة', 'by' => 'DEMO-C01',
                    'body' => 'السلام عليكم، جهّزنا 12 زربية حنبل. متى يمكن أن يمرّ الناقل لاستلامها؟',
                    'reply' => 'وعليكم السلام. يمرّ الناقل يوم الثلاثاء صباحًا. جهّزوا بطاقة التسليم من فضلكم.'],
                'report' => ['type' => 'capacity_change', 'subject' => 'نقص في الصوف الخام هذا الشهر', 'by' => 'DEMO-C01-B',
                    'body' => 'المورّد المعتاد للصوف أخّر التسليم. نستطيع إنتاج نصف الكمية المعتادة حتى نهاية الشهر.'],
                'declaration' => [false, ''],
                'bank' => ['holder' => 'تعاونية أزيلال للنسيج', 'name' => 'البنك الشعبي', 'rib' => '190 450 0001234567890123 45', 'decision' => 'approve'],
            ],
            'DEMO-C02' => [
                'message' => ['subject' => 'سؤال عن الكشف الأخير', 'by' => 'DEMO-C02',
                    'body' => 'وصلنا جزء من مستحقات الكشف الأخير. متى يُدفع الباقي؟',
                    'reply' => 'يُدفع الباقي مع دفعة نهاية الشهر، وسيظهر في قسم «مستحقاتكم» فور تسجيله.'],
                'report' => ['type' => 'delay', 'subject' => 'تأخير في طلبية الأواني', 'by' => 'DEMO-C02',
                    'body' => 'الفرن معطّل منذ يومين. نتوقع تأخيرًا بأسبوع على الطلبية الجارية.',
                    'reply' => 'شكرًا على الإخبار المبكّر. سجّلنا التأخير ولا إجراء مطلوب منكم الآن.', 'close' => true],
                'declaration' => [false, ''],
            ],
            'DEMO-C03' => [
                'message' => ['subject' => 'صور المنتجات الجديدة', 'by' => 'DEMO-C03',
                    'body' => 'صوّرت ثلاث قطع جديدة. هل أرسلها هنا أم مع العيّنات؟'],
                'report' => ['type' => 'quality_issue', 'subject' => 'اختلاف في لون الصباغة', 'by' => 'DEMO-C03',
                    'body' => 'دفعة الصباغة الأخيرة أفتح من العيّنة المعتمدة. أفضّل أن تقرّروا قبل أن أكمل.'],
                'declaration' => [false, ''],
                'bank' => ['holder' => 'خديجة الشفشاوني', 'name' => 'Attijariwafa bank', 'rib' => '007 780 0009876543210987 65', 'decision' => 'reject',
                    'reason' => 'اسم صاحب الحساب لا يطابق شهادة الحساب المرفقة. أعيدوا الإرسال كما في الشهادة.'],
            ],
            'DEMO-C04' => [
                'report' => ['type' => 'other', 'subject' => 'منتج أحلته لم يُتَّصل به بعد', 'by' => 'DEMO-C04',
                    'body' => 'أحلت ورشة في تارودانت منذ أسبوعين ولم يتصل بها أحد. هل الملف كامل؟'],
                'declaration' => [false, ''],
                'bank' => ['holder' => 'يوسف أيت علي', 'name' => 'CIH Bank', 'rib' => '230 810 0004567890123456 78', 'decision' => 'pending'],
            ],
            'DEMO-C05' => [
                'message' => ['subject' => 'طلب ملصقات أسعار جديدة', 'by' => 'DEMO-C05-B',
                    'body' => 'نفدت ملصقات الأسعار في الرواق. هل ترسلون دفعة جديدة مع الشحنة؟',
                    'reply' => 'نعم، ستصلكم 200 ملصقة مع الشحنة القادمة.'],
            ],
            'DEMO-C06' => [
                'message' => ['subject' => 'ساعات العمل في رمضان', 'by' => 'DEMO-C06',
                    'body' => 'نقترح فتح الركن من الثامنة مساءً إلى منتصف الليل في رمضان. هل توافقون؟'],
                'report' => ['type' => 'restock_needed', 'subject' => 'رفّ الأواني شبه فارغ', 'by' => 'DEMO-C06',
                    'body' => 'بقيت ثلاث قطع فقط على رفّ الأواني. نحتاج تزويدًا قبل نهاية الأسبوع.',
                    'reply' => 'برمجنا طلب تزويد. يصلكم الخميس.'],
                'twiza' => ['subject' => 'زيارة تفقّد الركن', 'body' => 'نزور ركن الدار البيضاء يوم الإثنين القادم على الساعة العاشرة. هل يناسبكم الموعد؟'],
                'declaration' => [false, ''],
                'bank' => ['holder' => 'حمزة بناني', 'name' => 'BMCE Bank of Africa', 'rib' => '011 780 0001122334455667 89', 'decision' => 'approve'],
            ],
            'DEMO-C07' => [
                'message' => ['subject' => 'منتجة جديدة في الشبكة', 'by' => 'DEMO-C07',
                    'body' => 'انضمّت إلى شبكتنا حِرفية في ميدلت تنسج الزرابي. ما الوثائق المطلوبة لتسميتها منتِجةً؟',
                    'reply' => 'نحتاج اسمها الكامل ونسخة من بطاقة الحِرفي. أرسلوهما هنا.'],
                'report' => ['type' => 'stockout', 'subject' => 'منتِجة متوقفة مؤقتًا', 'by' => 'DEMO-C07',
                    'body' => 'إحدى المنتِجات في الشبكة متوقفة شهرًا لظرف عائلي. عروضها لن تتوفر خلال هذه المدة.'],
                'twiza' => ['subject' => 'تحديث قائمة المنتِجين', 'body' => 'نراجع قوائم المنتِجين لدى المُجمِّعين. أكّدوا من فضلكم أن القائمة المعروضة عندكم محيَّنة.'],
                'declaration' => [true, 'أحد أعضاء مكتب الشبكة قريب لمنتِجة ضمن الشبكة. لا يشارك في اختيار منتجاتها.'],
            ],
            'DEMO-C08' => [
                'message' => ['subject' => 'تسمية المنتِج على صفحة المنتج', 'by' => 'DEMO-C08',
                    'body' => 'نشتري من ورشتين في فاس. هل نكتب اسم كل ورشة على منتجاتها أم اسم متجرنا؟',
                    'reply' => 'اسم الورشة التي صنعت القطعة، دائمًا. متجركم يظهر بصفته معيد بيع.'],
                'report' => ['type' => 'production_difficulty', 'subject' => 'ورشة توقفت عن التوريد', 'by' => 'DEMO-C08',
                    'body' => 'إحدى الورشتين توقفت عن البيع لنا. سنبحث عن بديل ونسمّيه قبل أي عرض جديد.'],
                'declaration' => [false, ''],
            ],
        ];
    }

    /**
     * TWIZA's documents: one for everybody, one per role that has none yet,
     * and each partner's own contract.
     *
     * @return array<int, array<string, string>>
     */
    public static function documents(): array
    {
        $docs = [
            ['title' => 'ميثاق شركاء تويزا (ديمو)', 'category' => 'charter', 'audience' => PartnerDocumentRules::AUDIENCE_ALL,
             'file' => 'charte-partenaires-demo.pdf', 'pdf' => 'TWIZA - Charte des partenaires (demo)',
             'lines' => 'Document de demonstration.|1. Dire vrai sur ce que l on fabrique et sur qui le fabrique.|2. Respecter les delais annonces, ou prevenir.|3. Aucun message ne quitte TWIZA sans votre accord.'],
            ['title' => 'دليل الجودة للوحدات الإنتاجية (ديمو)', 'category' => 'procedure', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::PRODUCTION_UNIT,
             'file' => 'qualite-unites-demo.pdf', 'pdf' => 'TWIZA - Qualite des unites de production (demo)',
             'lines' => 'Document de demonstration.|Echantillon approuve, lot conforme, etiquette lisible.'],
            ['title' => 'دليل الحِرفي: التصوير والتغليف (ديمو)', 'category' => 'training', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::ARTISAN,
             'file' => 'guide-artisan-demo.pdf', 'pdf' => 'TWIZA - Guide de l artisan (demo)',
             'lines' => 'Document de demonstration.|Photographier a la lumiere du jour, emballer sans plastique.'],
            ['title' => 'التزامات المُجمِّع: تسمية المنتِج (ديمو)', 'category' => 'procedure', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::AGGREGATOR,
             'file' => 'agregateur-producteur-demo.pdf', 'pdf' => 'TWIZA - Engagements de l agregateur (demo)',
             'lines' => 'Document de demonstration.|Confirmer l identite du producteur retenu.|Ne jamais substituer un producteur sans validation.'],
            ['title' => 'ميثاق معيد البيع: الإفصاح عن المنتِج (ديمو)', 'category' => 'charter', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::RESELLER,
             'file' => 'revendeur-divulgation-demo.pdf', 'pdf' => 'TWIZA - Charte du revendeur (demo)',
             'lines' => 'Document de demonstration.|Un revendeur ne se presente jamais comme le fabricant.'],
            ['title' => 'إجراءات عرض المنتجات في الرواق (ديمو)', 'category' => 'procedure', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::EXHIBITOR,
             'file' => 'exposant-procedures-demo.pdf', 'pdf' => 'TWIZA - Procedures du vendeur exposant (demo)',
             'lines' => 'Document de demonstration.|Etiquetage, inventaire mensuel, retour des invendus.'],
            ['title' => 'دليل تشغيل ركن تويزا (ديمو)', 'category' => 'procedure', 'audience' => PartnerDocumentRules::AUDIENCE_KIND, 'kind' => PartnerKind::OPERATOR,
             'file' => 'exploitant-guide-demo.pdf', 'pdf' => 'TWIZA - Guide d exploitation du Corner (demo)',
             'lines' => 'Document de demonstration.|Ouverture, caisse, cloture, remise des encaissements.'],
        ];

        foreach (['DEMO-C01', 'DEMO-C02', 'DEMO-C03', 'DEMO-C04', 'DEMO-C06', 'DEMO-C07', 'DEMO-C08'] as $code) {
            $docs[] = ['title' => 'عقد الشراكة — ' . $code . ' (ديمو)', 'category' => 'contract',
                'audience' => PartnerDocumentRules::AUDIENCE_PARTNER, 'partner' => $code,
                'file' => 'contrat-' . strtolower($code) . '.pdf', 'pdf' => 'TWIZA - Contrat de partenariat ' . $code . ' (demo)',
                'lines' => 'Document de demonstration.|Partenaire : ' . $code . '|Ce contrat n a aucune valeur juridique.'];
        }

        return $docs;
    }

    public function existing(): array
    {
        $db = \Db::getInstance();
        $ids = $this->ids();
        $in = $ids === [] ? '0' : implode(',', $ids);

        return [
            'partners' => $ids,
            'inactive' => array_keys(array_filter($ids, function (int $id) use ($db): bool {
                return (int) $db->getValue('SELECT `active` FROM `' . _DB_PREFIX_ . 'ts_cooperative`
                     WHERE `id_ts_cooperative` = ' . $id) !== 1;
            })),
            'threads' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_partner_thread`
                 WHERE `id_ts_cooperative` IN (' . $in . ')'),
            'declarations' => (int) $db->getValue('SELECT COUNT(DISTINCT `id_ts_cooperative`) FROM `' . _DB_PREFIX_ . 'ts_partner_declaration`
                 WHERE `id_ts_cooperative` IN (' . $in . ')'),
            'bank_changes' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_profile_change`
                 WHERE `id_ts_cooperative` IN (' . $in . ') AND `field` LIKE \'bank\\_%\''),
            'documents' => count($this->missingDocuments()) . ' missing of ' . count(self::documents()),
            'statements' => (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_settlement_statement`
                 WHERE `id_ts_cooperative_snapshot` IN (' . $in . ')'),
        ];
    }

    public function plan(): array
    {
        $ids = $this->ids();
        $plan = [];

        foreach (array_keys(self::PARTNERS) as $code) {
            if (!isset($ids[$code])) {
                $plan[] = $code . ' — not created yet; run accounts and partner-roles first';
            }
        }

        foreach ($this->existing()['inactive'] as $code) {
            $plan[] = $code . ' — switch on, so its space opens (it stays off the storefront)';
        }

        foreach (self::scenario() as $code => $s) {
            if (!isset($ids[$code])) {
                continue;
            }

            foreach ([ThreadKind::MESSAGE => 'message', ThreadKind::REPORT => 'report'] as $kind => $key) {
                if (isset($s[$key]) && !$this->hasThread($ids[$code], $kind, null)) {
                    $plan[] = $code . ' — ' . $key . ' « ' . $s[$key]['subject'] . ' »';
                }
            }

            if (isset($s['twiza']) && !$this->hasThread($ids[$code], ThreadKind::MESSAGE, $s['twiza']['subject'])) {
                $plan[] = $code . ' — TWIZA writes « ' . $s['twiza']['subject'] . ' »';
            }

            if (isset($s['declaration']) && !$this->hasDeclaration($ids[$code])) {
                $plan[] = $code . ' — declare ' . ($s['declaration'][0] ? 'a conflict of interest' : 'no conflict of interest');
            }

            if (isset($s['bank']) && !$this->hasBankChange($ids[$code])) {
                $plan[] = $code . ' — propose bank details, then ' . $s['bank']['decision'];
            }
        }

        foreach ($this->missingDocuments() as $doc) {
            $plan[] = 'publish « ' . $doc['title'] . ' »';
        }

        return $plan;
    }

    public function apply(): array
    {
        $written = [];
        $refused = [];
        $ids = $this->ids();
        $db = \Db::getInstance();

        /* 1 · switched on — only a row that carries the marker. */
        foreach ($this->existing()['inactive'] as $code) {
            $ok = $db->update('ts_cooperative', ['active' => 1, 'updated_at' => date('Y-m-d H:i:s')],
                '`id_ts_cooperative` = ' . (int) $ids[$code]
                . ' AND `external_source` = \'' . DemoSeedGuard::TOKEN . '\'') && $db->Affected_Rows() === 1;
            $ok ? $written[] = $code . ' switched on' : $refused[] = $code . ' could not be switched on';
        }

        $messaging = new PartnerMessagingService();
        $declarations = new PartnerDeclarationService();
        $profiles = new VendorProfileService();
        $review = new ProfileChangeReviewService();

        foreach (self::scenario() as $code => $s) {
            if (!isset($ids[$code])) {
                continue;
            }

            $idPartner = $ids[$code];

            /* 2 · the conversations, opened by the partner as it would */
            foreach ([ThreadKind::MESSAGE => 'message', ThreadKind::REPORT => 'report'] as $kind => $key) {
                if (!isset($s[$key]) || $this->hasThread($idPartner, $kind, null)) {
                    continue;
                }

                $t = $s[$key];
                $context = $this->contextFor((string) $t['by'], $idPartner);
                $opened = $messaging->open($context, $kind, (string) ($t['type'] ?? ''), $t['subject'], $t['body'], 0,
                    sha1(DemoSeedGuard::TOKEN . '|' . $code . '|' . $key));

                if ($opened['status'] !== PartnerMessagingService::OK) {
                    $refused[] = $code . ' ' . $key . ' — ' . $opened['status'] . ' ' . $opened['reason'];
                    continue;
                }

                $written[] = $code . ' ' . $key . ' opened, thread ' . $opened['id'];

                if (isset($t['reply'])) {
                    $r = $messaging->replyAsTwiza(self::EMPLOYEE, (int) $opened['id'], $t['reply']);
                    $r['status'] === PartnerMessagingService::OK ? $written[] = '  TWIZA answered'
                        : $refused[] = $code . ' ' . $key . ' reply — ' . $r['status'];
                }

                if (!empty($t['close'])) {
                    $c = $messaging->close(self::EMPLOYEE, (int) $opened['id']);
                    $c['status'] === PartnerMessagingService::OK ? $written[] = '  and closed it'
                        : $refused[] = $code . ' ' . $key . ' close — ' . $c['status'];
                }
            }

            /* 3 · a conversation TWIZA starts */
            if (isset($s['twiza']) && !$this->hasThread($idPartner, ThreadKind::MESSAGE, $s['twiza']['subject'])) {
                $o = $messaging->openToPartner(self::EMPLOYEE, $idPartner, $s['twiza']['subject'], $s['twiza']['body']);
                $o['status'] === PartnerMessagingService::OK ? $written[] = $code . ' TWIZA wrote, thread ' . $o['id']
                    : $refused[] = $code . ' TWIZA message — ' . $o['status'];
            }

            /* 4 · the declaration, by the owner */
            if (isset($s['declaration']) && !$this->hasDeclaration($idPartner)) {
                $d = $declarations->declare($this->contextFor($code, $idPartner),
                    (bool) $s['declaration'][0], (string) $s['declaration'][1]);
                $d['ok'] ? $written[] = $code . ' declaration recorded' : $refused[] = $code . ' declaration — ' . $d['reason'];
            }

            /* 5 · bank details proposed by the owner, then TWIZA's decision */
            if (isset($s['bank']) && !$this->hasBankChange($idPartner)) {
                $b = $s['bank'];
                $u = $profiles->update($this->contextFor($code, $idPartner), 3,
                    ['bank_holder' => $b['holder'], 'bank_name' => $b['name'], 'bank_rib' => $b['rib']]);

                if (empty($u['ok']) || !empty($u['refused'])) {
                    $refused[] = $code . ' bank details — ' . ($u['reason'] ?? '') . ' ' . implode(',', (array) ($u['refused'] ?? []));
                    continue;
                }

                $written[] = $code . ' bank details proposed';

                foreach ($this->pendingBankChanges($idPartner) as $idChange) {
                    if ($b['decision'] === 'approve') {
                        $review->approve(self::EMPLOYEE, $idChange) ? $written[] = '  change ' . $idChange . ' approved'
                            : $refused[] = $code . ' change ' . $idChange . ' not approved';
                    } elseif ($b['decision'] === 'reject') {
                        $review->reject(self::EMPLOYEE, $idChange, (string) $b['reason']) ? $written[] = '  change ' . $idChange . ' refused'
                            : $refused[] = $code . ' change ' . $idChange . ' not refused';
                    }
                }
            }
        }

        /* 6 · TWIZA's documents */
        $publisher = new PartnerDocumentService();

        foreach ($this->missingDocuments() as $doc) {
            $file = tempnam(sys_get_temp_dir(), 'twzdoc');
            file_put_contents($file, self::pdf($doc['pdf'], explode('|', $doc['lines'])));
            $p = $publisher->publish(self::EMPLOYEE, [
                'title' => $doc['title'], 'description' => 'وثيقة تجريبية.', 'category' => $doc['category'],
                'audience' => $doc['audience'], 'audience_kind' => $doc['kind'] ?? '',
                'id_ts_cooperative' => isset($doc['partner']) ? (int) ($ids[$doc['partner']] ?? 0) : 0,
            ], $file, $doc['file']);
            @unlink($file);
            $p['ok'] ? $written[] = 'published « ' . $doc['title'] . ' », document ' . $p['id']
                : $refused[] = '« ' . $doc['title'] . ' » — ' . $p['reason'];
        }

        return ['written' => $written, 'refused' => $refused];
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

    /** A granted context for one demo sign-in, as the space would resolve it. */
    private function contextFor(string $accountKey, int $idPartner): CooperativeContext
    {
        foreach (AccountsStep::definitions() as $d) {
            if (($d['key'] ?? $d['cooperative']) !== $accountKey) {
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

    private function hasThread(int $idPartner, string $kind, ?string $subject): bool
    {
        return (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_partner_thread`
             WHERE `id_ts_cooperative` = ' . $idPartner . ' AND `thread_kind` = \'' . pSQL($kind) . '\''
            . ($subject === null ? '' : ' AND `subject` = \'' . pSQL($subject) . '\'')) > 0;
    }

    private function hasDeclaration(int $idPartner): bool
    {
        return (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_partner_declaration`
             WHERE `id_ts_cooperative` = ' . $idPartner) > 0;
    }

    private function hasBankChange(int $idPartner): bool
    {
        return (int) \Db::getInstance()->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_profile_change`
             WHERE `id_ts_cooperative` = ' . $idPartner . ' AND `field` LIKE \'bank\\_%\'') > 0;
    }

    /** @return int[] */
    private function pendingBankChanges(int $idPartner): array
    {
        return array_map('intval', array_column((array) \Db::getInstance()->executeS(
            'SELECT `id_ts_cooperative_profile_change` FROM `' . _DB_PREFIX_ . 'ts_cooperative_profile_change`
              WHERE `id_ts_cooperative` = ' . $idPartner . ' AND `field` LIKE \'bank\\_%\' AND `status` = \'pending\''),
            'id_ts_cooperative_profile_change'));
    }

    /** @return array<int, array<string, string>> */
    private function missingDocuments(): array
    {
        $db = \Db::getInstance();

        return array_values(array_filter(self::documents(), static function (array $doc) use ($db): bool {
            return (int) $db->getValue('SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_partner_document`
                 WHERE `title` = \'' . pSQL($doc['title']) . '\'') === 0;
        }));
    }

    /** A one-page PDF in Helvetica: enough for the type check and a download. */
    public static function pdf(string $title, array $lines): string
    {
        $esc = static function (string $s): string {
            return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        };
        $text = 'BT /F1 16 Tf 60 780 Td (' . $esc($title) . ') Tj ET';
        $y = 750;

        foreach ($lines as $line) {
            $text .= ' BT /F1 11 Tf 60 ' . $y . ' Td (' . $esc($line) . ') Tj ET';
            $y -= 18;
        }

        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            "<< /Length " . strlen($text) . " >>\nstream\n" . $text . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>'];
        $out = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $i => $object) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = strlen($out);
        $out .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $out .= sprintf("%010d 00000 n \n", $offset);
        }

        return $out . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
    }
}
