<?php
/**
 * TWIZA Solidarity — Back Office: revendeurs' selling links (ADR-315).
 *
 * Every link, who holds it, how many orders it brought; disable one with a
 * reason the revendeur reads. The commission itself is set on the partner's
 * agreement (AdminTsCommissions, rule « pct_of_attributed_sales ») and
 * recorded by the accrual pass. A demonstration partner's link is listed,
 * and brings no order.
 *
 * @license Proprietary
 */

declare(strict_types=1);

use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\Messaging\MessageRules;
use Twiza\Solidarity\Infrastructure\Persistence\SellerLinkRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTsSellerLinksController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        /* The LITERAL: the module autoloader is not registered until the
           parent has run (ADR-204). */
        $this->table = 'ts_seller_link';
        $this->lang = false;
        parent::__construct();
    }

    public function initContent()
    {
        $this->handleActions();

        $R = \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::class;

        $this->context->smarty->assign([
            /* ADR-316 — the order states that earn and undo the commission. */
            'ts_states' => OrderState::getOrderStates((int) $this->context->language->id),
            'ts_delivered' => $R::stateIds((string) Configuration::get($R::CONFIG_DELIVERED)),
            'ts_undone' => $R::stateIds((string) Configuration::get($R::CONFIG_UNDONE)),
            'ts_links' => (new SellerLinkRepository())->all(),
            'ts_can_edit' => $this->access('edit'),
            'ts_form_action' => self::$currentIndex . '&token=' . $this->token,
        ]);

        $this->content .= $this->context->smarty->fetch(
            _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/admin/seller_links.tpl');

        parent::initContent();
    }

    private function handleActions(): void
    {
        if (Tools::isSubmit('submitTsAttributionStates') && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->saveStates();

            return;
        }

        if (!Tools::isSubmit('submitTsSellerLink') || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $repo = new SellerLinkRepository();
        $id = (int) Tools::getValue('ts_link');
        $reason = MessageRules::clean((string) Tools::getValue('ts_reason'), true);
        $link = $repo->find($id);

        if ($link === null) {
            $this->errors[] = $this->module->t('That link does not exist.');

            return;
        }

        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            $this->errors[] = $this->module->t('Give the revendeur a reason (3 to 255 characters): it reads it in its space.');

            return;
        }

        if (!$repo->disable($id, (int) $this->context->employee->id, $reason)) {
            $this->errors[] = $this->module->t('This link is already disabled.');

            return;
        }

        (new \Twiza\Solidarity\Application\Access\SspAuditService())->recordEmployeeAct(SspAuditAction::SELLER_LINK_DISABLED,
            (int) $link['id_ts_cooperative'], OwnedResource::SELLER_LINK, $id, (int) $this->context->employee->id, 'disabled');
        $this->confirmations[] = $this->module->t('Disabled: the link brings no more orders. The orders it already brought keep their commission.');
    }

    /**
     * ADR-316 — which order states earn and undo a revendeur's commission.
     * Only states the shop has; never one state in both lists; never an
     * empty « delivered » (nothing would ever be earned).
     */
    private function saveStates(): void
    {
        if (!$this->access('edit')) {
            $this->errors[] = $this->module->t('You do not have permission to do that here.');

            return;
        }

        $R = \Twiza\Solidarity\Domain\SellerLink\SellerLinkRules::class;
        $known = array_map('intval', array_column(OrderState::getOrderStates((int) $this->context->language->id), 'id_order_state'));
        $pick = static function (string $field) use ($known): array {
            return array_values(array_intersect(array_map('intval', (array) Tools::getValue($field, [])), $known));
        };
        $delivered = $pick('ts_delivered');
        $undone = $pick('ts_undone');

        if ($delivered === []) {
            $this->errors[] = $this->module->t('Choose at least one state that means delivered.');

            return;
        }

        if ($R::overlap($delivered, $undone) !== []) {
            $this->errors[] = $this->module->t('A state cannot mean both delivered and cancelled.');

            return;
        }

        sort($delivered);
        sort($undone);
        Configuration::updateValue($R::CONFIG_DELIVERED, implode(',', $delivered));
        Configuration::updateValue($R::CONFIG_UNDONE, implode(',', $undone));
        $this->confirmations[] = $this->module->t('Saved. The next commission pass reads these states; commissions already recorded are not rewritten.');
    }
}
