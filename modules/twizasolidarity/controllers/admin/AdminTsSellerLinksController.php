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

        $this->context->smarty->assign([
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
}
