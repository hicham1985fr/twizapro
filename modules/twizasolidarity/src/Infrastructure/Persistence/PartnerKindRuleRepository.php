<?php
/**
 * TWIZA Solidarity — how hard each truth rule bites, read from the table.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY A TABLE AND NOT A CONSTANT.                                       │
 * │                                                                        │
 * │  Both rules ship as `block`, so a constant would behave identically     │
 * │  today. What a constant cannot do is arrive as `warn`: the next rule    │
 * │  will land on data that already fails it — 297 offers sit on partners   │
 * │  nobody has classified — and easing it in must be a decision somebody   │
 * │  takes in a screen, not a release somebody ships.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * FAIL CLOSED, AND HERE THAT MEANS `block`.
 *
 * A missing row does not disable a rule. `enforcementFor()` answers `block`
 * when it finds nothing, so a seed that failed refuses an approval rather than
 * permitting an unbacked claim — and the refusal is visible on the first
 * attempt, which is how somebody finds out the seed failed.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Db;
use Twiza\Solidarity\Domain\Cooperative\ProducerDisclosure;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerKindRuleRepository
{
    public const TABLE = 'ts_partner_kind_rule';

    /** A rule that applies whatever the partner is, or when there is none. */
    public const KIND_ANY = '';

    /** @var Db */
    private $db;

    public function __construct(?Db $db = null)
    {
        $this->db = $db ?: Db::getInstance();
    }

    /**
     * The enforcement in force for this rule and this kind.
     *
     * The exact kind wins; a row on KIND_ANY is the fallback; and no row at all
     * answers `block`. An inactive row is treated as absent, which is what
     * switching a rule off has to mean.
     */
    public function enforcementFor(string $ruleCode, string $partnerKind): string
    {
        if (!ProducerDisclosure::isValidRule($ruleCode)) {
            return ProducerDisclosure::ENFORCEMENT_BLOCK;
        }

        $table = _DB_PREFIX_ . self::TABLE;

        /* Ordered so the exact kind is read before the wildcard, in ONE query:
           two queries would let a race return the fallback after the exact row
           was written. */
        $rows = $this->db->executeS(
            'SELECT `partner_kind`, `enforcement`
               FROM `' . $table . '`
              WHERE `rule_code` = \'' . pSQL($ruleCode) . '\'
                AND `active` = 1
                AND `partner_kind` IN (\'' . pSQL($partnerKind) . '\', \'\')
              ORDER BY `partner_kind` = \'\' ASC'
        );

        if (!is_array($rows) || $rows === []) {
            return ProducerDisclosure::ENFORCEMENT_BLOCK;
        }

        $enforcement = (string) ($rows[0]['enforcement'] ?? '');

        /* A value nobody recognises is not a licence to proceed. */
        return ProducerDisclosure::isValidEnforcement($enforcement)
            ? $enforcement
            : ProducerDisclosure::ENFORCEMENT_BLOCK;
    }

    /** @return array<int, array<string, mixed>> every rule, for the screen */
    public function all(): array
    {
        $rows = $this->db->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
              ORDER BY `rule_code` ASC, `partner_kind` ASC');

        return is_array($rows) ? $rows : [];
    }
}
