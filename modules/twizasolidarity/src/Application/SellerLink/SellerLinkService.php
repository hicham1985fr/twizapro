<?php
/**
 * TWIZA Solidarity — a revendeur asks for its selling link and reads what it
 * brought (ADR-315).
 *
 * Owner-only, like the statements: what the link brought is money. The
 * orders are numbers only (SellerLinkRepository::ordersOf). The marketing
 * kit is TWIZA'S CATALOGUE — the revendeur markets what TWIZA sells, not
 * only what it supplies (the owner's model, 2026-09-30) — found by name,
 * with each product's public page, name, summary and picture: nothing a
 * visitor cannot see.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\SellerLink;

use Twiza\Solidarity\Application\Access\SspAuditService;
use Twiza\Solidarity\Application\Capability\CapabilityResolver;
use Twiza\Solidarity\Domain\Access\CooperativeAccessPolicy;
use Twiza\Solidarity\Domain\Access\CooperativeAction;
use Twiza\Solidarity\Domain\Access\CooperativeContext;
use Twiza\Solidarity\Domain\Access\OwnedResource;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Domain\SellerLink\SellerLinkRules;
use Twiza\Solidarity\Infrastructure\Persistence\PartnerRoleRepository;
use Twiza\Solidarity\Infrastructure\Persistence\SellerLinkRepository;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SellerLinkService
{
    /** @var SellerLinkRepository */
    private $links;

    /** @var PartnerRoleRepository */
    private $roles;

    /** @var CapabilityResolver */
    private $capabilities;

    /** @var SspAuditService */
    private $audit;

    public function __construct(
        ?SellerLinkRepository $links = null,
        ?PartnerRoleRepository $roles = null,
        ?CapabilityResolver $capabilities = null,
        ?SspAuditService $audit = null
    ) {
        $this->links = $links ?: new SellerLinkRepository();
        $this->roles = $roles ?: new PartnerRoleRepository();
        $this->capabilities = $capabilities ?: new CapabilityResolver();
        $this->audit = $audit ?: new SspAuditService();
    }

    /** @return array{ok: bool, reason: string} */
    public function create(CooperativeContext $context): array
    {
        if (!$this->allowed($context, CooperativeAction::CREATE)) {
            $this->audit->recordPartnerAct(SspAuditAction::SELLER_LINK_REFUSED, $context, OwnedResource::SELLER_LINK, 0, 'denied', 'not_permitted');

            return ['ok' => false, 'reason' => 'not_permitted'];
        }

        if ($this->links->linkOf($context->idCooperative()) !== null) {
            return ['ok' => true, 'reason' => 'exists'];
        }

        $id = $this->links->create($context->idCooperative(), $context->idCustomer());

        if ($id < 1) {
            return ['ok' => $this->links->linkOf($context->idCooperative()) !== null, 'reason' => 'exists'];
        }

        $this->audit->recordPartnerAct(SspAuditAction::SELLER_LINK_CREATED, $context, OwnedResource::SELLER_LINK, $id);

        return ['ok' => true, 'reason' => ''];
    }

    /** @return array<string, mixed> */
    public function view(CooperativeContext $context, int $idLang, string $search = ''): array
    {
        if (!$this->allowed($context, CooperativeAction::VIEW)) {
            return ['may_view' => false, 'may_create' => false, 'link' => null, 'orders' => [], 'totals' => [], 'kit' => []];
        }

        $id = $context->idCooperative();

        return [
            'may_view' => true,
            'may_create' => $this->allowed($context, CooperativeAction::CREATE),
            'link' => $this->links->linkOf($id),
            'orders' => $this->links->ordersOf($id, $idLang),
            'totals' => $this->links->totalsOf($id),
            'kit' => $this->kit($idLang, $search),
            'search' => $search,
        ];
    }

    /**
     * Catalogue products the shop shows, found by name — the newest first
     * when nothing is searched: public page, name, summary, picture.
     *
     * @return array<int, array<string, string>>
     */
    private function kit(int $idLang, string $search): array
    {
        $link = \Context::getContext()->link;
        $search = trim(mb_substr($search, 0, 60));
        $rows = (array) \Db::getInstance()->executeS('SELECT p.`id_product`
               FROM `' . _DB_PREFIX_ . 'product` p
               JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON ps.`id_product` = p.`id_product`
                AND ps.`id_shop` = ' . (int) \Context::getContext()->shop->id . '
                AND ps.`active` = 1 AND ps.`visibility` IN (\'both\', \'catalog\')
               JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON pl.`id_product` = p.`id_product`
                AND pl.`id_lang` = ' . (int) $idLang . ' AND pl.`id_shop` = ps.`id_shop`'
            . ($search === '' ? '' : ' WHERE pl.`name` LIKE \'%' . pSQL(addcslashes($search, '%_')) . '%\'') . '
              ORDER BY p.`date_add` DESC, p.`id_product` DESC LIMIT 12');
        $out = [];

        foreach ($rows as $row) {
            $product = new \Product((int) $row['id_product'], false, $idLang);

            if (!\Validate::isLoadedObject($product)) {
                continue;
            }

            $cover = \Product::getCover((int) $product->id);
            $out[] = [
                'name' => (string) $product->name,
                'summary' => trim(html_entity_decode(strip_tags((string) $product->description_short), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                'url' => (string) $link->getProductLink($product, null, null, null, $idLang),
                'image' => $cover ? (string) $link->getImageLink((string) $product->link_rewrite, (string) $cover['id_image'], 'large_default') : '',
            ];
        }

        return $out;
    }

    private function allowed(CooperativeContext $context, string $action): bool
    {
        if (!$context->isGranted()) {
            return false;
        }

        $idPartner = CooperativeAccessPolicy::scopeValue($context);

        if (!SellerLinkRules::sells($this->roles->kindOf($idPartner))) {
            return false;
        }

        return !empty($this->capabilities->may($context, OwnedResource::SELLER_LINK, $action, $idPartner)['allowed']);
    }
}
