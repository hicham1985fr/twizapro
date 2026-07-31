<?php
/**
 * TWIZA Solidarity — Marketplace tri-canal solidaire pour coopératives marocaines.
 *
 * ┌──────────────────────────────────────────────────────────────────────────┐
 * │  P0 SKELETON — NOT INSTALLABLE ON PURPOSE                                │
 * │                                                                          │
 * │  This file is a syntactically valid placeholder created during the P0     │
 * │  discovery phase. install() deliberately refuses to run so that no        │
 * │  table, hook, tab or configuration key is ever created before the P1      │
 * │  scope has been reviewed and approved.                                    │
 * │                                                                          │
 * │  Remove the self::P0_LOCK guard in P1 — not before.                       │
 * └──────────────────────────────────────────────────────────────────────────┘
 *
 * Responsibility boundary (see docs/PROJECT_CONTEXT.md):
 *   quickorder        → customer identity, address, carrier, payment, PS Order
 *   twizasolidarity   → cooperatives, sales points, batch stock ledger,
 *                       availability, reservation, allocation, fulfilment,
 *                       replenishment, settlements
 *
 * @author  TWIZA / Station A
 * @license Proprietary
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class TwizaSolidarity extends Module
{
    /**
     * P0 safety lock. While true, install() is a no-op that reports an error
     * instead of touching the database. Flipped to false in P1.
     */
    const P0_LOCK = true;

    public function __construct()
    {
        $this->name = 'twizasolidarity';
        $this->tab = 'administration';
        $this->version = '0.1.0-p0';
        $this->author = 'TWIZA';
        $this->need_instance = 0;
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('TWIZA Solidarity');
        $this->description = $this->l('Solidarity marketplace: cooperatives, sales points, batch stock ledger, fulfilment and settlements.');

        $this->ps_versions_compliancy = [
            'min' => '8.0.0',
            'max' => '8.99.99',
        ];
    }

    /**
     * P0: refuses to install. No SQL, no hooks, no tabs, no configuration.
     *
     * @return bool
     */
    public function install()
    {
        if (self::P0_LOCK) {
            $this->_errors[] = $this->l('TWIZA Solidarity is in P0 (discovery) state and cannot be installed yet. See modules/twizasolidarity/docs/ROADMAP.md.');

            return false;
        }

        // P1 implementation goes here — intentionally empty in P0.
        return false;
    }

    /**
     * P0: nothing was ever created, so nothing is removed.
     * The real uninstall (P1+) must NEVER drop business tables without an
     * explicit administrative opt-in flag.
     *
     * @return bool
     */
    public function uninstall()
    {
        return parent::uninstall();
    }
}
