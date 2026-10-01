<?php
/**
 * TWIZA Solidarity — schema installation and inspection.
 *
 * Responsibilities:
 *   - execute sql/install.sql idempotently, substituting the REAL prefix;
 *   - detect schema retained from a previous installation;
 *   - never drop anything (see UninstallPolicy for why removal lives elsewhere).
 *
 * SQL errors are never swallowed: any failing statement produces an explicit
 * error string that the caller surfaces as a module error.
 *
 * @license Proprietary
 */

namespace Twiza\Solidarity\Infrastructure\Installation;

use Twiza\Solidarity\Infrastructure\Persistence\SchemaVersionRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

class SchemaInstaller
{
    /** Placeholders used inside sql/*.sql — never hard-code a prefix. */
    public const PREFIX_PLACEHOLDER = 'PREFIX_';
    public const ENGINE_PLACEHOLDER = 'ENGINE_TYPE';

    /**
     * Every table this module owns, WITHOUT prefix.
     *
     * @var string[]
     */
    public const OWNED_TABLES = [
        /* schema 1 — technical */
        SchemaVersionRepository::TABLE,
        /* schema 2 — geography and cooperatives */
        'ts_geo_region',
        'ts_geo_region_lang',
        'ts_geo_province',
        'ts_geo_province_lang',
        'ts_geo_city',
        'ts_geo_city_lang',
        'ts_cooperative',
        'ts_cooperative_lang',
        /* schema 3 — sales points and storage locations */
        'ts_sales_point',
        'ts_sales_point_lang',
        'ts_sales_point_hours',
        'ts_storage_location',
        'ts_storage_location_lang',
        /* schema 4 — cooperative product offers */
        'ts_cooperative_product_offer',
        'ts_offer_price_history',
        /* schema 5 — stock batches and the append-only ledger */
        'ts_stock_batch',
        'ts_stock_movement',
        /* schema 6 — receiving, quality inspection and receipt posting */
        'ts_stock_shipment',
        'ts_stock_shipment_item',
        'ts_receiving_session',
        'ts_receiving_line',
        'ts_quality_inspection',
        'ts_quality_inspection_finding',
        /* schema 7 — cart and order context */
        'ts_cart_context',
        'ts_cart_item_plan',
        'ts_order_context',
        'ts_order_context_failure',
        /* schema 9 — reservations record a claim a customer was given and
           the units it was met from; an uninstall must not destroy that. */
        'ts_stock_reservation',
        'ts_stock_reservation_item',
        'ts_batch_allocation',
        /* schema 10 — a fulfillment records how an order was served and which
           units left for it; an uninstall must not destroy that either. */
        'ts_order_fulfillment',
        'ts_fulfillment_item',
        'ts_fulfillment_allocation',
        /* schema 11 — a policy, a calculation, a request and what it became.
           An uninstall must not destroy a supply conversation either. */
        'ts_replenishment_policy',
        'ts_replenishment_need',
        'ts_replenishment_request',
        'ts_replenishment_request_item',
        'ts_replenishment_shipment_link',
        'ts_shipment_remainder_closure',
        /* schema 12 — what a cooperative is owed, and what was paid. An
           uninstall must never destroy a financial record. */
        'ts_settlement_period',
        'ts_settlement_statement',
        'ts_settlement_line',
        'ts_settlement_adjustment',
        'ts_settlement_payment',
        /* schema 13 — the reverse path. A committed return is the
           explanation for stock that exists, and a financial reversal is
           a record of what TWIZA agreed to credit. An uninstall must
           never destroy either (ADR-172). */
        'ts_cancellation_case',
        'ts_return_authorization',
        'ts_customer_return',
        'ts_customer_return_item',
        'ts_return_inspection',
        'ts_return_inspection_finding',
        'ts_settlement_reversal',
        /* schema 14 — what the two stock systems said, on a given day.
           A measurement is evidence; an uninstall must not destroy it. */
        'ts_stock_parity_snapshot',
        /* schema 15 — what was published, what it replaced, and who approved it.
           A record that a customer-facing quantity was changed, which outlives
           the reason it was changed for. */
        'ts_stock_publication',
        'ts_stock_publication_line',
        /* schema 16 — what was done to finish a publication that stopped.
           Evidence that a stranded quantity was put right, and by whom. */
        'ts_stock_publication_recovery',
        /* schema 17 — who was allowed to act for a cooperative, and what was
           refused. A membership records that access existed between two dates,
           and the audit trail records what was turned away. Deleting either
           would make "there is no record" indistinguishable from "it never
           happened", which is the one thing an access-control record exists to
           prevent (SSP-1). */
        'ts_cooperative_user',
        'ts_ssp_audit_event',
        /* schema 19 — what a cooperative ASKED for. Never operational, and
           evidence of a request that was made whether or not TWIZA ever
           granted it. Deleting it would erase the asking (SSP-3B). */
        'ts_cooperative_product_offer_revision',
        /* schema 21 — what a cooperative ASKED TWIZA to carry. Evidence of a
           request, kept whether or not it was ever granted (SSP-5). */
        'ts_product_proposal',
        /* schema 22 — WHICH COOPERATIVES COULD HAVE SERVED A REAL DEMAND.
           Research evidence that cannot be recomputed once offers, statuses
           and stock have moved, which is the whole reason it is written down
           rather than derived (P17-B, ADR-225). */
        'ts_allocation_opportunity',
        'ts_allocation_candidate',
        'ts_allocation_shadow',
        /* schema 23 — what TWIZA granted this vendor beyond marketplace
           terms, what it says it makes, and what it asked to correct in
           its own verified identity. Evidence of governance, kept
           whether or not it was ever exercised (SSP-2B). */
        'ts_cooperative_capability',
        'ts_cooperative_category',
        'ts_cooperative_profile_change',
        /* schema 24 — the geography resolver's reference */
        'ts_geo_alias',
        'ts_geo_postcode',
        /* schema 25 — the append-only order outcome log */
        'ts_order_outcome',
        /* schema 26 — structured cancellation decisions */
        'ts_order_outcome_decision',
        /* schema 27 — order-line seller assignment */
        'ts_order_line_assignment',
        /* schema 30 — who may operate which sales point. A record that
           somebody held access to a building between two dates, and who
           granted and withdrew it. An uninstall must not destroy it. */
        'ts_sales_point_user',
        /* schema 32 — why an order line was allocated to whom. Append-only
           provenance for authoritative decisions; an uninstall must not
           destroy the record that the fairness policy chose. */
        'ts_allocation_decision',
        /* schema 35 — a machine standing in a showroom. Retiring one keeps
           its key resolvable for every context it ever served; deleting
           the row would make those contexts unexplainable. */
        'ts_kiosk_device',
        /* schema 36 — the drawer, and what went into it. A till session is
           the only thing that can say whether the cash at a counter matched
           the sales rung on it; destroying one would leave nine months of
           counted days with nothing behind them. */
        'ts_till_session',
        'ts_till_movement',
        'ts_till_tender',
        'ts_pos_discount',

        /* v39 — badges. Business data: an assignment records that TWIZA
           said something about a product, and an attestation records who
           stood behind a claim and when it was withdrawn. Dropping either
           would erase the answer to « who said this was certified ». */
        'ts_badge',
        'ts_badge_lang',
        'ts_badge_assignment',
        'ts_badge_attestation',
        /* v40 — the truth rules: TWIZA decided that a partner declaring it
           does not make what it supplies must name who does. Which rule, at
           what strength, from when. An uninstall must not erase the record
           that a refusal had a reason. */
        'ts_partner_kind_rule',
        /* v42 — CPS §16-2 and R8. A record that somebody decided a word may
           not be inherited, or that a product does not take it. An exclusion
           changes what a customer can find, so the decision outlives an
           uninstall. */
        'ts_taxonomy_word',
        'ts_taxonomy_exclusion',
        /* v43 — where each main tag (وسم) stands as a door. A merchandising
           decision somebody took; switched off, never deleted, and kept
           across an uninstall like the badges it sits beside. */
        'ts_tag_placement',
        /* v45 — commission, recorded only (ADR-292). An agreement is what TWIZA
           signed; an accrual is what it owes under it. Both outlive an
           uninstall: « why was this partner paid that » must keep an answer. */
        'ts_commission_agreement',
        'ts_commission_accrual',
        /* v46 — what the seven roles share (ADR-300): a conversation with
           TWIZA, a problem reported, and until when each person read the
           news. A message said stays said, uninstall or not. */
        'ts_partner_thread',
        'ts_partner_thread_message',
        'ts_partner_notice_seen',
        /* v47 — a partner's own declarations and the documents TWIZA gives
           it (ADR-301). A declaration is evidence; a document is what TWIZA
           published. Both outlive an uninstall. */
        'ts_partner_declaration',
        'ts_partner_document',
        /* v49 — a référenceur's producer files (ADR-305): what was sent,
           and what TWIZA decided about it. Outlives an uninstall, because a
           referral bonus is paid on it. */
        'ts_referral_submission',
        /* v50 — a supplier's answers to supply requests (ADR-306). Evidence of
           what was said and when; outlives an uninstall. */
        'ts_assignment_response',
        /* v51 — a showroom partner's shelf counts and restock requests
           (ADR-307): what it found and asked for, and what TWIZA did. */
        'ts_point_count',
        'ts_point_count_line',
        'ts_point_restock',
        'ts_point_restock_line',
        /* v52 — an agrégateur's network (ADR-308): who it works with, as
           TWIZA verified it, and every link ended with its reason. */
        'ts_partner_network',
        /* v53 — who makes an intermediary's products, as declared with its
           proof (ADR-309). Evidence; outlives an uninstall. */
        'ts_offer_maker_declaration',
        /* v54 — a product put out to producers (ADR-310): who was asked,
           and what each answered. Evidence of the terms offered. */
        'ts_supply_call',
        'ts_supply_call_recipient',
        'ts_supply_call_answer',
        /* v55 — a producer's request for an advance (ADR-312): what it
           asked, what TWIZA decided, paid and deducted. Evidence of money. */
        'ts_advance_request',
        /* v56 — what a production unit declares (ADR-314): its workshop,
           and its floor price per offer. Evidence of what was declared. */
        'ts_partner_workplace_declaration',
        'ts_offer_floor_declaration',
        /* v57 — a revendeur's selling link, and the orders it brought
           (ADR-315). Evidence of what a commission was earned on. */
        'ts_seller_link',
        'ts_order_attribution',
        /* v58 — a producer's speciality, declared then checked (ADR-318). */
        'ts_speciality_declaration',
        /* v61 — a point's weekly hours, proposed then applied (ADR-322). */
        'ts_point_hours_request',
        /* v62 — a main tag inherited from a rayon, with exceptions (ADR-323). */
        'ts_tag_rule',
        'ts_tag_product_override',
        'ts_tag_inherited',
    ];

