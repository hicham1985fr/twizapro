<?php
/**
 * TWIZA Super Tags — the filters of a tag's page (phase 4), as they travel in
 * the address: ?categorie=283&type=145,146&univers=12&matiere=31&prix=100-500.
 *
 * Every filter is a LINK, never a form the page has to post: a visitor can
 * share it, the back button undoes it, and it works without JavaScript. A
 * facet's values are OR'd, the facets AND'd — PrestaShop's own rule on a
 * category page, so a visitor finds the same behaviour on both.
 *
 * PURE.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\SuperTags\Domain;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class TagFilters
{
    /** The price's parameter in the address. */
    public const PRICE = 'prix';

    /** The « Catégorie » facet's parameter: default categories, not a feature. */
    public const CATEGORY = 'categorie';

    /** @var array<string, int[]> facet key => chosen value ids */
    private $values = [];

    /** @var array{0: float, 1: float}|null */
    private $price = null;

    /**
     * Read the address. Only the known facet keys, only positive ids, a price
     * as « min-max » with min ≤ max.
     *
     * @param array<string, mixed>  $get
     * @param array<string, int>    $facets facet key => id_feature
     */
    public static function fromQuery(array $get, array $facets): self
    {
        $f = new self();

        foreach (array_merge([self::CATEGORY], array_keys($facets)) as $key) {
            $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($get[$key] ?? ''))), static function (int $id): bool {
                return $id > 0;
            })));
            sort($ids);

            if ($ids !== []) {
                $f->values[$key] = $ids;
            }
        }

        if (preg_match('~^(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)$~', (string) ($get[self::PRICE] ?? ''), $m) === 1 && (float) $m[1] <= (float) $m[2]) {
            $f->price = [(float) $m[1], (float) $m[2]];
        } elseif (is_numeric($get[self::PRICE . '_min'] ?? null) && is_numeric($get[self::PRICE . '_max'] ?? null)) {
            /* the price form's two boxes, in whichever order they were typed */
            $a = max(0.0, (float) $get[self::PRICE . '_min']);
            $b = max(0.0, (float) $get[self::PRICE . '_max']);
            $f->price = [min($a, $b), max($a, $b)];
        }

        return $f;
    }

    /** @return int[] */
    public function values(string $key): array
    {
        return $this->values[$key] ?? [];
    }

    public function has(string $key, int $id): bool
    {
        return in_array($id, $this->values($key), true);
    }

    /** @return array{0: float, 1: float}|null */
    public function price(): ?array
    {
        return $this->price;
    }

    public function isEmpty(): bool
    {
        return $this->values === [] && $this->price === null;
    }

    /** The same filters with this value ticked if it was not, unticked if it was. */
    public function toggled(string $key, int $id): self
    {
        $f = clone $this;
        $now = $this->values($key);
        $now = $this->has($key, $id) ? array_values(array_diff($now, [$id])) : array_merge($now, [$id]);
        sort($now);

        if ($now === []) {
            unset($f->values[$key]);
        } else {
            $f->values[$key] = $now;
        }

        return $f;
    }

    /** Only the values that still exist (a value no product carries any more is dropped). @param array<string, int[]> $known */
    public function keepOnly(array $known): self
    {
        $f = clone $this;

        foreach ($f->values as $key => $ids) {
            $ids = array_values(array_intersect($ids, $known[$key] ?? []));

            if ($ids === []) {
                unset($f->values[$key]);
            } else {
                $f->values[$key] = $ids;
            }
        }

        return $f;
    }

    /** @param array{0: float, 1: float}|null $price */
    public function withPrice(?array $price): self
    {
        $f = clone $this;
        $f->price = $price;

        return $f;
    }

    public function withoutFacet(string $key): self
    {
        $f = clone $this;
        unset($f->values[$key]);

        return $f;
    }

    /**
     * What the query reads: id_feature => ids, the categories, and the price.
     *
     * @param array<string, int> $facets
     *
     * @return array{features: array<int, int[]>, categories: int[], price: array{0: float, 1: float}|null}
     */
    public function forQuery(array $facets): array
    {
        $features = [];

        foreach ($this->values as $key => $ids) {
            if (isset($facets[$key])) {
                $features[(int) $facets[$key]] = $ids;
            }
        }

        return ['features' => $features, 'categories' => $this->values(self::CATEGORY), 'price' => $this->price];
    }

    /** The address's parameters, in a stable order. @return array<string, string> */
    public function toQuery(): array
    {
        $out = [];
        $keys = array_keys($this->values);
        sort($keys);

        foreach ($keys as $key) {
            $out[$key] = implode(',', $this->values[$key]);
        }

        if ($this->price !== null) {
            $out[self::PRICE] = self::number($this->price[0]) . '-' . self::number($this->price[1]);
        }

        return $out;
    }

    private static function number(float $n): string
    {
        return rtrim(rtrim(sprintf('%.2F', $n), '0'), '.');
    }
}
