<?php
/**
 * TWIZA Universe — a city's page: /ville/{id}-{name} (ADR-331 step 4).
 * Everything is in Twiza\Universe\Universe\Front\PlaceListingController.
 *
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'twizauniverse/config/autoload.php';

class TwizauniverseCityModuleFrontController extends \Twiza\Universe\Universe\Front\PlaceListingController
{
    protected function level(): string
    {
        return 'city';
    }
}