    /**
     * Tables holding BUSINESS data. A standard uninstall must never drop,
     * truncate or empty any of these (ADR-021).
     *
     * Empty in P1; populated in P2 with the first real business entities.
     *
     * @var string[]
     */
    public const BUSINESS_TABLES = [
        'ts_sales_point_user',
        'ts_geo_region',
        'ts_geo_region_lang',
        'ts_geo_province',
        'ts_geo_province_lang',
        'ts_geo_city',
        'ts_geo_city_lang',
        'ts_cooperative',
        'ts_cooperative_lang',
        'ts_sales_point',
        'ts_sales_point_lang',
        'ts_sales_point_hours',
        'ts_storage_location',
        'ts_storage_location_lang',
        'ts_cooperative_product_offer',
        'ts_offer_price_history',
        'ts_stock_batch',
        'ts_stock_movement',
        /* schema 6 — receiving, quality inspection and receipt posting */
        'ts_stock_shipment',
        'ts_stock_shipment_item',
        'ts_receiving_session',
        'ts_receiving_line',
        'ts_quality_inspection',
        'ts_quality_inspection_finding',
        /* schema 7 — a context records what a customer was told and
           which order it became; an uninstall must not silently
           destroy it (ADR-021). */
        'ts_cart_context',
        'ts_cart_item_plan',
        'ts_order_context',
        'ts_order_context_failure',
        /* schema 9 — reservations record a claim a customer was given and
           the units it was met from; an uninstall must not destroy that. */
        'ts_stock_reservation',
        'ts_stock_reservation_item',
        'ts_batch_allocation',
        /* schema 10 — a fulfillment records how an order was served and which
           units left for it; an uninstall must not destroy that either. */
        'ts_order_fulfillment',
        'ts_fulfillment_item',
        'ts_fulfillment_allocation',
        /* schema 11 — a policy, a calculation, a request and what it became.
           An uninstall must not destroy a supply conversation either. */
        'ts_replenishment_policy',
        'ts_replenishment_need',
        'ts_replenishment_request',
        'ts_replenishment_request_item',
        'ts_replenishment_shipment_link',
        'ts_shipment_remainder_closure',
        /* schema 12 — what a cooperative is owed, and what was paid. An
           uninstall must never destroy a financial record. */
        'ts_settlement_period',
        'ts_settlement_statement',
        'ts_settlement_line',
        'ts_settlement_adjustment',
        'ts_settlement_payment',
        /* schema 13 — why an order was undone, what physically came
           back, and what TWIZA agreed to credit for it. */
        'ts_cancellation_case',
        'ts_return_authorization',
        'ts_customer_return',
        'ts_customer_return_item',
        'ts_return_inspection',
        'ts_return_inspection_finding',
        'ts_settlement_reversal',
        /* schema 14 — what the two stock systems said, on a given day.
           A measurement is evidence; an uninstall must not destroy it. */
        'ts_stock_parity_snapshot',
        /* schema 15 — what was published, what it replaced, and who approved it.
           A record that a customer-facing quantity was changed, which outlives
           the reason it was changed for. */
        'ts_stock_publication',
        'ts_stock_publication_line',
        /* schema 16 — what was done to finish a publication that stopped.
           Evidence that a stranded quantity was put right, and by whom. */
        'ts_stock_publication_recovery',
        /* schema 17 — who was allowed to act for a cooperative, and what was
           refused. A membership records that access existed between two dates,
           and the audit trail records what was turned away. Deleting either
           would make "there is no record" indistinguishable from "it never
           happened", which is the one thing an access-control record exists to
           prevent (SSP-1). */
        'ts_cooperative_user',
        'ts_ssp_audit_event',
        /* schema 19 — what a cooperative ASKED for. Never operational, and
           evidence of a request that was made whether or not TWIZA ever
           granted it. Deleting it would erase the asking (SSP-3B). */
        'ts_cooperative_product_offer_revision',
        /* schema 21 — what a cooperative ASKED TWIZA to carry. Evidence of a
           request, kept whether or not it was ever granted (SSP-5). */
        'ts_product_proposal',
        /* schema 22 — WHICH COOPERATIVES COULD HAVE SERVED A REAL DEMAND.
           Research evidence that cannot be recomputed once offers, statuses
           and stock have moved, which is the whole reason it is written down
           rather than derived (P17-B, ADR-225). */
        'ts_allocation_opportunity',
        'ts_allocation_candidate',
        'ts_allocation_shadow',
        /* schema 23 — what TWIZA granted this vendor beyond marketplace
           terms, what it says it makes, and what it asked to correct in
           its own verified identity. Evidence of governance, kept
           whether or not it was ever exercised (SSP-2B). */
        'ts_cooperative_capability',
        'ts_cooperative_category',
        'ts_cooperative_profile_change',
        /* schema 24 — reference geography an owner supplied and TWIZA
           accepted. It is not derived from anything and cannot be
           regenerated, so an uninstall that dropped it would throw away
           work somebody did rather than a cache (P17-B.2). */
        'ts_geo_alias',
        'ts_geo_postcode',
        /* schema 25 — how this store's orders were read, and under which
           mapping version. Append-only evidence that cannot be recomputed:
           re-deriving it later would produce today's reading of history,
           not the reading that was actually recorded (P17-B.1). */
        'ts_order_outcome',
        'ts_order_outcome_decision',
        'ts_order_line_assignment',
        /* schema 32 — why a line was allocated to whom, and to whom it
           was NOT: the refusals are the evidence that the safety
           machinery ran at all (P17-E4). */
        'ts_allocation_decision',
        /* schema 35 — a machine standing in a showroom. Retiring one keeps
           its key resolvable for every context it ever served; deleting
           the row would make those contexts unexplainable. */
        'ts_kiosk_device',
        /* schema 36 — the drawer, and what went into it. A till session is
           the only thing that can say whether the cash at a counter matched
           the sales rung on it; destroying one would leave nine months of
           counted days with nothing behind them. */
        'ts_till_session',
        'ts_till_movement',
        'ts_till_tender',
        'ts_pos_discount',

        /* v39 — badges. Business data: an assignment records that TWIZA
           said something about a product, and an attestation records who
           stood behind a claim and when it was withdrawn. Dropping either
           would erase the answer to « who said this was certified ». */
        'ts_badge',
        'ts_badge_lang',
        'ts_badge_assignment',
        'ts_badge_attestation',
        /* v40 — the truth rules: TWIZA decided that a partner declaring it
           does not make what it supplies must name who does. Which rule, at
           what strength, from when. An uninstall must not erase the record
           that a refusal had a reason. */
        'ts_partner_kind_rule',
        /* v42 — CPS §16-2 and R8. A record that somebody decided a word may
           not be inherited, or that a product does not take it. An exclusion
           changes what a customer can find, so the decision outlives an
           uninstall. */
        'ts_taxonomy_word',
        'ts_taxonomy_exclusion',
        /* v43 — where each main tag (وسم) stands as a door. A merchandising
           decision somebody took; switched off, never deleted, and kept
           across an uninstall like the badges it sits beside. */
        'ts_tag_placement',
        /* v45 — commission, recorded only (ADR-292). An agreement is what TWIZA
           signed; an accrual is what it owes under it. Both outlive an
           uninstall: « why was this partner paid that » must keep an answer. */
        'ts_commission_agreement',
        'ts_commission_accrual',
        /* v46 — what the seven roles share (ADR-300): a conversation with
           TWIZA, a problem reported, and until when each person read the
           news. A message said stays said, uninstall or not. */
        'ts_partner_thread',
        'ts_partner_thread_message',
        'ts_partner_notice_seen',
        /* v47 — a partner's own declarations and the documents TWIZA gives
           it (ADR-301). A declaration is evidence; a document is what TWIZA
           published. Both outlive an uninstall. */
        'ts_partner_declaration',
        'ts_partner_document',
        /* v49 — a référenceur's producer files (ADR-305): what was sent,
           and what TWIZA decided about it. Outlives an uninstall, because a
           referral bonus is paid on it. */
        'ts_referral_submission',
        /* v50 — a supplier's answers to supply requests (ADR-306). Evidence of
           what was said and when; outlives an uninstall. */
        'ts_assignment_response',
        /* v51 — a showroom partner's shelf counts and restock requests
           (ADR-307): what it found and asked for, and what TWIZA did. */
        'ts_point_count',
        'ts_point_count_line',
        'ts_point_restock',
        'ts_point_restock_line',
        /* v52 — an agrégateur's network (ADR-308): who it works with, as
           TWIZA verified it, and every link ended with its reason. */
        'ts_partner_network',
        /* v53 — who makes an intermediary's products, as declared with its
           proof (ADR-309). Evidence; outlives an uninstall. */
        'ts_offer_maker_declaration',
        /* v54 — a product put out to producers (ADR-310): who was asked,
           and what each answered. Evidence of the terms offered. */
        'ts_supply_call',
        'ts_supply_call_recipient',
        'ts_supply_call_answer',
        /* v55 — a producer's request for an advance (ADR-312): what it
           asked, what TWIZA decided, paid and deducted. Evidence of money. */
        'ts_advance_request',
        /* v56 — what a production unit declares (ADR-314): its workshop,
           and its floor price per offer. Evidence of what was declared. */
        'ts_partner_workplace_declaration',
        'ts_offer_floor_declaration',
        /* v57 — a revendeur's selling link, and the orders it brought
           (ADR-315). Evidence of what a commission was earned on. */
        'ts_seller_link',
        'ts_order_attribution',
        /* v58 — a producer's speciality, declared then checked (ADR-318). */
        'ts_speciality_declaration',
        /* v61 — a point's weekly hours, proposed then applied (ADR-322). */
        'ts_point_hours_request',
        /* v62 — a main tag inherited from a rayon, with exceptions (ADR-323). */
        'ts_tag_rule',
        'ts_tag_product_override',
        'ts_tag_inherited',
    ];

