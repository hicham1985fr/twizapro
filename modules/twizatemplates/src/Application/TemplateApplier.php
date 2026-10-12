<?php
/**
 * TWIZA Templates — a template applied to a product that ALREADY EXISTS
 * (step 3 from its page; step 4 in bulk, with a preview and an undo).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT SETS WHAT THE TEMPLATE SETS, AND TAKES NOTHING AWAY:               │
 * │   · categories: the template's are ADDED; the default category becomes │
 * │     the template's when it names one; no category is removed;          │
 * │   · features: each feature the template names gets the template's     │
 * │     value; the product's other features are kept;                     │
 * │   · tax / visibility / condition / weight: the template's, when set;   │
 * │   · texts: written only where the product has NONE — a description    │
 * │     somebody wrote is never overwritten;                              │
 * │   · collections and badges: added, through their modules.             │
 * │  Never the names, the price, the photos, the stock.                   │
 * │                                                                        │
 * │  plan()     what WOULD change — nothing written (the preview);        │
 * │  snapshot() what the product is now — what an undo puts back;         │
 * │  apply()    the plan, written; it says which collections and badges    │
 * │             it added, since only those may be taken back;             │
 * │  restore()  the snapshot written back, and the added ones taken back.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * PrestaShop's own commands, as in ProductFromTemplate.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Application;

use PrestaShop\PrestaShop\Core\Domain\Product\Command\SetAssociatedProductCategoriesCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\UpdateProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Command\RemoveAllFeatureValuesFromProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Command\SetProductFeatureValuesCommand;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Twiza\Templates\Domain\ProductText;
use Twiza\Templates\Extension\TemplateElements;
use Twiza\Templates\Infrastructure\TemplateRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TemplateApplier
{
    /** @var object */
    private $bus;

    /** @var TemplateRepository */
    private $templates;

    public function __construct($commandBus, ?TemplateRepository $templates = null)
    {
        $this->bus = $commandBus;
        $this->templates = $templates ?: new TemplateRepository();
    }

    /**
     * What the product is now, in the parts a template can touch.
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(int $idProduct, int $idShop): ?array
    {
        $product = new \Product($idProduct, true, null, $idShop);

        if (!\Validate::isLoadedObject($product)) {
            return null;
        }

        $features = [];

        foreach ((array) \Product::getFeaturesStatic($idProduct) as $f) {
            $features[(int) $f['id_feature']] = (int) $f['id_feature_value'];
        }

        ksort($features);
        $elements = [];

        foreach (TemplateElements::all() as $key => $provider) {
            try {
                $elements[$key] = array_values(array_map('intval', $provider->onProduct($idProduct)));
            } catch (\Throwable $e) {
                $elements[$key] = [];
            }
        }

        $link = $this->templates->templateOf($idProduct);

        return [
            'categories' => array_values(array_map('intval', \Product::getProductCategories($idProduct))),
            'default_category' => (int) $product->id_category_default,
            'features' => $features,
            'tax' => (int) $product->id_tax_rules_group,
            'visibility' => (string) $product->visibility,
            'condition' => (string) $product->condition,
            'weight' => (float) $product->weight,
            'description_short' => array_map('strval', (array) $product->description_short),
            'description' => array_map('strval', (array) $product->description),
            'elements' => $elements,
            'template' => $link === null ? 0 : (int) $link['id_ts_product_template'],
        ];
    }

    /**
     * What applying $spec WOULD change on a product whose state is $now —
     * nothing is written.
     *
     * @param array<string, mixed> $spec
     * @param array<string, mixed> $now  snapshot()
     *
     * @return array<string, mixed>
     */
    public static function plan(array $spec, array $now): array
    {
        $plan = ['categories_add' => [], 'default' => null, 'features' => [], 'settings' => [],
            'texts' => ['description_short' => [], 'description' => []], 'elements' => []];

        $add = array_values(array_diff(array_map('intval', (array) $spec['categories']), $now['categories']));
        $default = (int) $spec['default_category'];

        if ($default > 0 && !in_array($default, $now['categories'], true) && !in_array($default, $add, true)) {
            $add[] = $default;
        }

        $plan['categories_add'] = $add;

        if ($default > 0 && $default !== (int) $now['default_category']) {
            $plan['default'] = [(int) $now['default_category'], $default];
        }

        foreach ((array) $spec['features'] as $idFeature => $idValue) {
            $from = (int) ($now['features'][(int) $idFeature] ?? 0);

            if ($from !== (int) $idValue) {
                $plan['features'][(int) $idFeature] = [$from, (int) $idValue];
            }
        }

        if ($spec['tax'] !== null && (int) $spec['tax'] !== (int) $now['tax']) {
            $plan['settings']['tax'] = [(int) $now['tax'], (int) $spec['tax']];
        }

        foreach (['visibility', 'condition'] as $k) {
            if ($spec[$k] !== null && (string) $spec[$k] !== (string) $now[$k]) {
                $plan['settings'][$k] = [(string) $now[$k], (string) $spec[$k]];
            }
        }

        if ($spec['weight'] !== null && abs((float) $spec['weight'] - (float) $now['weight']) > 0.000001) {
            $plan['settings']['weight'] = [(float) $now['weight'], (float) $spec['weight']];
        }

        foreach (['description_short', 'description'] as $field) {
            foreach ((array) ($spec[$field] ?? []) as $idLang => $text) {
                if ($text !== null && trim(strip_tags((string) ($now[$field][(int) $idLang] ?? ''))) === '') {
                    $plan['texts'][$field][] = (int) $idLang;
                }
            }
        }

        foreach ((array) ($spec['elements'] ?? []) as $key => $ids) {
            $missing = array_values(array_diff(array_map('intval', (array) $ids), (array) ($now['elements'][$key] ?? [])));

            if ($missing !== []) {
                $plan['elements'][$key] = $missing;
            }
        }

        return $plan;
    }

    /** @param array<string, mixed> $plan */
    public static function isEmpty(array $plan): bool
    {
        return $plan['categories_add'] === [] && $plan['default'] === null && $plan['features'] === []
            && $plan['settings'] === [] && $plan['texts']['description_short'] === []
            && $plan['texts']['description'] === [] && $plan['elements'] === [];
    }

    /**
     * @param array<string, mixed> $spec the template (TemplateRepository::get)
     *
     * @return array{ok: bool, errors: string[], warnings: string[], done: string[], added: array<string, int[]>}
     */
    public function apply(array $spec, int $idProduct, int $employee, int $idShop): array
    {
        $out = ['ok' => false, 'errors' => [], 'warnings' => [], 'done' => [], 'added' => []];
        $now = $this->snapshot($idProduct, $idShop);

        if ($now === null) {
            $out['errors'][] = 'No such product.';

            return $out;
        }

        $plan = self::plan($spec, $now);
        $shop = ShopConstraint::shop($idShop);

        try {
            if ($plan['categories_add'] !== [] || $plan['default'] !== null) {
                $all = array_values(array_unique(array_merge($now['categories'], $plan['categories_add'])));
                $default = $plan['default'] !== null ? $plan['default'][1] : (int) $now['default_category'];
                $this->bus->handle(new SetAssociatedProductCategoriesCommand($idProduct, $default, $all, $shop));
                $out['done'][] = 'categories';
            }

            if ($plan['features'] !== []) {
                $merged = $now['features'];

                foreach ($plan['features'] as $idFeature => [, $to]) {
                    $merged[$idFeature] = $to;
                }

                $this->setFeatures($idProduct, $merged);
                $out['done'][] = 'features';
            }

            $update = new UpdateProductCommand($idProduct, $shop);
            $touched = false;

            foreach ($plan['settings'] as $k => [, $to]) {
                $touched = true;

                if ($k === 'tax') {
                    $update->setTaxRulesGroupId((int) $to);
                } elseif ($k === 'visibility') {
                    $update->setVisibility((string) $to);
                } elseif ($k === 'condition') {
                    $update->setCondition((string) $to);
                } elseif ($k === 'weight') {
                    $update->setWeight(number_format((float) $to, 6, '.', ''));
                }
            }

            foreach (['description_short' => 'setLocalizedShortDescriptions', 'description' => 'setLocalizedDescriptions'] as $field => $setter) {
                $texts = [];

                foreach ($plan['texts'][$field] as $idLang) {
                    $html = ProductText::html($spec[$field][$idLang] ?? null, null);

                    if ($html !== null) {
                        $texts[$idLang] = $html;
                    }
                }

                if ($texts !== []) {
                    $update->$setter($texts);
                    $touched = true;
                }
            }

            if ($touched) {
                $this->bus->handle($update);
                $out['done'][] = 'settings';
            }
        } catch (\Throwable $e) {
            $out['errors'][] = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);

            return $out;
        }

        foreach ($plan['elements'] as $key => $ids) {
            $provider = TemplateElements::get((string) $key);

            if ($provider === null) {
                $out['warnings'][] = 'missing:' . $key;
                continue;
            }

            try {
                $r = $provider->apply($idProduct, $ids, $employee);
                $after = array_map('intval', $provider->onProduct($idProduct));
                $out['added'][$key] = array_values(array_intersect($ids, $after));

                if ($out['added'][$key] !== []) {
                    $out['done'][] = (string) $key;
                }

                if (empty($r['ok'])) {
                    $out['warnings'][] = $key . ': ' . (string) $r['message'];
                }
            } catch (\Throwable $e) {
                $out['warnings'][] = $key . ': ' . $e->getMessage();
            }
        }

        $this->templates->link($idProduct, (int) $spec['id'], $employee);
        $out['ok'] = true;

        return $out;
    }

    /**
     * The undo: the snapshot written back, and what apply() added taken
     * back through the modules that gave it.
     *
     * @param array<string, mixed>   $before snapshot() taken before apply()
     * @param array<string, int[]>   $added  apply()['added']
     *
     * @return array{ok: bool, errors: string[], warnings: string[]}
     */
    public function restore(int $idProduct, array $before, array $added, int $employee, int $idShop): array
    {
        $out = ['ok' => false, 'errors' => [], 'warnings' => []];
        $shop = ShopConstraint::shop($idShop);

        foreach ($added as $key => $ids) {
            $provider = TemplateElements::get((string) $key);

            if ($provider === null || $ids === []) {
                if ($ids !== []) {
                    $out['warnings'][] = 'missing:' . $key;
                }
                continue;
            }

            try {
                $provider->revert($idProduct, array_map('intval', $ids), $employee);
            } catch (\Throwable $e) {
                $out['warnings'][] = $key . ': ' . $e->getMessage();
            }
        }

        try {
            $this->bus->handle(new SetAssociatedProductCategoriesCommand(
                $idProduct, (int) $before['default_category'], array_map('intval', (array) $before['categories']), $shop));
            $this->setFeatures($idProduct, array_map('intval', (array) $before['features']));

            $update = new UpdateProductCommand($idProduct, $shop);
            $update->setTaxRulesGroupId((int) $before['tax']);
            $update->setVisibility((string) $before['visibility']);
            $update->setCondition((string) $before['condition']);
            $update->setWeight(number_format((float) $before['weight'], 6, '.', ''));
            $update->setLocalizedShortDescriptions(array_map('strval', (array) $before['description_short']));
            $update->setLocalizedDescriptions(array_map('strval', (array) $before['description']));
            $this->bus->handle($update);
        } catch (\Throwable $e) {
            $out['errors'][] = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);

            return $out;
        }

        if ((int) ($before['template'] ?? 0) > 0) {
            $this->templates->link($idProduct, (int) $before['template'], $employee);
        } else {
            $this->templates->unlink($idProduct);
        }

        $out['ok'] = true;

        return $out;
    }

    /** @param array<int, int> $byFeature feature => value; empty removes them all */
    private function setFeatures(int $idProduct, array $byFeature): void
    {
        if ($byFeature === []) {
            $this->bus->handle(new RemoveAllFeatureValuesFromProductCommand($idProduct));

            return;
        }

        $values = [];

        foreach ($byFeature as $idFeature => $idValue) {
            $values[] = ['feature_id' => (int) $idFeature, 'feature_value_id' => (int) $idValue];
        }

        $this->bus->handle(new SetProductFeatureValuesCommand($idProduct, $values));
    }
}
