<?php
/**
 * TWIZA Solidarity — the ownership matrix, as code rather than as prose.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  EVERY RESOURCE THE SSP SURFACE COULD EVER NAME IS CLASSIFIED HERE,    │
 * │  AND ANYTHING NOT CLASSIFIED IS REFUSED.                               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHY A CLOSED LIST AND NOT A CONVENTION
 *
 * The tempting design is "if the table has an `id_ts_cooperative` column, scope
 * by it". That rule is right today and becomes wrong the first time somebody
 * adds such a column to a table that is not cooperative-private — and it fails
 * silently, by granting access, which is the wrong direction to fail in.
 *
 * A closed list fails the other way: a resource nobody classified is
 * unreachable until somebody classifies it, and the person adding the resource
 * is the person best placed to say what it is.
 *
 * THE FIVE CLASSES
 *
 *   OWNED      the cooperative's own private data — scoped, always
 *   GLOBAL     TWIZA's, readable by anyone the shop already shows it to
 *   REFERENCE  shared read-only vocabulary (geography, currencies)
 *   EMPLOYEE   back-office only; no cooperative reaches it in any role
 *   UNEXPOSED  exists in the domain, deliberately not reachable from SSP yet
 *
 * SSP-1 EXPOSES NOTHING
 *
 * This file is a specification, not a door. SSP-1 ships no cooperative-facing
 * page at all, so nothing here is reachable yet. It exists so that the phases
 * that do open doors cannot open one by accident — the classification is
 * written and tested before the first screen, not after it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Domain\Access;

final class OwnedResource
{
    /* ── Classes ────────────────────────────────────────────────────── */

    public const CLASS_OWNED = 'cooperative_owned';
    public const CLASS_GLOBAL = 'twiza_global';
    public const CLASS_REFERENCE = 'shared_reference';
    public const CLASS_EMPLOYEE = 'employee_only';
    public const CLASS_UNEXPOSED = 'not_yet_exposed';

    /* ── Resource types ─────────────────────────────────────────────── */

    public const COOPERATIVE = 'cooperative';
    public const COOPERATIVE_USER = 'cooperative_user';
    public const COOPERATIVE_DOCUMENT = 'cooperative_document';
    public const OFFER = 'cooperative_product_offer';

    /**
     * A proposed change to an offer's commercial terms (SSP-3B).
     *
     * The first thing in this list a cooperative may actually WRITE, and the
     * only one that carries an action matrix — see `CooperativeAction`.
     */
    public const OFFER_REVISION = 'cooperative_product_offer_revision';

    /* P17-D7 — the dispatch document. Owned by the cooperative that
       declared it, which is what makes it visible in that tenant's portal
       and invisible in every other. */
    public const STOCK_SHIPMENT = 'ts_stock_shipment';

    public const OFFER_PRICE_HISTORY = 'offer_price_history';
    public const PRODUCT_PROPOSAL = 'product_proposal';
    public const SALES_POINT = 'sales_point';
    public const STORAGE_LOCATION = 'storage_location';
    public const STOCK_BATCH = 'stock_batch';
    public const STOCK_MOVEMENT = 'stock_movement';
    public const RESERVATION = 'stock_reservation';
    public const FULFILLMENT = 'order_fulfillment';
    public const SETTLEMENT = 'settlement_statement';
    public const RETURN_CASE = 'customer_return';
    public const CATALOGUE_PRODUCT = 'catalogue_product';
    public const GEOGRAPHY = 'geography';
    public const RECEIVING_SESSION = 'receiving_session';
    public const REPLENISHMENT = 'replenishment_request';
    public const PUBLICATION = 'stock_publication';
    public const PARITY_SNAPSHOT = 'stock_parity_snapshot';
    public const SSP_AUDIT_EVENT = 'ssp_audit_event';

    /* ADR-300. A conversation with TWIZA — a message or a reported problem. */
    public const PARTNER_THREAD = 'partner_thread';

    /* ADR-305. A producer's file sent by a référenceur. */
    public const PARTNER_REFERRAL = 'partner_referral';

    /* ADR-306. A supplier's answer to a supply request. */
    public const SUPPLY_RESPONSE = 'supply_response';

    /* ADR-307. A showroom partner's count of its shelves, or its restock request. */
    public const POINT_REPORT = 'point_report';

    /* ADR-309. An intermediary's declaration of who makes an offer's product, with proof. */
    public const OFFER_MAKER = 'offer_maker';

    /* ADR-310. A producer's answer to a product TWIZA put out to it. */
    public const SUPPLY_CALL_ANSWER = 'supply_call_answer';

    /* ADR-312. A producer's request for an advance. */
    public const ADVANCE_REQUEST = 'advance_request';

    /* ADR-314. A production unit's workshop, and its floor price per offer. */
    public const PARTNER_WORKSHOP = 'partner_workshop';
    public const OFFER_FLOOR = 'offer_floor';

    /* ADR-315. A revendeur's selling link. */
    public const SELLER_LINK = 'seller_link';

    /* ADR-318. A producer's speciality, by catalogue category. */
    public const PARTNER_SPECIALITY = 'partner_speciality';

    /**
     * The matrix.
     *
     * `owner_column` is the column that carries the cooperative on that
     * resource's own row, or '' when reaching the cooperative needs a join —
     * in which case the repository owning that resource is responsible for the
     * join, and `requiresJoin()` says so out loud.
     *
     * @return array<string, array{class: string, owner_column: string, note: string}>
     */
    public static function matrix(): array
    {
        return [
            /* ── Cooperative-owned: scoped on every read, without exception ── */
            self::COOPERATIVE => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'Its own record. Readable; editable only in the fields SSP allows, never status or verification_status.',
            ],
            self::COOPERATIVE_USER => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'Readable within the cooperative. Granting and revoking is an employee act (ADR-210).',
            ],
            self::COOPERATIVE_DOCUMENT => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'Owner role only. Delivered through a controller that re-checks ownership, never by direct URL (ADR-206).',
            ],
            self::OFFER => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'The commercial terms. Another cooperative must never read them.',
            ],
            self::OFFER_REVISION => [
                'class' => self::CLASS_OWNED,

                /* The cooperative is ON the row, denormalised from the offer,
                   so the tenant predicate never depends on a join being
                   remembered. The two are held equal by a diagnostic. */
                'owner_column' => 'id_ts_cooperative',
                'note' => 'A proposal, not an offer. Never operational, never read by supply eligibility.',
            ],
            self::OFFER_PRICE_HISTORY => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'Reached through the offer. Immutable evidence; never writable from SSP.',
            ],
            self::PRODUCT_PROPOSAL => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'SSP-5. Classified now so it cannot arrive unclassified.',
            ],
            self::STOCK_SHIPMENT => [
                'class' => self::CLASS_OWNED,

                /* The cooperative is ON the row and NOT NULL, so the tenant
                   predicate is a column comparison rather than a join that
                   somebody has to remember. P17-D7 declared this constant
                   and never registered it here, which left `isKnown()`
                   false and every capability derived from it fail-closed —
                   safe, but silently unusable. */
                'owner_column' => 'id_ts_cooperative',
                'note' => 'P17-D7.1. A dispatch DECLARATION. Writable from SSP; never a stock write.',
            ],
            self::PARTNER_THREAD => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-300. A message or a reported problem. Writable from SSP; changes nothing operational.',
            ],
            self::PARTNER_REFERRAL => [
                'class' => self::CLASS_OWNED,
                /* The référenceur that SENT it — never the producer it names,
                   which is not a partner yet. */
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-305. A producer\'s file from a référenceur. Writable from SSP; creates no partner.',
            ],
            self::SUPPLY_RESPONSE => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-306. A supplier\'s answer to a supply request. Writable from SSP; an employee applies it to the assignment.',
            ],
            self::POINT_REPORT => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-307. A count or a restock request for a point the partner runs. Writable from SSP; never a stock write.',
            ],
            self::OFFER_MAKER => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-309. Who makes an offer\'s product, with proof. Writable from SSP; an employee writes the offer.',
            ],
            self::SUPPLY_CALL_ANSWER => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-310. A producer\'s terms for a product TWIZA put out. Writable from SSP; an accepted answer seeds a DRAFT offer.',
            ],
            self::ADVANCE_REQUEST => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-312. An advance asked against what TWIZA ordered. Writable from SSP, owner-only; deducted on a statement, never a balance.',
            ],
            self::PARTNER_WORKSHOP => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-314. A production unit\'s workshop, place, equipment and people. Writable from SSP; an employee checks it.',
            ],
            self::OFFER_FLOOR => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-314. The lowest price a production unit accepts on an offer. Writable from SSP; an employee writes the offer.',
            ],
            self::SELLER_LINK => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-315. A revendeur\'s selling code. Writable from SSP (asked once); the orders it brings are read, never written, by the partner.',
            ],
            self::PARTNER_SPECIALITY => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'ADR-318. A speciality added or removed. Writable from SSP; an employee approves it into ts_cooperative_category.',
            ],
            self::STOCK_BATCH => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'Read-only, reached through the offer. SSP never writes a batch (ADR-204).',
            ],
            self::STOCK_MOVEMENT => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'Read-only, reached through batch then offer. SSP never writes a movement (ADR-204).',
            ],
            self::RESERVATION => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'SSP-6. Read-only when it arrives.',
            ],
            self::FULFILLMENT => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'SSP-6. Read-only when it arrives.',
            ],
            self::SETTLEMENT => [
                'class' => self::CLASS_OWNED,
                'owner_column' => 'id_ts_cooperative_snapshot',
                'note' => 'SSP-7, owner role. The ADR-209 tax gate cleared and the owner authorised it (ADR-302): read-only in the space.',
            ],
            self::RETURN_CASE => [
                'class' => self::CLASS_OWNED,
                'owner_column' => '',
                'note' => 'SSP-6 at the earliest. Read-only.',
            ],

            /* ── TWIZA's, not the cooperative's ──────────────────────────── */
            self::CATALOGUE_PRODUCT => [
                'class' => self::CLASS_GLOBAL,
                'owner_column' => '',
                'note' => 'TWIZA owns the catalogue. A cooperative may browse and select; it may never create, price or publish (ADR-207).',
            ],
            self::SALES_POINT => [
                'class' => self::CLASS_GLOBAL,
                'owner_column' => '',
                'note' => 'A sales point is TWIZA operational geography, not a cooperative storefront (ADR-002).',
            ],
            self::STORAGE_LOCATION => [
                'class' => self::CLASS_GLOBAL,
                'owner_column' => '',
                'note' => 'Belongs to a sales point, therefore to TWIZA.',
            ],

            /* ── Shared vocabulary ───────────────────────────────────────── */
            self::GEOGRAPHY => [
                'class' => self::CLASS_REFERENCE,
                'owner_column' => '',
                'note' => 'Regions, provinces, cities. Read-only reference for everyone.',
            ],

            /* ── Employee only, in every role, permanently ───────────────── */
            self::RECEIVING_SESSION => [
                'class' => self::CLASS_EMPLOYEE,
                'owner_column' => '',
                'note' => 'Receiving is an employee act; it writes the ledger.',
            ],
            self::REPLENISHMENT => [
                'class' => self::CLASS_EMPLOYEE,
                'owner_column' => '',
                'note' => 'TWIZA decides what it asks for.',
            ],
            self::PUBLICATION => [
                'class' => self::CLASS_EMPLOYEE,
                'owner_column' => '',
                'note' => 'plan/approve/apply/revert, by a named employee (ADR-190, ADR-192).',
            ],
            self::PARITY_SNAPSHOT => [
                'class' => self::CLASS_EMPLOYEE,
                'owner_column' => '',
                'note' => 'A measurement of the whole shop, not of one cooperative.',
            ],
            self::SSP_AUDIT_EVENT => [
                'class' => self::CLASS_EMPLOYEE,
                'owner_column' => 'id_ts_cooperative',
                'note' => 'Carries a cooperative for investigation, but is read in the back office. A subject does not audit its own audit trail.',
            ],
        ];
    }

    public static function isKnown(string $resourceType): bool
    {
        return isset(self::matrix()[$resourceType]);
    }

    /**
     * The class of a resource, or CLASS_UNEXPOSED when nobody classified it.
     *
     * Unknown resolves to the class that grants nothing. That is the whole
     * point of a closed list.
     */
    public static function classOf(string $resourceType): string
    {
        $matrix = self::matrix();

        return isset($matrix[$resourceType]) ? $matrix[$resourceType]['class'] : self::CLASS_UNEXPOSED;
    }

    public static function isCooperativeOwned(string $resourceType): bool
    {
        return self::classOf($resourceType) === self::CLASS_OWNED;
    }

    /** Owned, but the cooperative is not on the row — the repository must join. */
    public static function requiresJoin(string $resourceType): bool
    {
        $matrix = self::matrix();

        return isset($matrix[$resourceType])
            && $matrix[$resourceType]['class'] === self::CLASS_OWNED
            && $matrix[$resourceType]['owner_column'] === '';
    }

    public static function ownerColumn(string $resourceType): string
    {
        $matrix = self::matrix();

        return isset($matrix[$resourceType]) ? $matrix[$resourceType]['owner_column'] : '';
    }

    /** @return string[] */
    public static function ofClass(string $class): array
    {
        $out = [];

        foreach (self::matrix() as $type => $spec) {
            if ($spec['class'] === $class) {
                $out[] = $type;
            }
        }

        return $out;
    }
}
