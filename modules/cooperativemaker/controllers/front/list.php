<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'cooperativemaker/classes/Cooperative.php';

class CooperativemakerListModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        parent::initContent();

        $cooperatives = $this->module->prepareCooperatives(
            Cooperative::getCooperatives((int) $this->context->language->id, true)
        );

        $this->context->smarty->assign([
            'cooperatives' => $cooperatives,
            'landing' => $this->module->getLandingContent((int) $this->context->language->id),
        ]);

        $this->setTemplate('module:cooperativemaker/views/templates/front/list.tpl');
    }

    public function getBreadcrumbLinks()
    {
        // Standalone "Artisans & Coopératives" landing — no breadcrumb (visible
        // nav is suppressed in the template; empty the links so the JSON-LD
        // breadcrumb schema drops the crumb too).
        return ['count' => 0, 'links' => []];
    }
}
