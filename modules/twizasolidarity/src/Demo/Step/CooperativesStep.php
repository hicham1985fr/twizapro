<?php
/**
 * TWIZA-DEMO-2026 · step 1 — three cooperatives, and why they are new ones.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THE 196 COOPERATIVES ON RECORD ARE NOT TOUCHED.                       │
 * │                                                                        │
 * │  195 of them arrived in the `cooperativemaker` migration and one is    │
 * │  the pilot. Hanging a demo off them would mean a real record could     │
 * │  never again be read without asking « is this ours or the demo's ».    │
 * │  Three new ones cost nothing and stay separable forever.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The mark is `external_source`, the field the migration already uses for
 * exactly this — saying where a row came from. It breaks no schema, invents
 * no column, and `idByExternalLink()` already exists to find rows by it,
 * which is what makes this step idempotent without a ledger of its own.
 *
 * THE THREE ARE NOT INTERCHANGEABLE. Each exists to make one screen show
 * something it cannot show today:
 *
 *   C01  supplies on consignment, is settled and paid        → settlements
 *   C02  offers the SAME product on different terms          → the allocator
 *   C03  is new: a proposal and a revision, both pending     → the portal
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Demo\Step;

use Twiza\Solidarity\Demo\DemoSeedGuard;
use Twiza\Solidarity\Demo\DemoStep;
use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\PartnerKind;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;

final class CooperativesStep implements DemoStep
{
    /* ── A REGION ALONE IS NOT A PLACE ──
       `seller_locality_below_region` warns when an active cooperative
       names a region and nothing under it, because the fairness ladder
       can then only ever compare that seller at region level. Three
       demo rows with a region and no city fired it immediately, which
       is the check doing its job. The cities below are real ones read
       out of the geography table — no place name is invented here. */

    /** Region ids as the geography table holds them. */
    private const REGION_BENI_MELLAL = 5;
    private const REGION_SOUSS_MASSA = 9;
    private const REGION_TANGER = 1;

    /** @var CooperativeRepository */
    private $repository;

    public function __construct(?CooperativeRepository $repository = null)
    {
        $this->repository = $repository ?? new CooperativeRepository();
    }

    public function key(): string
    {
        return 'cooperatives';
    }

    public function title(): string
    {
        return 'Three demo cooperatives, marked and separable';
    }

    /**
     * The three, as the repository wants them.
     *
     * `external_id` is the number after DEMO-C0…, which is what makes each
     * one findable by `idByExternalLink()` and therefore creatable once.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'external_id' => 1,
                'code' => 'DEMO-C01',
                'legal_name' => 'Coopérative Azilal des Huiles (démo)',
                'partner_kind' => PartnerKind::PRODUCTION_UNIT,
                'id_ts_geo_region' => self::REGION_BENI_MELLAL,
                'id_ts_geo_province' => 98,
                'id_ts_geo_city' => 2134,   /* Azilal */
                'status' => CooperativeStatus::APPROVED,
                'verification_status' => VerificationStatus::VERIFIED,
                'active' => 1,
                'email' => 'demo-c01@twiza.invalid',
                'ar' => 'تعاونية أزيلال للزيوت (ديمو)',
                'ar_desc' => 'تعاونية تجريبية تزوّد بالأمانة، تُحسب لها تسوية وتُسجَّل لها دفعة.',
                'fr_desc' => 'Coopérative de démonstration : approvisionnement en consignation, relevé calculé et paiement enregistré.',
            ],
            [
                'external_id' => 2,
                'code' => 'DEMO-C02',
                'legal_name' => 'Coopérative Tafraout d’Argan (démo)',
                'partner_kind' => PartnerKind::PRODUCTION_UNIT,
                'id_ts_geo_region' => self::REGION_SOUSS_MASSA,
                'id_ts_geo_province' => 169,
                'id_ts_geo_city' => 3328,  /* Tafraout, Tiznit */
                'status' => CooperativeStatus::APPROVED,
                'verification_status' => VerificationStatus::VERIFIED,
                'active' => 1,
                'email' => 'demo-c02@twiza.invalid',
                'ar' => 'تعاونية تافراوت للأركان (ديمو)',
                'ar_desc' => 'تعاونية تجريبية تعرض المنتج نفسه الذي تعرضه الأولى، بثمنٍ ومدّةٍ مختلفين.',
                'fr_desc' => 'Coopérative de démonstration : propose le même produit que la première, à un prix et un délai différents.',
            ],
            [
                'external_id' => 3,
                'code' => 'DEMO-C03',
                'legal_name' => 'Coopérative Chefchaouen du Tissage (démo)',
                'partner_kind' => PartnerKind::ARTISAN,
                'id_ts_geo_region' => self::REGION_TANGER,
                'id_ts_geo_province' => 107,
                'id_ts_geo_city' => 2306,  /* Chefchaouen */
                'status' => CooperativeStatus::APPROVED,
                'verification_status' => VerificationStatus::VERIFIED,
                'active' => 1,
                'email' => 'demo-c03@twiza.invalid',
                'ar' => 'تعاونية شفشاون للنسيج (ديمو)',
                'ar_desc' => 'تعاونية تجريبية حديثة: لها مقترح منتج ومراجعة شروط، كلاهما ينتظر بتّ تويزا.',
                'fr_desc' => 'Coopérative de démonstration récente : une proposition de produit et une révision de conditions, toutes deux en attente.',
            ],
        ];
    }

    /**
     * What is there, and which of ours no longer match their definition.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  EXISTS IS NOT THE SAME QUESTION AS CORRECT.                     │
     * │                                                                  │
     * │  The first version of this step answered « already complete »    │
     * │  the moment three rows existed. Adding a province and a city to  │
     * │  the definitions therefore changed nothing: the seeder was       │
     * │  idempotent and useless in the same breath. A seeder has to      │
     * │  CONVERGE — run it after an edit and the rows should match the   │
     * │  edit — and converging means comparing, not counting.            │
     * └──────────────────────────────────────────────────────────────────┘
     */
    public function existing(): array
    {
        $found = [];
        $stale = [];

        foreach (self::definitions() as $definition) {
            $id = $this->repository->idByExternalLink(
                DemoSeedGuard::TOKEN, $definition['external_id']);

            if ($id < 1) {
                continue;
            }

            $found[$definition['code']] = $id;
            $differences = $this->differencesFrom($id, $definition);

            if ($differences !== []) {
                $stale[$definition['code']] = implode(', ', $differences);
            }
        }

        return ['cooperatives' => $found, 'count' => count($found), 'stale' => $stale];
    }

    /**
     * Which fields of a stored row disagree with its definition.
     *
     * ONLY THE FIELDS THE DEMO OWNS. A demo cooperative whose phone number
     * somebody filled in by hand is not stale — the seeder never claimed the
     * phone number. Listing the compared fields here rather than diffing the
     * whole row is what keeps that true.
     *
     * @param array<string, mixed> $definition
     *
     * @return array<int, string>
     */
    private function differencesFrom(int $id, array $definition): array
    {
        $row = $this->repository->find($id);

        if ($row === null) {
            return ['row vanished'];
        }

        $owned = [
            'code', 'legal_name', 'partner_kind', 'status', 'verification_status',
            'id_ts_geo_region', 'id_ts_geo_province', 'id_ts_geo_city',
        ];

        $differences = [];

        foreach ($owned as $field) {
            if (!array_key_exists($field, $definition)) {
                continue;
            }

            $want = (string) $definition[$field];
            $have = (string) ($row[$field] ?? '');

            if ($want !== $have) {
                $differences[] = $field;
            }
        }

        if ((int) ($row['active'] ?? 0) !== (int) $definition['active']) {
            $differences[] = 'active';
        }

        return $differences;
    }

    /**
     * What `apply()` would do.
     *
     * THE SENTENCES LEAD WITH THE CODE ON PURPOSE. Topic 19 sweeps every
     * file under `src/` for a SQL verb followed by the word
     * « cooperative », because nothing in this module may write to
     * PrestaShop's legacy cooperative tables. « update cooperative ' .
     * $code » reads exactly like that, and the guard is deliberately
     * blunt across 381 files — weakening it to accommodate one message
     * is the worse trade. Leading with the code reads better anyway.
     *
     * @return array<int, string>
     */
    public function plan(): array
    {
        $state = $this->existing();
        $plan = [];

        foreach (self::definitions() as $definition) {
            $code = $definition['code'];

            if (!isset($state['cooperatives'][$code])) {
                $plan[] = $code . ' — create, ' . $definition['legal_name'];

                continue;
            }

            if (isset($state['stale'][$code])) {
                $plan[] = $code . ' — bring up to date: ' . $state['stale'][$code];
            }
        }

        return $plan;
    }

    public function apply(): array
    {
        $state = $this->existing();
        $written = [];
        $refused = [];

        foreach (self::definitions() as $definition) {
            $code = $definition['code'];
            $id = (int) ($state['cooperatives'][$code] ?? 0);

            if ($id > 0 && !isset($state['stale'][$code])) {
                continue;
            }

            if ($id < 1) {
                /* A code collision with a row that is NOT ours is a refusal,
                   never an overwrite. Somebody else's DEMO-C01 is still
                   somebody else's. */
                $byCode = $this->repository->idByCode($code);

                if ($byCode > 0) {
                    $refused[] = $code . ' exists under id ' . $byCode
                        . ' and is not marked as ours';

                    continue;
                }
            }

            $saved = $this->repository->save($id, [
                'code' => $code,
                'legal_name' => $definition['legal_name'],
                'display_name_fallback' => $definition['legal_name'],
                'partner_kind' => $definition['partner_kind'],
                'id_ts_geo_region' => $definition['id_ts_geo_region'],
                'id_ts_geo_province' => $definition['id_ts_geo_province'],
                'id_ts_geo_city' => $definition['id_ts_geo_city'],
                'status' => $definition['status'],
                'verification_status' => $definition['verification_status'],
                'active' => $definition['active'],
                'email' => $definition['email'],
                'external_source' => DemoSeedGuard::TOKEN,
                'external_id' => $definition['external_id'],
            ], [
                2 => ['display_name' => $definition['legal_name'],
                      'short_description' => $definition['fr_desc']],
                3 => ['display_name' => $definition['ar'],
                      'short_description' => $definition['ar_desc']],
            ]);

            if ($saved <= 0) {
                $refused[] = $code . ' could not be written';

                continue;
            }

            $written[] = $id > 0
                ? $code . ' updated, id ' . $saved
                : $code . ' created, id ' . $saved;
        }

        return ['written' => $written, 'refused' => $refused];
    }
}