    /**
     * Tables introduced by each schema version, so a failed upgrade can roll
     * back exactly the tables that upgrade created and nothing else.
     *
     * @var array<string, string[]>
     */
    public const TABLES_BY_SCHEMA_VERSION = [
        '1' => [SchemaVersionRepository::TABLE],
        '2' => [
            'ts_geo_region',
            'ts_geo_region_lang',
            'ts_geo_province',
            'ts_geo_province_lang',
            'ts_geo_city',
            'ts_geo_city_lang',
            'ts_cooperative',
            'ts_cooperative_lang',
        ],
        '3' => [
            'ts_sales_point',
            'ts_sales_point_lang',
            'ts_sales_point_hours',
            'ts_storage_location',
            'ts_storage_location_lang',
        ],
        '4' => [
            'ts_cooperative_product_offer',
            'ts_offer_price_history',
        ],
        '5' => [
            'ts_stock_batch',
            'ts_stock_movement',
        ],
        '6' => [
            'ts_stock_shipment',
            'ts_stock_shipment_item',
            'ts_receiving_session',
            'ts_receiving_line',
            'ts_quality_inspection',
            'ts_quality_inspection_finding',
        ],
        '7' => [
            'ts_cart_context',
            'ts_cart_item_plan',
            'ts_order_context',
            'ts_order_context_failure',
        ],
        /* Schema 8 adds COLUMNS to schema-7 tables rather than new tables.
           An empty list is the honest entry: there is nothing new to create,
           and inventing a table to keep the shape tidy would be a lie the
           installer would then act on. */
        '8' => [],
        '9' => [
            'ts_stock_reservation',
            'ts_stock_reservation_item',
            'ts_batch_allocation',
        ],
        '10' => [
            'ts_order_fulfillment',
            'ts_fulfillment_item',
            'ts_fulfillment_allocation',
        ],
        '11' => [
            'ts_replenishment_policy',
            'ts_replenishment_need',
            'ts_replenishment_request',
            'ts_replenishment_request_item',
            'ts_replenishment_shipment_link',
            'ts_shipment_remainder_closure',
        ],
        '12' => [
            'ts_settlement_period',
            'ts_settlement_statement',
            'ts_settlement_line',
            'ts_settlement_adjustment',
            'ts_settlement_payment',
        ],
        '13' => [
            'ts_cancellation_case',
            'ts_return_authorization',
            'ts_customer_return',
            'ts_customer_return_item',
            'ts_return_inspection',
            'ts_return_inspection_finding',
            'ts_settlement_reversal',
        ],
        '14' => [
            'ts_stock_parity_snapshot',
        ],
        '15' => [
            'ts_stock_publication',
            'ts_stock_publication_line',
        ],
        '16' => [
            'ts_stock_publication_recovery',
        ],
        '17' => [
            'ts_cooperative_user',
            'ts_ssp_audit_event',
        ],
        /* Schema 18 adds a COLUMN and an INDEX to a schema-17 table rather than
           a new table — the cardinality rule the product owner decided in SSP-2
           (ADR-211). An empty list is the honest entry, as it was for schema 8:
           there is nothing new to create, and inventing a table to keep the
           shape tidy would be a lie the installer would then act on. */
        '18' => [],
        /* Schema 19 — the cooperative offer revision, the first table a
           cooperative writes to (SSP-3B, ADR-213). */
        '19' => [
            'ts_cooperative_product_offer_revision',
        ],
        /* Schema 20 adds a nullable COLUMN to a schema-4 table — the price
           history gains provenance for the revision an operational price came
           from (SSP-4, ADR-219). An empty list is the honest entry, as it was
           for schema 8 and schema 18: there is nothing new to create, and
           inventing a table to keep the shape tidy would be a lie the
           installer would then act on. */
        '20' => [],
        /* Schema 21 — the cooperative product proposal (SSP-5, ADR-207). */
        '21' => [
            'ts_product_proposal',
        ],
        /* Schema 22 — the real allocation opportunity record (P17-B, ADR-225).
           Three tables, because a header, its candidate snapshots and its
           shadow recommendations have different lifetimes and different
           cardinalities; folding them into one row would mean storing a
           candidate list as opaque text nobody can query. */
        '22' => [
            'ts_allocation_opportunity',
            'ts_allocation_candidate',
            'ts_allocation_shadow',
        ],
        /* Schema 23 — the vendor foundation (SSP-2B, ADR-229…232). Three
           SPARSE tables: an empty capability table means every cooperative
           is on marketplace terms, which is the truth and the goal. */
        '23' => [
            'ts_cooperative_capability',
            'ts_cooperative_category',
            'ts_cooperative_profile_change',
        ],
        /* Schema 24 — the geography resolver's reference (P17-B.2, ADR-238).
           Two tables, both EMPTY until an owner-accepted dataset is imported.
           They do not replace the schema-2 region/province/city model; they
           are the missing bridge from a typed address into it. */
        '24' => [
            'ts_geo_alias',
            'ts_geo_postcode',
        ],
        /* Schema 25 — the order outcome log (P17-B.1, ADR-242…244). ONE
           table, append-only, and empty on arrival: eight of this store's
           31 order states still await an owner decision, so nothing is
           backfilled under a mapping version that is about to change. */
        '25' => [
            'ts_order_outcome',
        ],
        /* Schema 26 — structured cancellation decisions (P17-B.1R, ADR-247).
           ONE table, append-only, empty on arrival: 156 historical orders sit
           in the governed states and none records why, so none is classified. */
        '26' => [
            'ts_order_outcome_decision',
        ],
        /* Schema 27 — order-line seller assignment (P17-D0, ADR-249).
           ONE table, empty on arrival: the 602 historical orders are never
           assigned a cooperative, because every available signal would be a
           guess wearing an assignment's provenance. */
        '27' => [
            'ts_order_line_assignment',
        ],
        /* Schema 28 — assignment-time snapshot capture (P17-D2, ADR-252).
           NO TABLE. Four nullable columns on `ts_order_line_assignment`,
           because an assignment row already IS one decision and the terms it
           was made under belong to that row and can never outlive it. */
        '28' => [],
        /* Schema 29 — lead-time absence becomes NULL (P17-D2.1, ADR-254).
           NO TABLE. Six columns across three tables stop being NOT NULL
           DEFAULT 0, so a cooperative that declared nothing is no longer
           stored identically to one promising same-day work. */
        '29' => [],
        /* Schema 30 — which employee may operate which sales point
           (P17-D6). Cooperative tenancy has been first-class since SSP-1;
           sales-point tenancy did not exist at all, so `ReceivingSession
           Service::start()` could ask nothing beyond "is the employee id
           greater than zero". */
        '30' => [
            'ts_sales_point_user',
        ],
        /* Schema 31 — who is expected to carry out the fulfilment
           (P17-D6.1, ADR-264). NO TABLE. Three nullable columns on the
           offer, its revision and the assignment — the same three places
           `default_supply_mode` already lives, because it is the same kind
           of fact: a reviewed commercial term that must not change what a
           past assignment meant. */
        '31' => [],
        /* Schema 32 — the operational allocation decision record
           (P17-E4). Which approved policy made an assignment
           authoritative, on what evidence, and whether anybody was
           actually passed over. Records refusals as well as commits. */
        '32' => [
            'ts_allocation_decision',
        ],
        /* Schema 33 — partner kind. THE FIRST SCHEMA VERSION THAT OWNS NO
           TABLE: it adds one column to ts_cooperative, because 196 public
           pages were calling every partner a cooperative and 76 of them had
           never said they were one. The empty list is the honest entry — the
           registry maps versions to the tables they introduce, and this one
           introduces none. Leaving 33 out entirely would make the map stop at
           32 while SCHEMA_VERSION says 33, which is the drift the map exists
           to catch. */
        '33' => [],
        /* Schema 34 — the second version that owns no table, and the first
           that REMOVES something: ts_receiving_line.decision_status, written
           once with a default, read by nobody, and named after a decision it
           never held. */
        '34' => [],
        /* Schema 35 — the kiosk device registry (P18). The first table this
           module has added since schema 32, and the one entry in
           `SalesPointRepository::salesPointUsage()` that sat COMMENTED OUT
           through fifteen phases waiting for it. `ts_cart_context` has held
           a `kiosk_device_id` since P8 and a diagnostic has refused a kiosk
           context without one for just as long; what was missing was any
           statement of which devices exist. */
        '35' => [
            'ts_kiosk_device',
        ],
        /* schema 36 — POS-CASH-1. The counter already asserted, through
           `validateOrder()`, that money had been received on every sale; the
           module verified none of it. These two tables are that claim being
           owned rather than merely made. */
        '36' => [
            'ts_till_session',
            'ts_till_movement',
        ],
        /* POS-CASH-5 (D-4). One row per PART of a payment. « Mixed » is
           not a method — it is a count of these — and only the cash
           ones reach the drawer. */
        '37' => [
            'ts_till_tender',
        ],
        /* POS-CASH-6 (D-5). Who decided, and why. The cart rule makes
           the order charge less; this makes it attributable. */
        '38' => [
            'ts_pos_discount',
        ],
        /* Badges. A catalogue, its words, what carries what, and the
           attestation a claim needs before a customer sees it. */
        '39' => [
            'ts_badge',
            'ts_badge_lang',
            'ts_badge_assignment',
            'ts_badge_attestation',
        ],

        /* The two truth rules and the dial that says how hard each bites. */
        '40' => [
            'ts_partner_kind_rule',
        ],

        /* EMPTY ON PURPOSE. Schema 41 adds `minimum_accepted_price` to an
           existing table and creates none, so a rollback of 41 must drop
           NOTHING. The entry exists rather than being absent because this map
           is also read as the list of schema versions: a missing key reads as
           a gap, and a gap is the defect this map is checked for. */
        '41' => [],

        /* CPS §16-2 and R8 — the one flag with teeth, and the exclusion. */
        '42' => [
            'ts_taxonomy_word',
            'ts_taxonomy_exclusion',
        ],

        /* The main tags (أوسمة) — where each one is offered. */
        '43' => [
            'ts_tag_placement',
        ],

        /* Schema 44 — no table: two columns that make the three partner roles
           of Profils Twiza.xlsx which supply nothing readable — who referred a
           partner, and which partner runs a sales point. */
        '44' => [],

        /* Commission, recorded only (ADR-292). */
        '45' => [
            'ts_commission_agreement',
            'ts_commission_accrual',
        ],

        /* What the seven partner roles share (ADR-300). */
        '46' => [
            'ts_partner_thread',
            'ts_partner_thread_message',
            'ts_partner_notice_seen',
        ],

        /* Profile, documents, activity (ADR-301). The bank columns are on
           ts_cooperative. */
        '47' => [
            'ts_partner_declaration',
            'ts_partner_document',
        ],

        /* Schema 48 — no table: `ts_product_proposal.proposed_maker_name`,
           who makes what a revendeur or an agrégateur proposes. */
        '48' => [],

        /* A référenceur's producer files (ADR-305). */
        '49' => [
            'ts_referral_submission',
        ],

        /* A supplier's answers to supply requests (ADR-306). */
        '50' => [
            'ts_assignment_response',
        ],

        /* A showroom partner's shelf counts and restock requests (ADR-307). */
        '51' => [
            'ts_point_count',
            'ts_point_count_line',
            'ts_point_restock',
            'ts_point_restock_line',
        ],

        /* An agrégateur's producers (ADR-308); `purpose` on the producer file. */
        '52' => [
            'ts_partner_network',
        ],

        /* Who makes an intermediary's products, with proof (ADR-309). */
        '53' => [
            'ts_offer_maker_declaration',
        ],

        /* A product put out to producers, and their answers (ADR-310). */
        '54' => [
            'ts_supply_call',
            'ts_supply_call_recipient',
            'ts_supply_call_answer',
        ],

        /* A producer asks for an advance (ADR-312). */
        '55' => [
            'ts_advance_request',
        ],

        /* A production unit's workshop and floor prices (ADR-314). */
        '56' => [
            'ts_partner_workplace_declaration',
            'ts_offer_floor_declaration',
        ],

        /* A revendeur's selling link (ADR-315). */
        '57' => [
            'ts_seller_link',
            'ts_order_attribution',
        ],

        /* A producer's speciality, declared then checked (ADR-318). */
        '58' => [
            'ts_speciality_declaration',
        ],

        /* Schema 59 — no table: three columns on ts_supply_call_answer, an
           answer an employee recorded for a producer (ADR-320). */
        '59' => [],

        /* Schema 60 — no table: an agrégateur's offer names a producer of its
           network (maker_partner_id on the declaration and the offer), and
           the proof becomes optional for it (ADR-321). */
        '60' => [],

        /* A point's weekly hours, proposed by its partner (ADR-322). */
        '61' => [
            'ts_point_hours_request',
        ],

        /* A main tag inherited from a rayon, with manual exceptions (ADR-323). */
        '62' => [
            'ts_tag_rule',
            'ts_tag_product_override',
            'ts_tag_inherited',
        ],
    ];

