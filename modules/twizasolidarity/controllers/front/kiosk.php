<?php
/**
 * TWIZA Solidarity — the machine standing in the showroom.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A VISITOR BUILDS THEIR OWN LIST. IT IS NOT A RESERVATION, AND THE     │
 * │  SCREEN SAYS SO.                                                        │
 * │                                                                        │
 * │  The kiosk shows one showroom's shelf, lets a visitor put articles     │
 * │  together, and ends by handing them a short code to take to the        │
 * │  counter. It holds no stock back: two visitors may put the last        │
 * │  bracelet in two lists, and the one who reaches the counter first      │
 * │  gets it.                                                              │
 * │                                                                        │
 * │  That is a real limitation and it is stated rather than hidden.        │
 * │  Reserving on a machine a visitor can walk away from would hold stock  │
 * │  for fifteen minutes on every abandoned list, and — worse — would be   │
 * │  a promise nothing at the counter can yet honour.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY THE DEVICE IS IN THE URL
 *
 * A kiosk is configured once: the machine is pointed at
 * `/module/twizasolidarity/kiosk?device=KD-…` and left there. The key is not a
 * secret — it is printed in the back office and on the machine — so it is not
 * treated as one. What it does is bind the page to ONE showroom, and the
 * registry refuses a machine that is not in service at the point it names.
 *
 * WHY NO ACCOUNT
 *
 * `$auth = false`, deliberately. A visitor in a shop does not sign in to look
 * at a shelf, and a kiosk that asked would be a kiosk nobody touches.
 *
 * @license Proprietary
 */

