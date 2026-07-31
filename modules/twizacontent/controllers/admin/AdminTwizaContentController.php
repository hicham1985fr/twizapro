<?php
/**
 * Thin admin controller so "Twiza — Contenu" appears under BO ▸ Apparence.
 * It simply forwards staff to the module's own configuration screen, so there
 * is a single editor to maintain (getContent in twizacontent.php).
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminTwizaContentController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        parent::__construct();
    }

    public function initContent()
    {
        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminModules', true, [], [
                'configure' => 'twizacontent',
            ])
        );
    }
}
