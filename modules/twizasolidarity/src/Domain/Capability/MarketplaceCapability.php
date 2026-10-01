<?php
/**
 * TWIZA Solidarity — what the marketplace lets a vendor do, by default.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  A CAPABILITY IS `(resource, action)` — THE KEY THE MODULE ALREADY      │
 * │  USES. There is no second vocabulary, because two names for one        │
 * │  question is two answers waiting to disagree (ADR-229).                │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * `CooperativeAction::matrix()` already answers *role × resource × action*.
 * What it cannot answer is "may THIS cooperative do it at all" — a marketplace
 * question, not a role question. That is this class, and it sits ABOVE the
 * role rather than beside it.
 *
 * WHY DEFAULTS LIVE HERE AND NOT IN A TABLE
 *
 * A default in a row is a default nobody can read without a database. Keeping
 * it in code, versioned, means the question "what does an ordinary approved
 * cooperative get?" has one answer, in one place, that a diff can show.
 * The table holds only DEVIATIONS (ADR-230).
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Capability;

use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\OwnedResource;

final class MarketplaceCapability
{
    /** The vendor's own business record. */
    public const PROFILE_VIEW = 'cooperative:view';
    public const PROFILE_EDIT = 'cooperative:edit';

    /** Supply terms on an approved offer (SSP-3B). */
    public const OFFER_REVISION_VIEW = 'cooperative_product_offer_revision:view';
    public const OFFER_REVISION_CREATE = 'cooperative_product_offer_revision:create';
    public const OFFER_REVISION_EDIT = 'cooperative_product_offer_revision:edit';
    public const OFFER_REVISION_SUBMIT = 'cooperative_product_offer_revision:submit';
    public const OFFER_REVISION_WITHDRAW = 'cooperative_product_offer_revision:withdraw';

    /** Asking TWIZA to carry a product (SSP-5). */
    /* P17-D7.1 — declaring that goods have been sent to TWIZA. A
       DOCUMENT capability: it never writes stock, which is what makes it
       safe to hand a tenant at all (ADR-265). */
    public const STOCK_DISPATCH_VIEW = 'ts_stock_shipment:view';
    public const STOCK_DISPATCH_CREATE = 'ts_stock_shipment:create';

    public const PRODUCT_PROPOSAL_VIEW = 'product_proposal:view';
    public const PRODUCT_PROPOSAL_CREATE = 'product_proposal:create';
    public const PRODUCT_PROPOSAL_EDIT = 'product_proposal:edit';
    public const PRODUCT_PROPOSAL_SUBMIT = 'product_proposal:submit';
    public const PRODUCT_PROPOSAL_WITHDRAW = 'product_proposal:withdraw';

    /* ADR-300 — a conversation with TWIZA. On by default for every partner:
       being able to tell TWIZA something is the least a partner space owes.
       The override exists so TWIZA can pause one partner that abuses it,
       without a release. */
    public const PARTNER_THREAD_VIEW = 'partner_thread:view';
    public const PARTNER_THREAD_CREATE = 'partner_thread:create';

    /* ADR-305 — a référenceur sends a producer's file. On by default: it is
       what the role is for, and the section is shown to référenceurs only. */
    public const PARTNER_REFERRAL_VIEW = 'partner_referral:view';
    public const PARTNER_REFERRAL_CREATE = 'partner_referral:create';
    public const PARTNER_REFERRAL_WITHDRAW = 'partner_referral:withdraw';

    /* ADR-306 — a supplier answers a supply request. On by default. */
    public const SUPPLY_RESPONSE_VIEW = 'supply_response:view';
    public const SUPPLY_RESPONSE_CREATE = 'supply_response:create';

    /* ADR-307 — a showroom partner counts its shelves and asks for restock. */
    public const POINT_REPORT_VIEW = 'point_report:view';
    public const POINT_REPORT_CREATE = 'point_report:create';

    /* ADR-309 — an intermediary declares the maker of an offer, with proof. */
    public const OFFER_MAKER_VIEW = 'offer_maker:view';
    public const OFFER_MAKER_CREATE = 'offer_maker:create';

    /* ADR-310 — a producer answers a product TWIZA put out to it. */
    public const SUPPLY_CALL_ANSWER_VIEW = 'supply_call_answer:view';
    public const SUPPLY_CALL_ANSWER_CREATE = 'supply_call_answer:create';
    public const SUPPLY_CALL_ANSWER_WITHDRAW = 'supply_call_answer:withdraw';

    /* ADR-312 — an artisan or a production unit asks for an advance. */
    public const ADVANCE_REQUEST_VIEW = 'advance_request:view';
    public const ADVANCE_REQUEST_CREATE = 'advance_request:create';
    public const ADVANCE_REQUEST_WITHDRAW = 'advance_request:withdraw';

    /* ADR-314 — a production unit declares its workshop and its floor prices. */
    public const PARTNER_WORKSHOP_VIEW = 'partner_workshop:view';
    public const PARTNER_WORKSHOP_CREATE = 'partner_workshop:create';
    public const PARTNER_WORKSHOP_WITHDRAW = 'partner_workshop:withdraw';
    public const OFFER_FLOOR_VIEW = 'offer_floor:view';
    public const OFFER_FLOOR_CREATE = 'offer_floor:create';
    public const OFFER_FLOOR_WITHDRAW = 'offer_floor:withdraw';

    /* ADR-315 — a revendeur's selling link. */
    public const SELLER_LINK_VIEW = 'seller_link:view';
    public const SELLER_LINK_CREATE = 'seller_link:create';

    /* ADR-318 — a producer declares its specialities. */
    public const PARTNER_SPECIALITY_VIEW = 'partner_speciality:view';
    public const PARTNER_SPECIALITY_CREATE = 'partner_speciality:create';
    public const PARTNER_SPECIALITY_WITHDRAW = 'partner_speciality:withdraw';

    /**
     * ADMINISTRATIVE AUTHORITY. Named so it can be REFUSED, never granted.
     *
     * These exist in the vocabulary precisely so that an override naming one
     * is rejected by a rule rather than by nobody having thought of it.
     */
    public const CAPABILITY_MANAGE = 'capability:manage';
    public const SELLER_VERIFY = 'cooperative:verify';
    public const SELLER_SUSPEND = 'cooperative:suspend';
    public const CATALOGUE_PRICE_MANAGE = 'catalogue_product:manage_price';
    public const TAX_MANAGE = 'catalogue_product:manage_tax';
    public const OFFER_EMPLOYEE_REVIEW = 'cooperative_product_offer:review';
    public const PROPOSAL_EMPLOYEE_REVIEW = 'product_proposal:review';

    /** Build the key the same way everywhere, or two callers disagree. */
    public static function key(string $resourceType, string $action): string
    {
        return $resourceType . ':' . $action;
    }

    /**
     * The marketplace default for an ordinary approved, verified, active
     * cooperative.
     *
     * RECONSTRUCTED FROM WHAT SSP-2, SSP-3B AND SSP-5 ALREADY SHIPPED, not
     * invented: every `true` below is a permission a cooperative has had
     * since the phase that delivered it, and a test holds this map against
     * `CooperativeAction::matrix()` so the two cannot drift.
     *
     * @return array<string, bool>
     */
    public static function defaults(): array
    {
        return [
            /* SSP-2B. The profile a vendor may read and maintain. */
            self::PROFILE_VIEW => true,
            self::PROFILE_EDIT => true,

            /* SSP-3B, as delivered. */
            self::OFFER_REVISION_VIEW => true,
            self::OFFER_REVISION_CREATE => true,
            self::OFFER_REVISION_EDIT => true,
            self::OFFER_REVISION_SUBMIT => true,
            self::OFFER_REVISION_WITHDRAW => true,

            /* SSP-5, as delivered. */
            /* Seeing your own dispatches is ordinary self-service.
               DECLARING one is not on by default: it is a new operational
               obligation on both sides, and P17-D7 recorded that whether a
               cooperative may dispatch at all is an owner decision. TWIZA
               turns it on per cooperative through the existing override
               mechanism — conservative, and reversible without a release. */
            self::STOCK_DISPATCH_VIEW => true,
            self::STOCK_DISPATCH_CREATE => false,

            self::PRODUCT_PROPOSAL_VIEW => true,
            self::PRODUCT_PROPOSAL_CREATE => true,
            self::PRODUCT_PROPOSAL_EDIT => true,
            self::PRODUCT_PROPOSAL_SUBMIT => true,
            self::PRODUCT_PROPOSAL_WITHDRAW => true,
            self::PARTNER_THREAD_VIEW => true,
            self::PARTNER_THREAD_CREATE => true,
            self::PARTNER_REFERRAL_VIEW => true,
            self::PARTNER_REFERRAL_CREATE => true,
            self::PARTNER_REFERRAL_WITHDRAW => true,
            self::SUPPLY_RESPONSE_VIEW => true,
            self::SUPPLY_RESPONSE_CREATE => true,
            self::POINT_REPORT_VIEW => true,
            self::POINT_REPORT_CREATE => true,
            self::OFFER_MAKER_VIEW => true,
            self::OFFER_MAKER_CREATE => true,
            self::SUPPLY_CALL_ANSWER_VIEW => true,
            self::SUPPLY_CALL_ANSWER_CREATE => true,
            self::SUPPLY_CALL_ANSWER_WITHDRAW => true,
            self::ADVANCE_REQUEST_VIEW => true,
            self::ADVANCE_REQUEST_CREATE => true,
            self::ADVANCE_REQUEST_WITHDRAW => true,
            self::PARTNER_WORKSHOP_VIEW => true,
            self::PARTNER_WORKSHOP_CREATE => true,
            self::PARTNER_WORKSHOP_WITHDRAW => true,
            self::OFFER_FLOOR_VIEW => true,
            self::OFFER_FLOOR_CREATE => true,
            self::OFFER_FLOOR_WITHDRAW => true,
            self::SELLER_LINK_VIEW => true,
            self::SELLER_LINK_CREATE => true,
            self::PARTNER_SPECIALITY_VIEW => true,
            self::PARTNER_SPECIALITY_CREATE => true,
            self::PARTNER_SPECIALITY_WITHDRAW => true,

            /* Administrative. FALSE, and also non-delegable — the default is
               belt, the delegability rule is braces, and both are needed
               because a default can be overridden and a rule cannot. */
            self::CAPABILITY_MANAGE => false,
            self::SELLER_VERIFY => false,
            self::SELLER_SUSPEND => false,
            self::CATALOGUE_PRICE_MANAGE => false,
            self::TAX_MANAGE => false,
            self::OFFER_EMPLOYEE_REVIEW => false,
            self::PROPOSAL_EMPLOYEE_REVIEW => false,
        ];
    }

    /** @return string[] */
    public static function all(): array
    {
        return array_keys(self::defaults());
    }

    /** Fails closed: a capability nobody declared is not a capability. */
    public static function isKnown(?string $capability): bool
    {
        return $capability !== null && array_key_exists($capability, self::defaults());
    }

    public static function defaultFor(string $capability): bool
    {
        return self::defaults()[$capability] ?? false;
    }

    /**
     * Capabilities TWIZA will never hand to a vendor, whatever an override says.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  THE ONE INVARIANT THIS WHOLE LAYER EXISTS TO PROTECT.            │
     * │                                                                  │
     * │  An employee may extend a cooperative's permissions. They may not │
     * │  extend them INTO TWIZA's own authority — because the point of   │
     * │  the marketplace being the authority is that the authority is not │
     * │  transferable (ADR-231).                                          │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * @return string[]
     */
    public static function nonDelegable(): array
    {
        return [
            /* Granting capabilities is the authority itself. A vendor that
               could grant would need no other capability. */
            self::CAPABILITY_MANAGE,

            /* Governance over the vendor cannot belong to the vendor. */
            self::SELLER_VERIFY,
            self::SELLER_SUSPEND,

            /* ADR-224: TWIZA owns the customer price and the tax
               configuration, and PrestaShop computes the tax. */
            self::CATALOGUE_PRICE_MANAGE,
            self::TAX_MANAGE,

            /* ADR-205: the three approvals are independent, and none of them
               is the applicant's to make. */
            self::OFFER_EMPLOYEE_REVIEW,
            self::PROPOSAL_EMPLOYEE_REVIEW,
        ];
    }

    public static function isDelegable(string $capability): bool
    {
        return self::isKnown($capability) && !in_array($capability, self::nonDelegable(), true);
    }

    /**
     * The capabilities that correspond to a (resource, action) the role matrix
     * already governs.
     *
     * A test holds this against `CooperativeAction::matrix()`: every pair the
     * matrix grants somebody must have a capability, or the capability layer
     * would silently permit something no marketplace default covers.
     *
     * @return array<string, array{resource: string, action: string}>
     */
    public static function resourceActionMap(): array
    {
        $map = [];

        foreach ([OwnedResource::COOPERATIVE, OwnedResource::OFFER_REVISION,
                  OwnedResource::PRODUCT_PROPOSAL] as $resource) {
            foreach (CooperativeAction::all() as $action) {
                $key = self::key($resource, $action);

                if (self::isKnown($key)) {
                    $map[$key] = ['resource' => $resource, 'action' => $action];
                }
            }
        }

        return $map;
    }

    /** @return array<string, mixed> */
    public static function describe(): array
    {
        return [
            'version' => 'MARKETPLACE_CAPABILITY_V1',
            'capabilities' => count(self::all()),
            'granted_by_default' => count(array_filter(self::defaults())),
            'non_delegable' => self::nonDelegable(),
        ];
    }
}
