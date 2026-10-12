<?php
/**
 * TWIZA Templates — what another module offers a template.
 *
 * A template may carry things this module does not own: the descriptive
 * badges (twizabadges), the collections (twizatags, which also keeps their
 * manual order). Each of those modules answers the hook
 * `actionTwizaTemplateElements` with an object implementing this, and
 * twizatemplates never reads their tables.
 *
 * The class is only loaded when the hook fires, which only happens when
 * twizatemplates is installed — so a provider module does not need
 * twizatemplates to run.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Extension;

if (!defined('_PS_VERSION_')) {
    exit;
}

interface TemplateElementProvider
{
    /** A stable key: `badges`, `collections`. Stored on the template's rows. */
    public function key(): string;

    /**
     * What a template may choose, named in $idLang.
     *
     * @return array<int, string> id => name
     */
    public function options(int $idLang): array;

    /**
     * What a product carries now, among options() — for « create a template
     * from an existing product ».
     *
     * @return int[]
     */
    public function onProduct(int $idProduct): array;

    /**
     * Give $idProduct these ids (step 2 onward). Adds only; never removes.
     *
     * @param int[] $ids
     *
     * @return array{ok: bool, changed: int, message: string}
     */
    public function apply(int $idProduct, array $ids, int $idEmployee): array;

    /**
     * Take back from $idProduct these ids — only ever ones apply() gave it
     * (the undo of a bulk application, step 4).
     *
     * @param int[] $ids
     *
     * @return array{ok: bool, changed: int, message: string}
     */
    public function revert(int $idProduct, array $ids, int $idEmployee): array;
}