    /** @var \Db */
    private $db;

    /** @var string */
    private $sqlDir;

    /** @var string[] */
    private $errors = [];

    public function __construct(string $sqlDir, ?\Db $db = null)
    {
        $this->sqlDir = rtrim($sqlDir, '/');
        $this->db = $db ?: \Db::getInstance();
    }

    /** @return string[] */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Apply sql/install.sql.
     *
     * Idempotent: the file uses CREATE TABLE IF NOT EXISTS, and tables that
     * already exist are journalled as *adopted* so they are never rolled back.
     */
    public function install(InstallJournal $journal): bool
    {
        $file = $this->sqlDir . '/install.sql';

        if (!is_file($file)) {
            $this->errors[] = sprintf('Schema file is missing: %s', basename($file));

            return false;
        }

        /* Snapshot which owned tables existed BEFORE we touch anything. */
        $preExisting = [];
        foreach (self::OWNED_TABLES as $table) {
            if ($this->tableExists($table)) {
                $preExisting[$table] = true;
                $journal->recordAdopted(InstallJournal::KIND_TABLE, $table);
            }
        }

        $sql = file_get_contents($file);

        if ($sql === false || trim($sql) === '') {
            $this->errors[] = 'Schema file could not be read or is empty.';

            return false;
        }

        $sql = str_replace(
            [self::PREFIX_PLACEHOLDER, self::ENGINE_PLACEHOLDER],
            [_DB_PREFIX_, _MYSQL_ENGINE_],
            $sql
        );

        foreach ($this->splitStatements($sql) as $statement) {
            try {
                if (!$this->db->execute($statement)) {
                    $this->errors[] = sprintf(
                        'Schema statement failed: %s | MySQL: %s',
                        $this->describeStatement($statement),
                        $this->db->getMsgError()
                    );

                    /* Journal BEFORE returning. A statement that fails half way
                       through the file leaves the tables created before it in
                       place, and the failed-install rollback drops exactly what
                       this journal reports — so returning without recording
                       them would strand them in the database. */
                    $this->journalNewlyCreated($journal, $preExisting);

                    return false;
                }
            } catch (\Throwable $e) {
                $this->errors[] = sprintf(
                    'Schema statement threw: %s | %s',
                    $this->describeStatement($statement),
                    $e->getMessage()
                );

                $this->journalNewlyCreated($journal, $preExisting);

                return false;
            }
        }

        $this->journalNewlyCreated($journal, $preExisting);

        /* Verify the end state rather than trusting the statements. */
        foreach (self::OWNED_TABLES as $table) {
            if (!$this->tableExists($table)) {
                $this->errors[] = sprintf('Expected table "%s" does not exist after installation.', $table);

                return false;
            }
        }

        return true;
    }

