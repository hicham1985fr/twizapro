<?php
/**
 * TWIZA Solidarity — integrity of the cooperative-facing dispatch surface.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  STRICTLY READ-ONLY. NOTHING HERE DISPATCHES ANYTHING.                 │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * P17-D7 guards the DOMAIN. These four guard what became possible only when
 * the service acquired a surface a customer's browser can reach.
 *
 * `portal_form_without_token` is the one worth reading twice. Every write form
 * on the cooperative page referenced `$ts_token` and nothing assigned it, so
 * every submit posted an empty token, `isTokenValid()` refused it, and the SSP
 * write surface was inert from the day it shipped — with zero revisions and
 * zero proposals in the database to show for it. Nothing noticed, because a
 * refused form looks exactly like a form nobody used.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\Persistence;

use Twiza\Solidarity\Infrastructure\Source\ModuleSourceIndex;

final class PortalDispatchIntegrityRepository
{
    private const SEVERITY_ERROR = 'error';
    private const SAMPLE_LIMIT = 5;
    private const TARGET = 'AdminTsCooperatives';

    /** ADR-165: a scanner that names its own needles reports itself. */
    private const SELF = 'PortalDispatchIntegrityRepository.php';

    /** The cooperative-facing surface this phase exposed. */
    private const CONTROLLER = 'cooperativespace.php';
    private const TEMPLATE = 'cooperativespace.tpl';

    /** @var \Db */
    private $db;

    /** @var ModuleSourceIndex */
    private $source;

    public function __construct(?\Db $db = null, ?ModuleSourceIndex $source = null)
    {
        $this->db = $db ?? \Db::getInstance();
        $this->source = $source ?? new ModuleSourceIndex();
    }

    /** @return array<int,array{key:string,severity:string,count:int,sample:string,target:string}> */
    public function runAll(): array
    {
        return [
            $this->formWithoutToken(),
            $this->controllerTrustsTenant(),
            $this->controllerHoldsBusinessLogic(),
            $this->templateExposesCustomer(),
        ];
    }

    /**
     * A write form that posts no CSRF token.
     *
     * Counted rather than merely detected: the number of forms must equal the
     * number of token fields, so a form ADDED later without one is reported
     * instead of quietly joining the ones that already work.
     */
    private function formWithoutToken(): array
    {
        $offenders = [];
        $controller = $this->controllerSource();
        $template = $this->templateSource();

        if ($controller !== null && strpos($controller, 'ts_token') === false) {
            $offenders[] = 'the cooperative page assigns no CSRF token';
        }

        if ($template !== null) {
            $forms = substr_count($template, '<form');
            $tokens = substr_count($template, 'name="token"');

            if ($forms > $tokens) {
                $offenders[] = ($forms - $tokens) . ' write form(s) post no token';
            }
        }

        return $this->result('portal_form_without_token', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Does the cooperative-facing controller take an identity from the request?
     *
     * The tenant is resolved from the authenticated customer's membership. A
     * posted cooperative or actor id must never reach a decision — and on a
     * customer-facing surface, that id is whatever the visitor typed.
     */
    private function controllerTrustsTenant(): array
    {
        $offenders = [];
        $code = $this->controllerSource();

        if ($code === null) {
            return $this->result('portal_trusts_posted_tenant', self::SEVERITY_ERROR, 0, '');
        }

        foreach (['ts_cooperative' . '_id', 'id_ts_' . 'cooperative',
            'ts_actor' . '_id', 'id_' . 'employee'] as $shape) {
            if (preg_match('/getValue\(\s*\'' . preg_quote($shape, '/') . '\'/', $code)) {
                $offenders[] = 'the controller reads ' . $shape . ' from the request';
            }
        }

        if (strpos($code, '->resolve()') === false) {
            $offenders[] = 'the controller no longer resolves the tenant server-side';
        }

        return $this->result('portal_trusts_posted_tenant', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Has business logic moved into the controller?
     *
     * The rule this surface follows is that the controller parses and the
     * service decides. A capability check or a query here would be a second
     * place the rules live, and the two would drift — with the customer-facing
     * copy being the one nobody re-reads.
     */
    private function controllerHoldsBusinessLogic(): array
    {
        $offenders = [];
        $code = $this->controllerSource();

        if ($code === null) {
            return $this->result('portal_controller_decides', self::SEVERITY_ERROR, 0, '');
        }

        foreach (['SEL' . 'ECT ', 'INS' . 'ERT ', 'UPD' . 'ATE ', 'Db' . '::getInstance',
            'Marketplace' . 'Capability', '->may' . '('] as $shape) {
            if (strpos($code, $shape) !== false) {
                $offenders[] = 'the controller contains ' . trim($shape);
            }
        }

        return $this->result('portal_controller_decides', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /**
     * Customer data on a dispatch screen.
     *
     * A dispatch has no customer-order linkage at all, so any customer field
     * here would have arrived by accident — and accidents on a tenant-facing
     * page are how one cooperative learns about somebody else's buyers.
     */
    private function templateExposesCustomer(): array
    {
        $offenders = [];
        $template = $this->templateSource();

        if ($template === null) {
            return $this->result('portal_dispatch_exposes_customer', self::SEVERITY_ERROR, 0, '');
        }

        /* ┌────────────────────────────────────────────────────────────────┐
           │  THE WINDOW ENDS WHERE THE PANEL ENDS.                          │
           │                                                                │
           │  This scan is about the dispatch panel; the privacy of the     │
           │  other sections belongs to SSP-2. It used to reach from the    │
           │  dispatch heading all the way to "What is not here yet", which  │
           │  was the same thing only while dispatch was the last panel on  │
           │  the page. The moment a section was added between the two, its │
           │  prose was scanned as if it were dispatch markup — and the     │
           │  supply-request table, whose whole point is that it shows no    │
           │  customer, was reported for saying so.                         │
           │                                                                │
           │  Every section here opens with the same banner, so the panel    │
           │  ends at the next one. Adding a section can no longer widen     │
           │  this window.                                                  │
           └────────────────────────────────────────────────────────────────┘ */
        if (preg_match('/Dispatches toward TWIZA(.*?)\{\*\s*\x{2500}/su', $template, $m) !== 1) {
            return $this->result('portal_dispatch_exposes_customer', self::SEVERITY_ERROR, 0, '');
        }

        foreach (['custom' . 'er', 'first' . 'name', 'last' . 'name', 'tele' . 'phone',
            'id_' . 'order', 'pay' . 'ment', 'addr' . 'ess'] as $shape) {
            if (stripos($m[1], $shape) !== false) {
                $offenders[] = 'the dispatch panel mentions ' . $shape;
            }
        }

        return $this->result('portal_dispatch_exposes_customer', self::SEVERITY_ERROR,
            count($offenders), implode('; ', array_slice($offenders, 0, self::SAMPLE_LIMIT)));
    }

    /* ═══════════════════════════ plumbing ══════════════════════════════ */

    private function controllerSource(): ?string
    {
        foreach ($this->source->paths(['controllers']) as $path) {
            if (basename($path) === self::CONTROLLER) {
                return $this->source->withoutComments($path);
            }
        }

        return null;
    }

    private function templateSource(): ?string
    {
        $path = _PS_MODULE_DIR_ . 'twizasolidarity/views/templates/front/' . self::TEMPLATE;

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    /** @return array{key:string,severity:string,count:int,sample:string,target:string} */
    private function result(string $key, string $severity, int $count, string $sample): array
    {
        return ['key' => $key, 'severity' => $severity, 'count' => $count,
            'sample' => $sample, 'target' => self::TARGET];
    }
}
