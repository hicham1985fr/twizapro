<?php
/**
 * TWIZA Solidarity — integrity of the SSP access model.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. SELECT ONLY. NOTHING HERE REPAIRS ANYTHING, AND   │
 * │  NO CALLER IS OFFERED AN AUTO-FIX.                                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Eight checks, and each one corresponds to a state that would be operationally
 * wrong rather than merely untidy. The temptation with a new subsystem is to
 * add a check per column; that inflates the count and teaches operators to
 * ignore the screen.
 *
 * The one to read first is `access_customer_multiple_active_memberships`. It
 * cannot happen through the back office, which refuses a second grant — but it
 * can happen through a direct database edit, and if it ever does, those
 * customers silently lose access, because the resolver refuses an ambiguous
 * customer rather than choosing (ADR-210). A refusal nobody can see is a
 * support ticket nobody can answer.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Cooperative\CooperativeStatus;
use Twiza\Solidarity\Domain\Cooperative\ExternalLink;
use Twiza\Solidarity\Domain\Cooperative\VerificationStatus;

final class AccessIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SEVERITY_WARNING = 'warning';
    private const SAMPLE_LIMIT = 5;

    /** @var \Db */
    private $db;

    public function __construct(?\Db $db = null)
    {
        $this->db = $db ?: \Db::getInstance();
    }

    /**
     * @return array<int, array{key:string, severity:string, count:int, sample:string, target:string}>
     */
    public function runAll(): array
    {
        if (!$this->tableExists(CooperativeUserRepository::TABLE)) {
            /* Before the schema-17 upgrade there is nothing to check, and
               reporting eight zeroes would suggest there was. */
            return [];
        }

        return [
            $this->customerMissing(),
            $this->cooperativeMissing(),
            $this->invalidRole(),
            $this->multipleActiveMemberships(),
            $this->activeMembershipToIneligibleCooperative(),
            $this->revokedButStillActive(),
            $this->grantWithoutEmployee(),
            $this->membershipNotReachable(),
            $this->auditEventsWithUnknownAction(),
            /* ── SSP-2 ── */
            $this->cardinalityGuardMissing(),
            $this->spaceControllerTrustsRequest(),
            $this->spaceSurfaceHasWriteAction(),
        ];
    }

    /* ═══════════════════════ SSP-2 checks ═══════════════════════ */

    /**
     * Is the cardinality rule still enforced by the database?
     *
     * The generated column and its unique index are what make "one live
     * membership per customer" true rather than merely intended (ADR-211). An
     * operator restoring a table from an older dump, or a hosting migration
     * that drops generated columns, would leave the application rule in place
     * and the guarantee gone — and nothing would look wrong until two
     * memberships existed and somebody was locked out.
     *
     * So the invariant checks for its own enforcement, not only for its
     * violations.
     */
    private function cardinalityGuardMissing(): array
    {
        $missing = 0;
        $sample = [];

        $columns = $this->db->executeS(
            'SHOW COLUMNS FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
             LIKE \'active_customer_key\'');

        if (!is_array($columns) || $columns === []) {
            ++$missing;
            $sample[] = 'active_customer_key';
        }

        $indexes = $this->db->executeS(
            'SHOW INDEX FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
             WHERE `Key_name` = \'uq_ts_cooperative_user_active\'');

        if (!is_array($indexes) || $indexes === []) {
            ++$missing;
            $sample[] = 'uq_ts_cooperative_user_active';
        } elseif ((int) $indexes[0]['Non_unique'] !== 0) {
            ++$missing;
            $sample[] = 'uq_ts_cooperative_user_active (not unique)';
        }

        return [
            'key' => 'access_cardinality_guard_missing',
            'severity' => self::SEVERITY_ERROR,
            'count' => $missing,
            'sample' => implode(', ', $sample),
            'target' => 'AdminTsCooperativeUsers',
        ];
    }

    /**
     * Does the cooperative-facing controller take a cooperative from the
     * request?
     *
     * The whole tenant boundary rests on the answer being no. A source check
     * rather than a data check, because this is the kind of defect that gets
     * introduced by a well-meaning edit and produces no bad row until somebody
     * exploits it.
     */
    private function spaceControllerTrustsRequest(): array
    {
        $offenders = [];

        /* The PUBLIC directory reads `id_cooperative` from the query string and
           must: it is how a visitor asks for one artisan's page rather than
           another's. That is not the thing this check exists to stop.

           The tenant boundary is about AUTHORITY — a logged-in vendor claiming
           to be a different cooperative and being believed. The directory
           grants nothing: it renders a name, a description and a product list
           that every visitor may already see, and it resolves no context at
           all. The guard below proves that rather than assuming it. */
        $public = ['cooperatives.php', 'cooperative.php'];

        foreach (self::sspSourceFiles() as $path) {
            if (!is_file($path)) {
                continue;
            }

            $code = self::stripComments((string) file_get_contents($path));

            if (in_array(basename($path), $public, true)) {
                /* Exempt from the request-parameter rule, and only while it
                   stays a page that decides nothing: the moment it resolves a
                   cooperative context or checks a membership, it is a portal
                   and the exemption is wrong. */
                foreach (['CooperativeContext', 'CooperativeAccessService',
                          'SspAudit', 'id_customer'] as $authority) {
                    if (strpos($code, $authority) !== false) {
                        $offenders[] = basename($path) . ' resolves ' . $authority;
                    }
                }

                continue;
            }

            if (preg_match('/Tools::getValue\s*\(\s*[\'"][^\'"]*cooperative/i', $code)
                || preg_match('/\$_(GET|POST|REQUEST|COOKIE)\s*\[\s*[\'"][^\'"]*cooperative/i', $code)) {
                $offenders[] = basename($path);
            }
        }

        return [
            'key' => 'access_space_trusts_request_cooperative',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', $offenders),
            'target' => 'AdminTsCooperativeUsers',
        ];
    }

    /**
     * Has an UNGOVERNED write control appeared on the cooperative surface?
     *
     * SSP-2 shipped a window and this check counted forms, because a form then
     * would have been the first sign somebody started writing before the phase
     * that governs writing arrived. That phase is SSP-3B, and it ships forms.
     *
     * The check is not retired — it is asked properly. A form is an offender
     * when it is not governed: no CSRF token, or a field outside the eight
     * terms a cooperative may propose. And the half that never depended on the
     * phase is unchanged: the controller must issue no SQL of its own,
     * whatever it renders (ADR-215).
     */
    private function spaceSurfaceHasWriteAction(): array
    {
        $offenders = [];

        $template = self::moduleBase() . '/views/templates/front/cooperativespace.tpl';

        if (is_file($template)) {
            /* Smarty comments stripped FIRST.

               Without this the check reports itself: the template's own header
               says "there is no <form>", and a scanner looking for `<form>`
               finds it there and calls the file an offender. Measured, not
               imagined — it fired on the first run.

               This is the fifth time this module has paid for the same defect
               class. Settlement, P14 refunds, P15 publication policy and P17's
               walker check each scanned their own prose before somebody
               stripped the comments (ADR-165). */
            $markup = preg_replace('/\{\*.*?\*\}/s', '', (string) file_get_contents($template));

            foreach ($this->ungovernedForms((string) $markup, 'cooperativespace.tpl') as $offender) {
                $offenders[] = $offender;
            }
        }

        /* Its partials too. A form moved into an include would otherwise
           leave the page looking clean while the door stayed open. */
        foreach ((array) glob(self::moduleBase() . '/views/templates/front/_*.tpl') as $partial) {
            $markup = preg_replace('/\{\*.*?\*\}/s', '',
                (string) file_get_contents((string) $partial));

            foreach ($this->ungovernedForms((string) $markup, basename((string) $partial)) as $offender) {
                $offenders[] = $offender;
            }
        }

        $controller = self::moduleBase() . '/controllers/front/cooperativespace.php';

        if (is_file($controller)) {
            $code = self::stripComments((string) file_get_contents($controller));

            /* DATABASE ACCESS, not method names.
             *
             * `->update(` also matches `$service->update(...)`, a domain
             * command SSP-5 added which reaches SQL only through a repository
             * that narrows it — the opposite of the defect this check exists
             * for. The controller must hold no Db handle and issue no
             * statement, and that is what is measured. */
            if (preg_match('/\b(INSERT\s+INTO|UPDATE\s+`|DELETE\s+FROM|SELECT\s+)\b/i', $code)
                || strpos($code, 'Db::getInstance') !== false
                || strpos($code, '->executeS(') !== false
                || strpos($code, '->getValue(') !== false
                || strpos($code, '->getRow(') !== false
                || strpos($code, 'pSQL(') !== false) {
                $offenders[] = 'cooperativespace.php';
            }
        }

        return [
            'key' => 'access_space_write_action_present',
            'severity' => self::SEVERITY_ERROR,
            'count' => count($offenders),
            'sample' => implode(', ', $offenders),
            'target' => 'AdminTsCooperativeUsers',
        ];
    }

    /**
     * Forms on the cooperative surface that are not governed.
     *
     * Ungoverned means one of two things, and both are the same failure with
     * different symptoms: the form carries no CSRF token, so a third-party page
     * can submit it; or it names an input outside the eight terms a cooperative
     * may propose, so something the policy never reviewed can arrive in a POST.
     *
     * @return string[]
     */
    private function ungovernedForms(string $markup, string $where): array
    {
        if (preg_match_all('/<form\b.*?<\/form>/is', $markup, $forms) === 0) {
            return [];
        }

        /* Every input the module's own surface is allowed to post. The eight
           terms, the action, the two identifiers and the token — nothing else
           has a reader on the other side. */
        $allowed = ['token', 'ts_revision_action', 'ts_offer_id', 'ts_revision_id'];

        /* P17-D7.1 — the four the dispatch form posts, reviewed here rather
           than exempted in the scanner. Each has a reader on the other
           side and none of them is an identity:

             ts_dispatch_key        the idempotency key minted at render
             ts_dispatch_offer_id   an offer id, re-scoped to the tenant
                                    server-side before it decides anything
             ts_dispatch_point_id   a destination, validated against the
                                    same predicate declare() uses
             ts_dispatch_quantity   units, refused below 1

           This check earned its keep: it caught all four the moment the
           form shipped. */
        $allowed = array_merge($allowed, ['ts_dispatch_key', 'ts_dispatch_offer_id',
            'ts_dispatch_point_id', 'ts_dispatch_quantity']);

        foreach (\Twiza\Solidarity\Domain\Offer\OfferTermsFingerprint::fields() as $field) {
            $allowed[] = 'ts_' . $field;
        }

        $offenders = [];

        foreach ($forms[0] as $index => $form) {
            $reasons = [];

            if (strpos($form, 'name="token"') === false) {
                $reasons[] = 'no CSRF token';
            }

            if (preg_match_all('/name="([a-z0-9_]+)"/i', $form, $names) > 0) {
                foreach (array_unique($names[1]) as $name) {
                    if (!in_array($name, $allowed, true)) {
                        $reasons[] = 'unreviewed field ' . $name;
                    }
                }
            }

            if ($reasons !== []) {
                $offenders[] = $where . ' form#' . ($index + 1) . ' (' . implode(', ', $reasons) . ')';
            }
        }

        return $offenders;
    }

    /** @return string[] */
    private static function sspSourceFiles(): array
    {
        $base = self::moduleBase();

        return array_merge(
            (array) glob($base . '/controllers/front/*.php'),
            (array) glob($base . '/src/Application/Access/*.php')
        );
    }

    private static function moduleBase(): string
    {
        return dirname(__DIR__, 3);
    }

    private static function stripComments(string $source): string
    {
        $out = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $out .= is_array($token) ? $token[1] : $token;
        }

        return $out;
    }

    /* ═══════════════════════ The checks ═══════════════════════ */

    /**
     * A membership nobody can sign in to.
     *
     * ┌──────────────────────────────────────────────────────────────────┐
     * │  A TENANT LINK IS NOT AN ACCOUNT, AND THIS IS THE DIFFERENCE.    │
     * └──────────────────────────────────────────────────────────────────┘
     *
     * 194 of the 196 memberships pointed at a customer whose address ended
     * in `.invalid` — the TLD reserved so that nothing can ever resolve —
     * with `active = 0`. Every other check on this screen passed on those
     * rows, because the row itself was perfect: the customer existed, the
     * cooperative existed, the role was valid, an employee had granted it.
     *
     * A WARNING and not an error. Nothing is corrupt — this is work that
     * has not been done yet, and it goes down by one every time somebody
     * is invited.
     *
     * A DEMO ACCOUNT IS NOT COUNTED, and the reason is in the query.
     */
    private function membershipNotReachable(): array
    {
        /* ── AN UNREACHABLE MAILBOX IS NOT ALWAYS AN UNREACHABLE ACCOUNT ──
           This reported three memberships that had just been signed in to.
           The 193 real ones are `.invalid` AND `active = 0` and nobody can
           reach them; the demo's three are `.invalid` because nothing must
           ever be deliverable from this environment, and their password is
           handed over by `cli/demo-seed.php --credentials` rather than by
           mail. For those, an address that cannot receive is the point.

           Named rather than exempted: the condition is the demo mark on the
           customer, which is a deliberate act somebody had to perform. A
           membership that is genuinely unreachable still counts, demo or
           not, when the CUSTOMER is inactive — so that half of the test is
           left applying to everybody. */
        $demo = '\'' . pSQL(ExternalLink::SOURCE_DEMO) . '\'';

        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = u.`id_customer`
                 WHERE u.`active` = 1 AND u.`revoked_at` IS NULL
                   AND c.`deleted` = 0
                   AND (c.`active` = 0
                        OR ((c.`email` LIKE \'%.invalid\'
                             OR c.`email` LIKE \'%.test\'
                             OR c.`email` LIKE \'%.example\'
                             OR c.`email` LIKE \'%.localhost\')
                            AND COALESCE(c.`company`, \'\') <> ' . $demo . '))';

        return $this->result(
            'access_membership_not_reachable', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            /* The membership id, never the address (SSP-2 §2). */
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /** A membership pointing at a customer PrestaShop no longer has. */
    private function customerMissing(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 LEFT JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = u.`id_customer`
                 WHERE c.`id_customer` IS NULL OR c.`deleted` = 1';

        return $this->result(
            'access_customer_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /** A membership pointing at a cooperative that no longer exists. */
    private function cooperativeMissing(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 LEFT JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` t
                     ON t.`id_ts_cooperative` = u.`id_ts_cooperative`
                 WHERE t.`id_ts_cooperative` IS NULL';

        return $this->result(
            'access_cooperative_missing', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /** A role this version of the code does not know. Such a row resolves to nothing. */
    private function invalidRole(): array
    {
        $roles = implode(',', array_map(static function (string $r): string {
            return '"' . pSQL($r) . '"';
        }, CooperativeRole::all()));

        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE `role` NOT IN (' . $roles . ')';

        return $this->result(
            'access_invalid_role', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * A customer holding more than one active membership.
     *
     * Every one of these customers currently gets NO context at all, because
     * the resolver refuses rather than guessing. Reported as an error for that
     * reason: it is not an inconsistency to tidy up later, it is people locked
     * out right now.
     */
    private function multipleActiveMemberships(): array
    {
        $inner = 'SELECT `id_customer` FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                  WHERE `active` = 1 AND `revoked_at` IS NULL
                  GROUP BY `id_customer` HAVING COUNT(*) > 1';

        return $this->result(
            'access_customer_multiple_active_memberships', self::SEVERITY_ERROR,
            'SELECT COUNT(*) FROM (' . $inner . ') AS ambiguous',
            'SELECT `id_customer` FROM (' . $inner . ') AS ambiguous ORDER BY `id_customer`'
        );
    }

    /**
     * An active membership to a cooperative that is not approved, verified and
     * active.
     *
     * A warning, not an error: suspending a cooperative is a legitimate act and
     * the resolver already refuses these. It is reported so that "why can they
     * not log in" has a visible answer.
     */
    private function activeMembershipToIneligibleCooperative(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '` u
                 INNER JOIN `' . _DB_PREFIX_ . CooperativeRepository::TABLE . '` t
                     ON t.`id_ts_cooperative` = u.`id_ts_cooperative`
                 WHERE u.`active` = 1 AND u.`revoked_at` IS NULL
                   AND (t.`active` <> 1
                        OR t.`status` <> "' . pSQL(CooperativeStatus::APPROVED) . '"
                        OR t.`verification_status` <> "' . pSQL(VerificationStatus::VERIFIED) . '")';

        return $this->result(
            'access_active_membership_ineligible_cooperative', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT u.`id_ts_cooperative_user` ' . $from . ' ORDER BY u.`id_ts_cooperative_user`'
        );
    }

    /**
     * The two revocation fields disagreeing.
     *
     * `active = 1` with a `revoked_at`, or `active = 0` without one. Either way
     * the row is telling two stories, and the resolver reads both fields — so
     * the safe one wins and the other becomes invisible.
     */
    private function revokedButStillActive(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE (`active` = 1 AND `revoked_at` IS NOT NULL)
                    OR (`active` = 0 AND `revoked_at` IS NULL)';

        return $this->result(
            'access_revocation_state_inconsistent', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * A membership with no employee behind it.
     *
     * The column is NOT NULL, so this can only be a zero — which would mean a
     * row arrived by some path other than `CooperativeMembershipService`. That
     * is the single most security-relevant thing this file can find.
     */
    private function grantWithoutEmployee(): array
    {
        $from = 'FROM `' . _DB_PREFIX_ . CooperativeUserRepository::TABLE . '`
                 WHERE `granted_by_employee` = 0';

        return $this->result(
            'access_grant_without_employee', self::SEVERITY_ERROR,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_cooperative_user` ' . $from . ' ORDER BY `id_ts_cooperative_user`'
        );
    }

    /**
     * Audit rows whose action this version does not recognise.
     *
     * Either a downgrade, or something wrote to the table that is not the
     * audit service.
     */
    private function auditEventsWithUnknownAction(): array
    {
        if (!$this->tableExists(SspAuditRepository::TABLE)) {
            return $this->empty('access_audit_unknown_action', self::SEVERITY_WARNING);
        }

        $actions = implode(',', array_map(static function (string $a): string {
            return '"' . pSQL($a) . '"';
        }, \Twiza\Solidarity\Domain\Access\SspAuditAction::all()));

        $from = 'FROM `' . _DB_PREFIX_ . SspAuditRepository::TABLE . '`
                 WHERE `action` NOT IN (' . $actions . ')';

        return $this->result(
            'access_audit_unknown_action', self::SEVERITY_WARNING,
            'SELECT COUNT(*) ' . $from,
            'SELECT `id_ts_ssp_audit_event` ' . $from . ' ORDER BY `id_ts_ssp_audit_event`'
        );
    }

    /* ═══════════════════════ Helpers ═══════════════════════ */

    private function tableExists(string $tableWithoutPrefix): bool
    {
        return (bool) $this->db->executeS(
            'SHOW TABLES LIKE \'' . pSQL(_DB_PREFIX_ . $tableWithoutPrefix) . '\'');
    }

    /**
     * @return array{key:string, severity:string, count:int, sample:string, target:string}
     */
    private function result(string $key, string $severity, string $countSql, string $sampleSql): array
    {
        $count = (int) $this->db->getValue($countSql);
        $sample = '';

        if ($count > 0) {
            $rows = $this->db->executeS($sampleSql . ' LIMIT ' . self::SAMPLE_LIMIT);

            if (is_array($rows) && $rows !== []) {
                $sample = implode(', ', array_map(
                    static function (array $row) {
                        return (string) reset($row);
                    },
                    $rows
                ));
            }
        }

        return [
            'key' => $key,
            'severity' => $severity,
            'count' => $count,
            'sample' => $sample,
            'target' => 'AdminTsCooperativeUsers',
        ];
    }

    /** @return array{key:string, severity:string, count:int, sample:string, target:string} */
    private function empty(string $key, string $severity): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'count' => 0,
            'sample' => '',
            'target' => 'AdminTsCooperativeUsers',
        ];
    }
}
