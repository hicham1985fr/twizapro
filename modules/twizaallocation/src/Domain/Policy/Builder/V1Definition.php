<?php
/**
 * TWIZA Allocation — SOLIDARITY_V1, written as a definition (ADR-344).
 *
 * The frozen policy the owner approved (decisions E-A…E-E) becomes version 1
 * of the default policy. It is translated FROM ITS OWN PARAMETERS, never
 * retyped, so the definition and the code cannot say two different things:
 * the steps follow SolidarityV1Policy::choose() in its order, and a stage
 * that is off is a step that is absent.
 *
 * The engine that runs a definition (step 2) must reproduce V1's decisions
 * from this definition on every scenario and every observed opportunity.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Allocation\Domain\Policy\Builder;

use Twiza\Allocation\Domain\Policy\V1\SolidarityV1Policy;

final class V1Definition
{
    /** The code of the default policy — the one every order falls back on. */
    public const POLICY_CODE = 'solidarity-v1';

    public static function from(?SolidarityV1Policy $policy = null): PolicyDefinition
    {
        $policy = $policy ?? new SolidarityV1Policy();
        $p = $policy->parameters();
        $band = array_key_exists('badge_band', $p) ? (float) $p['badge_band'] : SolidarityV1Policy::BADGE_BAND_OFF;

        $coldStart = ['kind' => CriterionCatalogue::KIND_RANK, 'criterion' => 'cold_start',
            'params' => ['threshold' => (int) $p['cold_start_threshold']]];
        $fairness = ['kind' => CriterionCatalogue::KIND_RANK, 'criterion' => 'fairness',
            'params' => ['formula' => (string) $p['deficit_formula'], 'badge_band' => $band]];
        $locality = ['kind' => CriterionCatalogue::KIND_RANK, 'criterion' => 'locality'];

        $steps = [
            ['kind' => CriterionCatalogue::KIND_FILTER, 'criterion' => 'eligibility'],
            ['kind' => CriterionCatalogue::KIND_COLLAPSE, 'criterion' => 'one_per_partner'],
        ];

        /* E-D: fairness first, unless the measured alternative is set. */
        foreach (empty($p['locality_before_fairness'])
                     ? [$coldStart, $fairness, $locality] : [$locality, $coldStart, $fairness] as $step) {
            $steps[] = $step;
        }

        if (!empty($p['use_lead_time'])) {
            $steps[] = ['kind' => CriterionCatalogue::KIND_RANK, 'criterion' => 'lead_time'];
        }

        if (!empty($p['use_capacity_margin'])) {
            $steps[] = ['kind' => CriterionCatalogue::KIND_RANK, 'criterion' => 'capacity_margin'];
        }

        /* E-E: least recently allocated, then the stable hash, salted with
           the policy version exactly as StableTieBreak::pick() is. */
        $steps[] = ['kind' => CriterionCatalogue::KIND_TIE_BREAK, 'criterion' => 'least_recently_allocated'];
        $steps[] = ['kind' => CriterionCatalogue::KIND_TIE_BREAK, 'criterion' => 'stable_hash',
            'params' => ['salt' => $policy->version()]];

        return PolicyDefinition::fromArray([
            'schema' => PolicyDefinition::SCHEMA,
            /* V1 abstains on an unknown (E-D): neither rewarded nor punished. */
            'missing_value' => PolicyDefinition::MISSING_NEUTRAL,
            'steps' => $steps,
        ]);
    }
}