    /**
     * Record, as CREATED, every owned table that exists now but did not before.
     *
     * Called on **every** exit path of install() — success, statement failure
     * and throw — because the failed-install rollback drops precisely what the
     * journal reports. Recording only on success meant a mid-file failure
     * journalled nothing, so the rollback dropped nothing and the tables the
     * attempt had already created were stranded.
     *
     * Idempotent: `recordCreated()` is called once per table, and calling this
     * twice for the same table would be a journal duplicate rather than a
     * second DROP, but the early returns make that impossible anyway.
     *
     * @param array<string, bool> $preExisting tables present before the attempt
     */
    private function journalNewlyCreated(InstallJournal $journal, array $preExisting): void
    {
        foreach (self::OWNED_TABLES as $table) {
            if (isset($preExisting[$table])) {
                continue;
            }

            if ($this->tableExists($table) && !$journal->wasCreated(InstallJournal::KIND_TABLE, $table)) {
                $journal->recordCreated(InstallJournal::KIND_TABLE, $table);
            }
        }
    }

    /**
     * Drop ONLY tables this install attempt created. Used exclusively by the
     * failed-install rollback path — never by uninstall.
     *
     * Each name is validated against OWNED_TABLES, so a corrupted journal
     * cannot be turned into an arbitrary DROP.
     */
    public function dropCreatedTable(string $table): bool
    {
        if (!in_array($table, self::OWNED_TABLES, true)) {
            $this->errors[] = sprintf('Refused to drop unknown table "%s".', $table);

            return false;
        }

        if (!preg_match('/^[a-z0-9_]+$/', $table)) {
            $this->errors[] = sprintf('Refused to drop malformed table name "%s".', $table);

            return false;
        }

        try {
            return (bool) $this->db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . bqSQL($table) . '`');
        } catch (\Throwable $e) {
            $this->errors[] = sprintf('Rollback drop failed for "%s": %s', $table, $e->getMessage());

            return false;
        }
    }

    public function tableExists(string $tableWithoutPrefix): bool
    {
        $full = _DB_PREFIX_ . $tableWithoutPrefix;

        return (bool) $this->db->executeS('SHOW TABLES LIKE \'' . pSQL($full) . '\'');
    }

    /**
     * Owned tables currently present — the retained-schema report.
     *
     * @return string[]
     */
    public function retainedTables(): array
    {
        $retained = [];

        foreach (self::OWNED_TABLES as $table) {
            if ($this->tableExists($table)) {
                $retained[] = $table;
            }
        }

        return $retained;
    }

    /**
     * Split a SQL file into statements, ignoring comments and blank lines.
     *
     * @return string[]
     */
    private function splitStatements(string $sql): array
    {
        /* Strip /* *\/ block comments, which this file uses for its header. */
        $sql = preg_replace('!/\*.*?\*/!s', '', $sql);

        $statements = [];

        foreach (explode(';', (string) $sql) as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '') {
                continue;
            }

            $statements[] = $chunk;
        }

        return $statements;
    }

    /** First 80 characters of a statement, for error messages. */
    private function describeStatement(string $statement): string
    {
        $flat = preg_replace('/\s+/', ' ', $statement);
        $flat = (string) $flat;

        return strlen($flat) > 80 ? substr($flat, 0, 77) . '...' : $flat;
    }
}
