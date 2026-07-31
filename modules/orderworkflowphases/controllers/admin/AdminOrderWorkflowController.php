<?php
/**
 * AdminOrderWorkflow - Parent tab controller (stub)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class AdminOrderWorkflowController extends ModuleAdminController
{
    public function __construct()
    {
        parent::__construct();
        Tools::redirectAdmin($this->context->link->getAdminLink('AdminOrderWorkflowDashboard'));
    }
}
