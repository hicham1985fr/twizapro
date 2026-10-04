<?php
/**
 * TWIZA Solidarity — the old address of a main tag inside a place.
 *
 * Main tags left for twizatags at 1.73.0 (ADR-328). A link to
 * /module/twizasolidarity/tag?id_tag=…&id_context=… — in a search engine, a
 * bookmark, a message already shared — is sent, permanently, to the same
 * page in twizatags. Nothing else is read or drawn here.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizasolidarityTagModuleFrontController extends ModuleFrontController
{
    public function init()
    {
        parent::init();

        $params = [];

        foreach (['id_tag', 'id_context'] as $key) {
            $value = (int) Tools::getValue($key);

            if ($value > 0) {
                $params[$key] = $value;
            }
        }

        Tools::redirect($this->context->link->getModuleLink('twizatags', 'tag', $params), __PS_BASE_URI__, null,
            'HTTP/1.1 301 Moved Permanently');
    }
}
