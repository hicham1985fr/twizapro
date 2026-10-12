<?php
/**
 * TWIZA Templates — a template applied to a product that ALREADY EXISTS
 * (step 3: from its page; step 4 will use it in bulk).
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
     * @param array<string, mixed> $spec the template (TemplateRepository::get)
     *
     * @return array{ok: bool, errors: string[], warnings: string[], done: string[]}
     */
    public function apply(array $spec, int $idProduct, int $employee, int $idShop): array
    {
        $out = ['ok' => false, 'errors' => [], 'warnings' => [], 'done' => []];
        $shop = ShopConstraint::shop($idShop);
        $product = new \Product($idProduct, true, null, $idShop);

        if (!\Validate::isLoadedObject($product)) {
            $out['errors'][] = 'No such product.';

            return $out;
        }

        try {
            /* categories: added, never removed */
            if ((array) $spec['categories'] !== [] || (int) $spec['default_category'] > 0) {
                $current = array_map('intval', \Product::getProductCategories($idProduct));
                $all = array_values(array_unique(array_merge($current, array_map('intval', (array) $spec['categories']))));
                $default = (int) $spec['default_category'] > 0 ? (int) $spec['default_category'] : (int) $product->id_category_default;

                if (!in_array($default, $all, true)) {
                    $all[] = $default;
                }

                if ($all !== $current || $default !== (int) $product->id_category_default) {
                    $this->bus->handle(new SetAssociatedProductCategoriesCommand($idProduct, $default, $all, $shop));
                    $out['done'][] = 'categories';
                }
            }

            /* features: the template's value for each feature it names */
            if ((array) $spec['features'] !== []) {
                $merged = [];

                foreach ((array) \Product::getFeaturesStatic($idProduct) as $f) {
                    $merged[(int) $f['id_feature']] = (int) $f['id_feature_value'];
                }

                $before = $merged;

                foreach ((array) $spec['features'] as $idFeature => $idValue) {
                    $merged[(int) $idFeature] = (int) $idValue;
                }

                if ($merged !== $before) {
                    $values = [];

                    foreach ($merged as $idFeature => $idValue) {
                        $values[] = ['feature_id' => $idFeature, 'feature_value_id' => $idValue];
                    }

                    $this->bus->handle(new SetProductFeatureValuesCommand($idProduct, $values));
                    $out['done'][] = 'features';
                }
            }

            /* settings, and texts where the product has none */
            $update = new UpdateProductCommand($idProduct, $shop);
            $touched = false;

            if ($spec['tax'] !== null && (int) $spec['tax'] !== (int) $product->id_tax_rules_group) {
                $update->setTaxRulesGroupId((int) $spec['tax']);
                $touched = true;
            }

            if ($spec['visibility'] !== null && (string) $spec['visibility'] !== (string) $product->visibility) {
                $update->setVisibility((string) $spec['visibility']);
                $touched = true;
            }

            if ($spec['condition'] !== null && (string) $spec['condition'] !== (string) $product->condition) {
                $update->setCondition((string) $spec['condition']);
                $touched = true;
            }

            if ($spec['weight'] !== null && abs((float) $spec['weight'] - (float) $product->weight) > 0.000001) {
                $update->setWeight(number_format((float) $spec['weight'], 6, '.', ''));
                $touched = true;
            }

            $short = $this->emptyOnly((array) $product->description_short, (array) ($spec['description_short'] ?? []));
            $long = $this->emptyOnly((array) $product->description, (array) ($spec['description'] ?? []));

            if ($short !== []) {
                $update->setLocalizedShortDescriptions($short);
                $touched = true;
            }

            if ($long !== []) {
                $update->setLocalizedDescriptions($long);
                $touched = true;
            }

            if ($touched) {
                $this->bus->handle($update);
                $out['done'][] = 'settings';
            }
        } catch (\Throwable $e) {
            $out['errors'][] = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);

            return $out;
        }

        foreach ((array) ($spec['elements'] ?? []) as $key => $ids) {
            if ($ids === []) {
                continue;
            }

            $provider = TemplateElements::get((string) $key);

            if ($provider === null) {
                $out['warnings'][] = 'missing:' . $key;
                continue;
            }

            try {
                $r = $provider->apply($idProduct, array_map('intval', (array) $ids), $employee);

                if ((int) $r['changed'] > 0) {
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
     * The template's text, made HTML, for each language where the product's
     * own is empty.
     *
     * @param array<int, string>      $current
     * @param array<int, string|null> $base
     *
     * @return array<int, string>
     */
    private function emptyOnly(array $current, array $base): array
    {
        $out = [];

        foreach ($base as $idLang => $text) {
            $mine = trim(strip_tags((string) ($current[(int) $idLang] ?? '')));

            if ($mine !== '') {
                continue;
            }

            $html = ProductText::html($text, null);

            if ($html !== null) {
                $out[(int) $idLang] = $html;
            }
        }

        return $out;
    }
}