use Twiza\Solidarity\Application\Cart\CartPlanService;
use Twiza\Solidarity\Domain\Cart\CartContextStatus;
use Twiza\Solidarity\Domain\Cart\FulfillmentMode;
use Twiza\Solidarity\Domain\Cart\FulfillmentPolicy;
use Twiza\Solidarity\Domain\Cart\SalesChannel;
use Twiza\Solidarity\Infrastructure\Persistence\CartContextRepository;
use Twiza\Solidarity\Infrastructure\Persistence\KioskDeviceRepository;
use Twiza\Solidarity\Infrastructure\Persistence\PosRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityKioskModuleFrontController extends ModuleFrontController
{
    /**
     * The largest quantity the kiosk offers in one tap.
     *
     * Not a stock rule — the shelf may hold thirty — but a screen rule: a
     * drop-down of thirty is not a kindness. Beyond this the visitor talks to
     * the counter, which is the right place for that conversation.
     */
    private const MAX_PER_LINE = 10;

    /** A visitor in a shop does not sign in to look at a shelf. */
    public $auth = false;

    /** No column, no cart block, no footer clutter: the machine shows one thing. */
    public $display_column_left = false;
    public $display_column_right = false;

    /** @var KioskDeviceRepository */
    private $devices;

    /** @var PosRepository */
    private $pos;

    /** @var CartPlanService */
    private $plans;

    /** @var array<string, mixed>|null the machine this page is bound to */
    private $device;

    public function __construct()
    {
        parent::__construct();

        $this->devices = new KioskDeviceRepository();
        $this->pos = new PosRepository();
        $this->plans = new CartPlanService();
    }

    /**
     * Resolve the machine before anything else happens.
     *
     * `postProcess()` runs before `initContent()`, and a basket action must not
     * be accepted for a machine that is out of service — so the resolution
     * happens here and both paths read the result.
     */
    public function postProcess()
    {
        $this->device = $this->resolveDevice();

        if ($this->device === null) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (Tools::isSubmit('ts_kiosk_add')) {
            $this->addToList();
        } elseif (Tools::isSubmit('ts_kiosk_clear')) {
            $this->clearList();
        } elseif (Tools::isSubmit('ts_kiosk_submit')) {
            $this->submitList();
        }
    }

    public function initContent()
    {
        parent::initContent();

        if ($this->device === null) {
            $this->context->smarty->assign([
                'ts_kiosk_ready' => false,
                'ts_kiosk_problem' => $this->deviceProblem(),
            ]);
            $this->setTemplate('module:twizasolidarity/views/templates/front/kiosk.tpl');

            return;
        }

        $idPoint = (int) $this->device['id_ts_sales_point'];
        $idLang = (int) $this->context->language->id;
        $search = trim((string) Tools::getValue('q', ''));

        $shelf = $this->shelf($idPoint, $idLang);
        /* Filtered ONCE. Written twice, the count and the grid are two passes
           over the same question and can only ever agree by luck — the same
           slip the counter screen made and a test caught there. */
        $matching = $this->filter($shelf, $search);

        $this->context->smarty->assign([
            'ts_kiosk_ready' => true,
            'ts_kiosk_device' => $this->device,
            'ts_kiosk_point' => $this->pointName($idPoint, $idLang),
            'ts_kiosk_groups' => $this->group($matching),
            'ts_kiosk_matches' => count($matching),
            'ts_kiosk_total' => count($shelf),
            'ts_kiosk_search' => $search,
            /* ── THE SECOND HALF OF A SHOWROOM ──
               What the region's cooperatives make and this shelf does not
               hold. Not orderable here, and the screen says why: the module
               implements `immediate_only`, so anything not in the room cannot
               be promised. It is shown because showing it is what a معرض is
               for. */
            'ts_kiosk_region' => $this->regionCatalogue($idPoint, $idLang, $shelf),
            'ts_kiosk_list' => $this->currentList(),
            'ts_kiosk_reference' => $this->context->cookie->__get('ts_kiosk_reference') ?: '',
            'ts_kiosk_action' => $this->context->link->getModuleLink(
                'twizasolidarity', 'kiosk', ['device' => (string) $this->device['device_key']]),
        ]);

        $this->setTemplate('module:twizasolidarity/views/templates/front/kiosk.tpl');
    }

    public function setMedia()
    {
        parent::setMedia();

        $this->registerStylesheet(
            'twizasolidarity-kiosk',
            'modules/twizasolidarity/views/css/kiosk.css',
            ['media' => 'all', 'priority' => 200]
        );
    }

    /* ═══════════════════════════ The machine ═══════════════════════════ */

    /**
     * The machine this page belongs to, or null.
     *
     * The key arrives in the URL once, when the machine is configured, and is
     * then kept in the visitor's cookie so that every link and form on the page
     * does not have to carry it. A key in the URL always wins: re-pointing a
     * machine must take effect immediately, not after somebody clears a cookie.
     *
     * @return array<string, mixed>|null
     */
    private function resolveDevice(): ?array
    {
        $key = trim((string) Tools::getValue('device', ''));

        if ($key === '') {
            $key = trim((string) $this->context->cookie->__get('ts_kiosk_device'));
        }

        if ($key === '') {
            return null;
        }

        $device = $this->devices->find($key);

        /* The SAME question `CartPlanService` asks before quoting: registered,
           in service, and standing at the point it names. Asking it here too
           means the page refuses rather than showing a shelf it cannot sell
           from. */
        if ($device === null
            || !$this->devices->maySell($key, (int) $device['id_ts_sales_point'])
        ) {
            /* A bad key is not remembered. Otherwise a machine pointed at a
               retired device would keep failing after the key was fixed. */
            $this->context->cookie->__unset('ts_kiosk_device');

            return null;
        }

        $this->context->cookie->__set('ts_kiosk_device', $key);
        $this->context->cookie->write();

        return $device;
    }

    /**
     * Why this page has no machine, in the words of the job it implies.
     *
     * Shown on the screen because the person who reads it is standing in front
     * of the machine — usually the showroom manager, not a visitor.
     */
    private function deviceProblem(): string
    {
        $key = trim((string) Tools::getValue('device', ''));

        if ($key === '') {
            return $this->module->tShop('This screen is not configured. Point it at a kiosk address that names its device.');
        }

        $device = $this->devices->find($key);

        if ($device === null) {
            return $this->module->tShop('No kiosk is registered under that key.');
        }

        /* ── ASK WHY, DO NOT ASSUME ──
           This used to return « registered but not in service » for every
           remaining case. The registry separates FOUR refusals on purpose —
           its own comment says they are « four different jobs for whoever is
           standing in front of the dark screen » — and collapsing them back
           into one sends that person to fix the wrong thing. A kiosk placed
           in no showroom at all is an integrity ERROR the module already
           counts (`kiosk_device_without_sales_point`), and it was being
           reported here as a machine somebody forgot to switch on. */
        $refusal = $this->devices->refusalFor($key, (int) $device['id_ts_sales_point']);

        if ($refusal === KioskDeviceRepository::REFUSAL_NO_POINT) {
            return $this->module->tShop('This kiosk is not placed in any showroom. A member of staff must attach it to one.');
        }

        if ($refusal === KioskDeviceRepository::REFUSAL_OTHER_POINT) {
            return $this->module->tShop('This kiosk belongs to a different showroom from the one it is asking about.');
        }

        if ($refusal === KioskDeviceRepository::REFUSAL_NOT_IN_SERVICE) {
            return $this->module->tShop('That kiosk is registered but not in service.');
        }

        /* A refusal nobody has written a sentence for. Saying « not in
           service » here would be the same guess this method was built
           to stop making, so it says what it knows and no more. */
        return $this->module->tShop('This kiosk cannot serve this screen.');
    }

    /* ═══════════════════════════ The list ═══════════════════════════ */

    /**
     * Put one article on the visitor's list.
     *
     * The first article opens the context; the rest are added to it. Which of
     * the two happens is decided by whether a live token is already held —
     * never by the request, which cannot be trusted to know.
     */
    private function addToList(): void
    {
        $idProduct = (int) Tools::getValue('id_product');
        $idAttribute = (int) Tools::getValue('id_product_attribute');
        $quantity = max(1, (int) Tools::getValue('quantity', 1));
        $token = (string) $this->context->cookie->__get('ts_kiosk_token');

        if ($token !== '' && $this->contextFor($token) !== null) {
            $result = $this->plans->addLine($token, [
                'id_product' => $idProduct,
                'id_product_attribute' => $idAttribute,
                'quantity' => $quantity,
            ]);
        } else {
            $result = $this->plans->quote([
                'id_product' => $idProduct,
                'id_product_attribute' => $idAttribute,
                'quantity' => $quantity,
                'sales_channel' => SalesChannel::KIOSK,
                'fulfillment_mode' => FulfillmentMode::IMMEDIATE_IN_STORE,
                'fulfillment_policy' => FulfillmentPolicy::IMMEDIATE_ONLY,
                'kiosk_device_id' => (string) $this->device['device_key'],
                'pickup_sales_point_id' => (int) $this->device['id_ts_sales_point'],
                'origin_sales_point_id' => (int) $this->device['id_ts_sales_point'],
            ]);

            if (!empty($result['token'])) {
                $this->context->cookie->__set('ts_kiosk_token', (string) $result['token']);
                $this->context->cookie->write();
            }
        }

        if (empty($result['accepted'])) {
            $this->errors[] = $this->module->tShop((string) ($result['message'] ?? 'That could not be added.'));

            return;
        }

        $this->success[] = $this->module->tShop('Added to your list.');
    }

    /** Start again. The old context is cancelled, never left to rot. */
    private function clearList(): void
    {
        $token = (string) $this->context->cookie->__get('ts_kiosk_token');
        $context = $token === '' ? null : $this->contextFor($token);

        if ($context !== null) {
            (new CartContextRepository())->transition(
                (int) $context['id_ts_cart_context'],
                (string) $context['context_status'],
                CartContextStatus::CANCELLED
            );
        }

        $this->context->cookie->__unset('ts_kiosk_token');
        $this->context->cookie->__unset('ts_kiosk_reference');
        $this->context->cookie->write();
    }

    /**
     * Hand the visitor a code to carry to the counter.
     *
     * The context moves to SUBMITTED — the customer has finished choosing —
     * and NOTHING is reserved. The screen says so in as many words: this is a
     * list, and the goods are still on the shelf for anyone else.
     */
    private function submitList(): void
    {
        $token = (string) $this->context->cookie->__get('ts_kiosk_token');
        $context = $token === '' ? null : $this->contextFor($token);

        if ($context === null) {
            $this->errors[] = $this->module->tShop('Your list is empty.');

            return;
        }

        $moved = (new CartContextRepository())->transition(
            (int) $context['id_ts_cart_context'],
            CartContextStatus::QUOTED,
            CartContextStatus::SUBMITTED
        );

        if (!$moved) {
            $this->errors[] = $this->module->tShop('Your list could not be finished. Ask at the counter.');

            return;
        }

        /* The context id, padded — short enough to read out loud across a
           counter and unambiguous, because it IS the row the cashier opens. */
        $this->context->cookie->__set('ts_kiosk_reference',
            'K-' . str_pad((string) (int) $context['id_ts_cart_context'], 5, '0', STR_PAD_LEFT));
        $this->context->cookie->__unset('ts_kiosk_token');
        $this->context->cookie->write();
    }

    /**
     * The visitor's list as it stands.
     *
     * @return array<string, mixed>
     */
    private function currentList(): array
    {
        $token = (string) $this->context->cookie->__get('ts_kiosk_token');
        $context = $token === '' ? null : $this->contextFor($token);

        if ($context === null) {
            return ['lines' => [], 'count' => 0, 'units' => 0];
        }

        $contexts = new CartContextRepository();
        $plans = $contexts->plansFor((int) $context['id_ts_cart_context']);
        $labels = $this->pos->labels(array_map(static function (array $plan): array {
            return [
                'id_product' => (int) $plan['id_product'],
                'id_product_attribute' => (int) $plan['id_product_attribute'],
            ];
        }, $plans), (int) $this->context->language->id);

        $lines = [];
        $units = 0;

        foreach ($plans as $plan) {
            $key = (int) $plan['id_product'] . ':' . (int) $plan['id_product_attribute'];
            $lines[] = [
                'name' => $labels[$key]['name'] ?? ('#' . (int) $plan['id_product']),
                'combination' => $labels[$key]['combination'] ?? '',
                'quantity' => (int) $plan['requested_quantity'],
            ];
            $units += (int) $plan['requested_quantity'];
        }

        return ['lines' => $lines, 'count' => count($lines), 'units' => $units];
    }

    /**
     * The context behind a token, only while it is still open.
     *
     * @return array<string, mixed>|null
     */
    private function contextFor(string $token): ?array
    {
        $context = $this->contextRepository()->findByTokenHash(
            \Twiza\Solidarity\Domain\Cart\PlanToken::hash($token));

        if ($context === null
            || (string) $context['context_status'] !== CartContextStatus::QUOTED
        ) {
            return null;
        }

        return $context;
    }

    private function contextRepository(): CartContextRepository
    {
        return new CartContextRepository();
    }

    /* ═══════════════════════════ The shelf ═══════════════════════════ */

    /**
     * What the region makes, grouped by the cooperative that makes it.
     *
     * Grouped by MAKER rather than by category, unlike the shelf. The shelf
     * answers « what can I take home »; this answers « who is around here and
     * what do they do », and a visitor reading it is reading names.
     *
     * @param array<int, array<string, mixed>> $shelf
     *
     * @return array<int, array<string, mixed>>
     */
    private function regionCatalogue(int $idSalesPoint, int $idLang, array $shelf): array
    {
        $onShelf = array_map(static function (array $line): int {
            return (int) $line['id_product'];
        }, $shelf);

        $rows = $this->pos->regionCatalogue($idSalesPoint, $idLang, $onShelf);
        $byMaker = [];

        foreach ($rows as $row) {
            $id = (int) $row['id_ts_cooperative'];

            if (!isset($byMaker[$id])) {
                $byMaker[$id] = [
                    'id' => $id,
                    'name' => (string) $row['legal_name'],
                    'kind' => (string) $row['partner_kind'],
                    'products' => [],
                ];
            }

            $byMaker[$id]['products'][] = [
                'id_product' => (int) $row['id_product'],
                'name' => (string) ($row['product_name'] ?? ('#' . (int) $row['id_product'])),
                'image' => $this->imageUrl((int) $row['id_product']),
            ];
        }

        /* The maker with the most to show first — a visitor scanning a wall
           should meet a full stand before an empty one. */
        uasort($byMaker, static function (array $a, array $b): int {
            return count($b['products']) <=> count($a['products']);
        });

        return array_values($byMaker);
    }
    /**
     * What this showroom can sell right now, with its groups and its makers.
     *
     * The SAME availability service the counter reads, so a visitor and a
     * cashier standing a metre apart never see two different numbers.
     *
     * @return array<int, array<string, mixed>>
     */
    private function shelf(int $idSalesPoint, int $idLang): array
    {
        $totals = (new \Twiza\Solidarity\Application\Availability\AvailabilityService())
            ->sellableTotals($idSalesPoint);
        $pairs = [];

        foreach ($totals as $row) {
            if ((int) $row['sellable'] < 1) {
                continue;
            }

            $pairs[] = [
                'id_product' => (int) $row['id_product'],
                'id_product_attribute' => (int) $row['id_product_attribute'],
            ];
        }

        $labels = $this->pos->labels($pairs, $idLang);
        $groups = $this->pos->groupsFor(array_column($pairs, 'id_product'), $idLang);
        $suppliers = $this->pos->suppliersFor($idSalesPoint);
        $unfiled = $this->module->tShop('Other');
        $shelf = [];

        foreach ($pairs as $pair) {
            $key = $pair['id_product'] . ':' . $pair['id_product_attribute'];
            $label = $labels[$key] ?? null;

            /* A product switched off in the catalogue is not offered at all
               here — unlike the counter, which shows it greyed so a cashier
               understands why they cannot sell it. A visitor has no such
               question to answer. */
            if ($label === null || (int) $label['active'] !== 1) {
                continue;
            }

            $group = $groups[$pair['id_product']] ?? ['id' => 0, 'name' => $unfiled];

            $shelf[] = [
                'id_product' => $pair['id_product'],
                'id_product_attribute' => $pair['id_product_attribute'],
                'name' => $label['name'],
                'combination' => $label['combination'],
                'group_id' => (int) $group['id'],
                'group_name' => trim((string) $group['name']) === '' ? $unfiled : (string) $group['name'],
                'suppliers' => $suppliers[$key] ?? [],
                'sellable' => (int) $totals[$key]['sellable'],
                /* The choices a visitor is offered, computed here rather
                   than looped in the template: a drop-down of thirty is
                   not a kindness, and Smarty has no business knowing the
                   rule. Ten is what a person carries out of a showroom;
                   more than that is a conversation with the counter. */
                'choices' => range(1, min((int) $totals[$key]['sellable'], self::MAX_PER_LINE)),
                'image' => $this->imageUrl($pair['id_product']),
            ];
        }

        usort($shelf, static function (array $a, array $b): int {
            return strcasecmp((string) $a['name'], (string) $b['name']);
        });

        return $shelf;
    }

    /**
     * The product's own picture, at the size a touch screen shows it.
     *
     * A kiosk is the one surface in this module where a photograph matters
     * more than a number: a visitor recognises the object, not its id.
     */
    private function imageUrl(int $idProduct): string
    {
        $cover = Product::getCover($idProduct);

        if (!is_array($cover) || empty($cover['id_image'])) {
            return '';
        }

        /* ── THE REWRITE IS READ, NOT A PRODUCT INSTANTIATED ──
           `new Product()` is the handle you would WRITE a catalogue row
           through, and this module writes none: the boundary check
           `proposal_module_writes_catalogue` reported this line the
           first time the kiosk ran, and it was right to. One column is
           wanted; one column is read. */
        $rewrite = (string) Db::getInstance()->getValue(
            'SELECT `link_rewrite` FROM `' . _DB_PREFIX_ . 'product_lang`
              WHERE `id_product` = ' . (int) $idProduct . '
                AND `id_lang` = ' . (int) $this->context->language->id
        );

        if ($rewrite === '') {
            return '';
        }

        return (string) $this->context->link->getImageLink(
            $rewrite, (int) $cover['id_image'], 'home_default');
    }

    /** @param array<int, array<string, mixed>> $shelf */
    private function filter(array $shelf, string $search): array
    {
        if ($search === '') {
            return $shelf;
        }

        $needle = $this->fold($search);

        return array_values(array_filter($shelf, function (array $line) use ($needle): bool {
            return strpos($this->fold(implode(' ', [
                (string) $line['name'],
                (string) $line['combination'],
                (string) $line['group_name'],
                implode(' ', (array) $line['suppliers']),
            ])), $needle) !== false;
        }));
    }

    /** Lower-cased and stripped of the accents a visitor will not type. */
    private function fold(string $value): string
    {
        $folded = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);

        if (is_string($folded) && $folded !== '') {
            $value = $folded;
        }

        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * @param array<int, array<string, mixed>> $shelf
     *
     * @return array<int, array<string, mixed>>
     */
    private function group(array $shelf): array
    {
        $groups = [];

        foreach ($shelf as $line) {
            $key = (int) $line['group_id'];

            if (!isset($groups[$key])) {
                $groups[$key] = ['id' => $key, 'name' => (string) $line['group_name'], 'lines' => []];
            }

            $groups[$key]['lines'][] = $line;
        }

        uasort($groups, static function (array $a, array $b): int {
            if (($a['id'] === 0) !== ($b['id'] === 0)) {
                return $a['id'] === 0 ? 1 : -1;
            }

            return count($b['lines']) <=> count($a['lines']);
        });

        return array_values($groups);
    }

    private function pointName(int $idSalesPoint, int $idLang): string
    {
        $row = Db::getInstance()->getRow(
            'SELECT sp.`code`, sp.`legal_name`, spl.`name`
               FROM `' . _DB_PREFIX_ . 'ts_sales_point` sp
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_sales_point_lang` spl
                 ON spl.`id_ts_sales_point` = sp.`id_ts_sales_point` AND spl.`id_lang` = ' . (int) $idLang . '
              WHERE sp.`id_ts_sales_point` = ' . (int) $idSalesPoint
        );

        if (!$row) {
            return '';
        }

        foreach (['name', 'legal_name', 'code'] as $field) {
            if (trim((string) ($row[$field] ?? '')) !== '') {
                return (string) $row[$field];
            }
        }

        return '';
    }
}
