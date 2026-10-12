<?php
/**
 * TWIZA Templates — a new product, made from a template (step 2).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  PRESTASHOP'S OWN COMMANDS, in the order its product page uses them:   │
 * │  AddProduct → UpdateProduct (texts, price, settings) → categories →    │
 * │  feature values → stock → photos. So a product made here is the same  │
 * │  as one made by hand: same validation, same hooks, same images in      │
 * │  every size and format.                                               │
 * │                                                                        │
 * │  Then what other modules own, through their doors: the collections     │
 * │  (twizatags — the family's shelves follow), the badges (twizabadges).  │
 * │  Then the save hook the product page fires, so the Type's search words │
 * │  (twizakeywords) and the shelves (twizatags) follow as after any save. │
 * │                                                                        │
 * │  If PrestaShop refuses any of its steps, the half-made product is      │
 * │  deleted: a product exists whole or not at all. A collection or badge  │
 * │  that could not be given is reported, and the product is kept.        │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * The product is created OFF unless the person ticked « publish ».
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Templates\Application;

use PrestaShop\PrestaShop\Core\Domain\Product\Command\AddProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\DeleteProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\SetAssociatedProductCategoriesCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Command\UpdateProductCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\FeatureValue\Command\SetProductFeatureValuesCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Image\Command\AddProductImageCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\Stock\Command\UpdateProductStockAvailableCommand;
use PrestaShop\PrestaShop\Core\Domain\Product\ValueObject\ProductType;
use PrestaShop\PrestaShop\Core\Domain\Shop\ValueObject\ShopConstraint;
use Twiza\Templates\Domain\ProductText;
use Twiza\Templates\Extension\TemplateElements;
use Twiza\Templates\Infrastructure\TemplateRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ProductFromTemplate
{
    /** @var object PrestaShop's command bus (handle()) */
    private $bus;

    /** @var TemplateRepository */
    private $templates;

    public function __construct($commandBus, ?TemplateRepository $templates = null)
    {
        $this->bus = $commandBus;
        $this->templates = $templates ?: new TemplateRepository();
    }

    /**
     * @param array<string, mixed> $spec   the template (TemplateRepository::get)
     * @param array<string, mixed> $input  NewProductInput::fromPost, already checked
     * @param string[]             $images temporary files, already checked, first = cover
     *
     * @return array{ok: bool, id: int, errors: string[], warnings: string[], done: string[]}
     */
    public function create(array $spec, array $input, array $images, int $employee, int $idShop): array
    {
        $out = ['ok' => false, 'id' => 0, 'errors' => [], 'warnings' => [], 'done' => []];
        $shop = ShopConstraint::shop($idShop);
        $langs = array_map('intval', array_column(\Language::getLanguages(false), 'id_lang'));
        $defaultLang = (int) \Configuration::get('PS_LANG_DEFAULT');
        $fallbackName = (string) ($input['names'][$defaultLang] ?? reset($input['names']));
        $names = [];

        foreach ($langs as $l) {
            $names[$l] = (string) (($input['names'][$l] ?? '') !== '' ? $input['names'][$l] : $fallbackName);
        }

        $idProduct = 0;

        try {
            /* 1 · the product, PrestaShop's way */
            $productId = $this->bus->handle(new AddProductCommand(ProductType::TYPE_STANDARD, $idShop, $names));
            $idProduct = (int) $productId->getValue();
            $out['id'] = $idProduct;

            /* 2 · texts, settings, price */
            /* ASCII, as the shop rebuilt its 505 accented addresses on 2026-10-05. */
            $slug = \Tools::str2url(\Tools::replaceAccentedChars($fallbackName));
            $taxGroup = $spec['tax'] !== null ? (int) $spec['tax'] : (int) (new \Product($idProduct, false, null, $idShop))->id_tax_rules_group;
            $update = new UpdateProductCommand($idProduct, $shop);
            $update->setLocalizedLinkRewrites(array_fill_keys($langs, $slug !== '' ? $slug : 'produit'));
            $update->setTaxRulesGroupId($taxGroup);
            $update->setPrice(number_format($this->priceWithoutTax((float) $input['price'], $taxGroup), 6, '.', ''));
            $update->setActive(!empty($input['active']));

            if ((string) $input['reference'] !== '') {
                $update->setReference((string) $input['reference']);
            }

            if ($spec['visibility'] !== null) {
                $update->setVisibility((string) $spec['visibility']);
            }

            if ($spec['condition'] !== null) {
                $update->setCondition((string) $spec['condition']);
            }

            if ($spec['weight'] !== null) {
                $update->setWeight(number_format((float) $spec['weight'], 6, '.', ''));
            }

            $short = $this->texts($langs, $defaultLang, $spec['description_short'] ?? [], $input['description_short'] ?? []);
            $long = $this->texts($langs, $defaultLang, $spec['description'] ?? [], $input['description'] ?? []);

            if ($short !== []) {
                $update->setLocalizedShortDescriptions($short);
            }

            if ($long !== []) {
                $update->setLocalizedDescriptions($long);
            }

            $this->bus->handle($update);
            $out['done'][] = 'texts';

            /* 3 · categories (the collections come later, through twizatags) */
            $categories = array_values(array_map('intval', (array) $spec['categories']));
            $default = (int) $spec['default_category'] > 0 ? (int) $spec['default_category']
                : ($categories[0] ?? (int) \Configuration::get('PS_HOME_CATEGORY'));

            if (!in_array($default, $categories, true)) {
                $categories[] = $default;
            }

            $this->bus->handle(new SetAssociatedProductCategoriesCommand($idProduct, $default, $categories, $shop));
            $out['done'][] = 'categories';

            /* 4 · one value per feature */
            if ((array) $spec['features'] !== []) {
                $values = [];

                foreach ((array) $spec['features'] as $idFeature => $idValue) {
                    $values[] = ['feature_id' => (int) $idFeature, 'feature_value_id' => (int) $idValue];
                }

                $this->bus->handle(new SetProductFeatureValuesCommand($idProduct, $values));
                $out['done'][] = 'features';
            }

            /* 5 · stock */
            if ((int) $input['quantity'] > 0) {
                $stock = new UpdateProductStockAvailableCommand($idProduct, $shop);
                $stock->setDeltaQuantity((int) $input['quantity']);
                $this->bus->handle($stock);
                $out['done'][] = 'stock';
            }

            /* 6 · photos — the first becomes the cover */
            foreach ($images as $path) {
                $this->bus->handle(new AddProductImageCommand($idProduct, $path, $shop));
            }

            if ($images !== []) {
                $out['done'][] = 'photos';
            }
        } catch (\Throwable $e) {
            $out['errors'][] = $e->getMessage() !== '' ? $e->getMessage() : get_class($e);

            if ($idProduct > 0) {
                try {
                    $this->bus->handle(new DeleteProductCommand($idProduct, $shop));
                } catch (\Throwable $ignored) {
                    $out['errors'][] = 'The half-made product #' . $idProduct . ' could not be deleted: delete it by hand.';
                }
            }

            $out['id'] = 0;

            return $out;
        }

        /* 7 · what other modules own: collections, badges */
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
                $out['done'][] = (string) $key;

                if (empty($r['ok'])) {
                    $out['warnings'][] = $key . ': ' . (string) $r['message'];
                }
            } catch (\Throwable $e) {
                $out['warnings'][] = $key . ': ' . $e->getMessage();
            }
        }

        /* 8 · the product page's save hook: search words, shelves */
        try {
            \Hook::exec('actionAfterUpdateProductFormHandler', ['id' => $idProduct, 'form_data' => []]);
        } catch (\Throwable $e) {
            $out['warnings'][] = 'after-save: ' . $e->getMessage();
        }

        $this->templates->link($idProduct, (int) $spec['id'], $employee);
        $out['ok'] = true;

        return $out;
    }

    /**
     * The price as typed is what a customer pays; PrestaShop stores it
     * before tax. With today's 0 % rate both are the same; the day the rate
     * changes, the typed price still means what the customer pays.
     */
    private function priceWithoutTax(float $withTax, int $taxGroup): float
    {
        if ($taxGroup < 1) {
            return $withTax;
        }

        try {
            $address = new \Address();
            $address->id_country = (int) \Configuration::get('PS_COUNTRY_DEFAULT');
            $rate = (float) \TaxManagerFactory::getManager($address, $taxGroup)->getTaxCalculator()->getTotalRate();
        } catch (\Throwable $e) {
            $rate = 0.0;
        }

        return $rate > 0 ? round($withTax / (1 + $rate / 100), 6) : $withTax;
    }

    /**
     * @param int[]                   $langs
     * @param array<int, string|null> $base
     * @param array<int, string|null> $own
     *
     * @return array<int, string> nothing for a language with nothing to write
     */
    private function texts(array $langs, int $defaultLang, array $base, array $own): array
    {
        $out = [];

        foreach ($langs as $l) {
            $b = $base[$l] ?? null;
            $o = $own[$l] ?? null;

            /* A switched-off language (no box on the form) reads the default one. */
            if (!array_key_exists($l, $base) && !array_key_exists($l, $own)) {
                $b = $base[$defaultLang] ?? null;
                $o = $own[$defaultLang] ?? null;
            }

            $html = ProductText::html($b, $o);

            if ($html !== null) {
                $out[$l] = $html;
            }
        }

        return $out;
    }
}
