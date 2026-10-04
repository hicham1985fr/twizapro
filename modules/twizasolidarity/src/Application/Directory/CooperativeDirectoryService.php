<?php
/**
 * TWIZA Solidarity — the public cooperative directory.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  MOVED FROM `cooperativemaker`, NOT REWRITTEN.                         │
 * │                                                                        │
 * │  The landing content, its image slots and its per-language storage     │
 * │  were carried across as they stood. Rewriting 400 lines of working     │
 * │  presentation would have risked changing a page nobody asked to        │
 * │  change; what moved is where it lives, not what it does.               │
 * │                                                                        │
 * │  The data underneath did change: cooperatives, their names and their   │
 * │  product counts now come from `ts_cooperative` and its offers.         │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * Being listed here asks only for `active`. Allocation additionally requires
 * approved AND verified, so appearing on the site and being allowed to
 * receive an order stay separate questions.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Directory;

use Twiza\Solidarity\Domain\Cooperative\PartnerKind;

class CooperativeDirectoryService
{
    const CONFIG_LANDING = 'TS_DIRECTORY_LANDING';
    
    /* Renamed when cooperativemaker was uninstalled: its uninstall deleted every
       COOPMAKER_* configuration row, and the image map with it. Content this
       module renders is content this module should own the key to. */
    const CONFIG_LANDING_IMG = 'TS_DIRECTORY_LANDING_IMG';
    
    const HIDE_TERRITOIRE_BADGE = true;
    
    const LANDING_IMG_SLOTS = [
            'hero'  => 'loom-zarbia.jpg',
            'band'  => 'souk-ceramics.jpg',
            'prob0' => 'ceramic.jpg',
            'prob1' => 'market-man.jpg',
            'prob2' => 'zarbia-shop.jpg',
            'prob3' => 'woman-street.jpg',
            // §3 and §4 illustrate themselves when a picture is supplied and read
            // exactly as before when it is not — hence no theme default here.
            'resp'  => '',
            'crea'  => '',
        ];

    /** Cards per page in the grid (4 columns × 3 rows). */
    const PER_PAGE = 12;

    /** Module translations, resolved through the module that now owns them. */
    private function t($string)
    {
        $module = \Module::getInstanceByName('twizasolidarity');

        return $module ? $module->l($string, 'cooperativedirectoryservice') : $string;
    }

    /** @return array<int,array<string,mixed>> */
    public function all($idLang, bool $includeDemo = false)
    {
        /* A demonstration partner is never public (ADR-303); an employee's
           preview (PartnerPreview) is the one reader that asks for it. */
        $demo = $includeDemo ? '' : \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c');

        $rows = \Db::getInstance()->executeS(
            'SELECT c.`id_ts_cooperative` AS id_cooperative, 0 AS id_territoire, c.`active`,
                    c.`partner_kind`,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name,
                    cl.`short_description` AS description,
                    /* F6 — who actually made the goods, when this partner did
                       not. The id wins over the free-text name: a directory row
                       can be corrected, a copied string cannot. Resolved here
                       rather than in the template, which has no business
                       running a second query per card. */
                    c.`actual_producer_name` AS producer_text,
                    COALESCE(NULLIF(TRIM(pl.`display_name`), \'\'), p.`legal_name`, \'\') AS producer_partner_name
               FROM `' . _DB_PREFIX_ . 'ts_cooperative` c
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . (int) $idLang . '
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative` p
                      ON p.`id_ts_cooperative` = c.`actual_producer_partner_id`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` pl
                      ON pl.`id_ts_cooperative` = p.`id_ts_cooperative`
                     AND pl.`id_lang` = ' . (int) $idLang . '
              WHERE c.`active` = 1' . $demo . '
                /* A référenceur, a vendeur exposant or an exploitant supplies
                   nothing: no page in a directory of the people who make and
                   supply (design §5, decision 8). one() reads this list, so
                   the detail page 404s for them too. */
                AND c.`partner_kind` NOT IN (\'' . implode('\', \'', \Twiza\Solidarity\Domain\Cooperative\PartnerKind::nonSupplying()) . '\')
              ORDER BY c.`legal_name` ASC') ?: [];

        foreach ($rows as &$row) {
            $row['link_rewrite'] = \Tools::link_rewrite((string) $row['name']);
        }

        return $rows;
    }

    /** @return array<string,mixed>|null */
    public function one($id, $idLang, bool $includeDemo = false)
    {
        foreach ($this->all($idLang, $includeDemo) as $row) {
            if ((int) $row['id_cooperative'] === (int) $id) {
                return $row;
            }
        }

        return null;
    }

    /** Products this cooperative offers. @return int[] */
    public function productIds($id)
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative` = ' . (int) $id);

        return $rows ? array_map('intval', array_column($rows, 'id_product')) : [];
    }

    /**
     * Which cooperatives publish this product.
     *
     * Presentation only. It names suppliers; it never picks one — picking is
     * the allocator's job and happens nowhere near a template.
     *
     * @return array<int,array<string,mixed>>
     */
    public function suppliersOf($idProduct, $idLang)
    {
        $rows = \Db::getInstance()->executeS(
            'SELECT DISTINCT c.`id_ts_cooperative` AS id_cooperative,
                    COALESCE(NULLIF(TRIM(cl.`display_name`), \'\'), c.`legal_name`) AS name
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer` o
               INNER JOIN `' . _DB_PREFIX_ . 'ts_cooperative` c
                       ON c.`id_ts_cooperative` = o.`id_ts_cooperative`
               LEFT JOIN `' . _DB_PREFIX_ . 'ts_cooperative_lang` cl
                      ON cl.`id_ts_cooperative` = c.`id_ts_cooperative`
                     AND cl.`id_lang` = ' . (int) $idLang . '
              WHERE o.`id_product` = ' . (int) $idProduct . ' AND c.`active` = 1' . \Twiza\Solidarity\Domain\Cooperative\PublicVisibility::notDemoSql('c') . '
              ORDER BY name ASC') ?: [];

        foreach ($rows as &$row) {
            $row['link_rewrite'] = \Tools::link_rewrite((string) $row['name']);
        }

        return $rows;
    }

    private function imageDir()
    {
        return _PS_MODULE_DIR_ . 'twizasolidarity/views/img/cooperatives/';
    }

    private function hasImage($id)
    {
        return $id > 0 && file_exists($this->imageDir() . (int) $id . '.jpg');
    }

    private function imageUrl($id)
    {
        $base = _MODULE_DIR_ . 'twizasolidarity/views/img/cooperatives/';

        if ($this->hasImage($id)) {
            return $base . (int) $id . '.jpg?t=' . (int) @filemtime($this->imageDir() . (int) $id . '.jpg');
        }

        return $base . 'placeholder.svg';
    }

    private function countOffers($id)
    {
        return (int) \Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'ts_cooperative_product_offer`
              WHERE `id_ts_cooperative` = ' . (int) $id);
    }

    private function landingThemeImgUrl()
    {
        return \Context::getContext()->shop->getBaseURL(true) . 'themes/twiza/assets/img/twiza/';
    }

    private function landingIsoOf($idLang)
    {
        $iso = \Language::getIsoById((int) $idLang);

        return $iso ?: 'fr';
    }

    /**
     * Key under which the image map holds the variant of $slot drawn for $iso.
     *
     * One slot is normally one picture for every language, which is right for a
     * photograph and wrong for artwork whose labels are painted into the pixels:
     * that only reads in the language it was drawn in. Such a slot carries
     * `slot__fr` / `slot__ar` beside the shared `slot`. A language with no
     * variant falls back to the shared upload and then to the theme file, so
     * French-only artwork leaves the Arabic page exactly as it was.
     * (twizacontent carries the same convention, slot for slot.)
     */
    private function landingImgVariantKey($slot, $iso)
    {
        return $slot . '__' . $iso;
    }

    /** The theme's own twin of $file for $iso — `name-ar.jpg` beside `name.jpg`. */
    private function landingThemeImgTwin($file, $iso)
    {
        if ($file === '' || $iso === '') {
            return $file;
        }
        $dot = strrpos($file, '.');
        if ($dot === false) {
            return $file;
        }
        $twin = substr($file, 0, $dot) . '-' . $iso . substr($file, $dot);

        return file_exists(_PS_ALL_THEMES_DIR_ . 'twiza/assets/img/twiza/' . $twin) ? $twin : $file;
    }

    /**
     * URL of $slot's picture for $iso: its language variant, else the shared
     * upload, else the theme file. A slot declared with an empty default
     * resolves to '' rather than to the image directory, so the template can
     * test it and leave the section as it was.
     */
    private function landingResolveImg($slot, $default, $imgMap, $iso = null)
    {
        if ($iso === null) {
            $iso = \Context::getContext()->language ? \Context::getContext()->language->iso_code : 'fr';
        }
        $dir = _PS_MODULE_DIR_ . 'twizasolidarity/uploads/landing/';
        foreach ([$this->landingImgVariantKey($slot, $iso), $slot] as $key) {
            if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
                return $this->landingUploadsUrl() . $imgMap[$key];
            }
        }
        if ($default === '') {
            return '';
        }

        return $this->landingThemeImgUrl() . $this->landingThemeImgTwin($default, $iso);
    }

    private function landingPruneEmpty($arr)
    {
        foreach ($arr as $k => $v) {
            if (is_array($v)) {
                $v = $this->landingPruneEmpty($v);
                if (empty($v)) {
                    unset($arr[$k]);
                } else {
                    $arr[$k] = $v;
                }
            } elseif ($v === '' || $v === null) {
                unset($arr[$k]);
            }
        }

        return $arr;
    }

    /** Internal object-shaped values (defaults ⊕ stored) for a language. */
    public function getLandingStored($idLang)
    {
        $iso = $this->landingIsoOf($idLang);
        $data = $this->landingDefaults($iso);

        $raw = \Configuration::get(self::CONFIG_LANDING, (int) $idLang);
        if ($raw) {
            $decoded = base64_decode($raw, true);
            $stored = $decoded ? json_decode($decoded, true) : null;
            if (is_array($stored)) {
                $stored = $this->landingPruneEmpty($stored);
                $data = array_replace_recursive($data, $stored);
            }
        }

        return $data;
    }

    /** Front-facing resolved content: editable copy + image URLs + CTA hrefs. */
    public function getLandingContent($idLang)
    {
        $idLang = (int) $idLang;
        $out = $this->getLandingStored($idLang);

        // trust: flat list of strings on the front → unwrap {v} rows.
        $out['r_trust'] = [];
        $stored = $this->getLandingStored($idLang);
        if (!empty($stored['r_trust']) && is_array($stored['r_trust'])) {
            foreach ($stored['r_trust'] as $row) {
                $out['r_trust'][] = isset($row['v']) ? $row['v'] : '';
            }
        }

        // resolved images
        $imgMap = json_decode((string) \Configuration::get(self::CONFIG_LANDING_IMG), true) ?: [];
        $out['img'] = [];
        foreach (self::LANDING_IMG_SLOTS as $slot => $default) {
            $out['img'][$slot] = $this->landingResolveImg($slot, $default, $imgMap, $this->landingIsoOf($idLang));
        }

        // resolved CTA hrefs (labels are editable, targets resolved here)
        $link = \Context::getContext()->link;
        $out['contact_url'] = $link->getPageLink('contact', true, $idLang);
        // « Rejoindre l'écosystème TWIZA » is a maker asking to sell, and the
        // brief TWIZA_Formulaire_Devenir_Partenaire_Redirection is explicit that
        // a partnership CTA — « dans le menu, le footer ou toute autre zone du
        // site » — must open the partnership form, never the customer-support
        // one. twizacontent owns that page; ?profil=artisan arrives at the form
        // with « Artisan / Coopérative » already selected.
        $out['partner_url'] = $link->getModuleLink('twizacontent', 'partner', ['profil' => 'artisan'], null, $idLang);
        $out['anchor_coops'] = '#coop-createurs';
        $out['anchor_reponse'] = '#coop-reponse';

        return $out;
    }

    private function landingScalarKeys()
    {
        return [
            // 1 · hero
            'h_eyebrow', 'h_h1', 'h_p1', 'h_p2', 'h_cta1', 'h_cta2',
            // 2 · pourquoi inventer twiza
            'q_eyebrow', 'q_h2', 'q_sub',
            'q_band_l_label', 'q_band_l_sub', 'q_band_l_amount', 'q_band_l_note',
            'q_band_c_title', 'q_band_c_note1', 'q_band_c_note2',
            'q_band_r_label', 'q_band_r_amount', 'q_band_r_note', 'q_band_r_sub',
            'q_cards_head',
            'q_ban_pill1', 'q_ban_pill2', 'q_ban_text', 'q_ban_cta',
            // 3 · notre réponse
            'r_eyebrow', 'r_h1', 'r_sub', 'r_p', 'r_cta',
            // 4 · nos créateurs
            'c_eyebrow', 'c_h2', 'c_sub',
        ];
    }

    private function landingRepeatables()
    {
        return [
            'stats'    => ['n', 'l'], // hero key figures (icon fixed per position)
            'q_flow'   => ['t'],      // 4 value-chain steps (icon fixed per position)
            'q_cards'  => ['t', 'd'], // 4 problem cards (icon + photo fixed per position)
            'r_pillars' => ['t', 'd'],// 5 pillars (icon fixed per position)
            'r_trust'  => ['v'],      // 4 bottom reassurance items (icon fixed per position)
        ];
    }

    public function landingImageMeta()
    {
        return [
            'hero'  => $this->t('Héro — photo principale'),
            'band'  => $this->t('Chaîne de valeur — fond du bandeau'),
            'prob0' => $this->t('Carte problème 1 — savoir-faire'),
            'prob1' => $this->t('Carte problème 2 — intermédiaires'),
            'prob2' => $this->t('Carte problème 3 — marchés'),
            'prob3' => $this->t('Carte problème 4 — revenus'),
            'resp'  => $this->t('Notre réponse — visuel (optionnel)'),
            'crea'  => $this->t('Nos créateurs — visuel (optionnel)'),
        ];
    }

    /** FR + AR default copy (internal object shape). Ported from the mockups. */
    public function landingDefaults($iso)
    {
        if ($iso === 'ar') {
            return [
                'h_eyebrow' => 'الحرفيون والشركاء',
                'h_h1' => "التراث لا يُحفَظ.\n<em>بل يُبعَث حيًّا.</em>",
                'h_p1' => 'في تويزا، نؤمن أن <b>المهارات</b> لا تكتسب قيمتها الكاملة إلا حين تخلق <b>فرصًا</b> لمن يحملونها.',
                'h_p2' => 'نبني <b>منظومة</b> يساهم فيها <b>الحرفيون ووحدات الإنتاج والمؤسسات والشركاء</b> و<b>المستهلكون</b> معًا في إحياء هذا التراث وتنمية مناطقنا.',
                'h_cta1' => 'انضمّ إلى منظومة تويزا',
                'h_cta2' => 'اكتشف الحرفيين والشركاء',
                'stats' => [
                    ['n' => '+800', 'l' => 'حرفي مُواكَب'],
                    ['n' => '+60', 'l' => 'شريكًا'],
                    ['n' => '+15', 'l' => 'منطقة ممثَّلة'],
                    ['n' => 'أثر', 'l' => 'اقتصادي واجتماعي وثقافي مستدام'],
                ],
                'q_eyebrow' => 'لماذا كان لا بدّ من ابتكار تويزا؟',
                'q_h2' => "المواهب موجودة. والأسواق كذلك.\n<em>ومع ذلك، نادرًا ما يلتقيان.</em>",
                'q_sub' => 'يملك المغرب أحد أعرق أشكال التراث الحرفي في العالم. ومع ذلك، لا يتيح النموذج الحالي لمن يصنعون هذه الثروة أن يعيشوا منها بكرامة.',
                'q_band_l_label' => 'هي تخلق القيمة',
                'q_band_l_sub' => "ثلاثة أيام من العمل\n100% صناعة يدوية",
                'q_band_l_amount' => '150 درهم',
                'q_band_l_note' => 'للحرفي(ة)',
                'q_band_c_title' => 'بين أيادٍ كثيرة…',
                'q_band_c_note1' => 'في كل مرحلة، ترتفع القيمة.',
                'q_band_c_note2' => 'إلا لمن يصنعها.',
                'q_band_r_label' => 'وتُباع للمستهلك',
                'q_band_r_amount' => '800 درهم',
                'q_band_r_note' => 'أو أكثر',
                'q_band_r_sub' => "دون اسمه،\nدون حكايته،\nدون منطقته.",
                'q_cards_head' => 'نموذجٌ يخلق <em>خسائر</em> للجميع',
                'q_ban_pill1' => 'المشكلة ليست في الموهبة.',
                'q_ban_pill2' => 'بل في طريقة ربطها بالسوق.',
                'q_ban_text' => 'حان وقت تغيير النموذج. حان وقت إعادة ربط القيمة بمن يصنعونها.',
                'q_ban_cta' => 'اكتشف كيف تغيّر تويزا قواعد اللعبة',
                'q_flow' => [
                    ['t' => 'وسطاء متعددون'],
                    ['t' => 'هوامش متتالية'],
                    ['t' => 'النقل والتخزين'],
                    ['t' => 'التسويق والتوزيع'],
                ],
                'q_cards' => [
                    ['t' => 'مهارة مبخوسة القيمة', 'd' => 'سنوات من الخبرة والشغف وإتقان الصنعة تُباع بثمن لا يعكس لا الوقت ولا الجودة ولا القيمة الحقيقية.'],
                    ['t' => 'الوسطاء يستحوذون على القيمة', 'd' => 'وسطاء كثر وهوامش كثيرة. يبقى الحرفي(ة) آخر السلسلة والأقلّ أجرًا.'],
                    ['t' => 'أسواق يصعب الوصول إليها', 'd' => 'قلة الظهور، قلة الفرص، وقلة الوسائل للوصول مباشرة إلى الزبناء المناسبين.'],
                    ['t' => 'دخل غير مستقر', 'd' => 'دخل ضعيف وغير منتظم، ونقص في الحماية والأدوات والمواكبة للتطور والاستثمار في المستقبل.'],
                ],
                'r_eyebrow' => 'جوابنا',
                'r_h1' => 'تغيير <em>قواعد</em> اللعبة.',
                'r_sub' => 'وماذا لو استعاد الحرفي أخيرًا مكانته كاملةً؟',
                'r_p' => 'نؤمن أن الحرفيين لم يعُد عليهم التكيّف مع نظام يُجحف بحقهم. <b>بل النظام هو الذي يجب أن يتطوّر.</b> تربط تويزا <b>الحرفيين ووحدات الإنتاج والمناطق والمؤسسات والشركاء</b> و<b>المستهلكين</b> ضمن نموذج فريد يخلق فيه كلٌّ منهم <b>قيمة أكبر</b>.',
                'r_cta' => 'لنبنِ حرفةً أكثر عدلاً',
                'r_pillars' => [
                    ['t' => 'التثمين', 'd' => 'إبراز المهارة.'],
                    ['t' => 'المواكبة', 'd' => 'تطوير الكفاءات.'],
                    ['t' => 'التسويق', 'd' => 'فتح أسواق جديدة.'],
                    ['t' => 'المشاركة', 'd' => 'توزيع الفرص.'],
                    ['t' => 'التنمية', 'd' => 'تنمية المناطق.'],
                ],
                'r_trust' => [
                    ['v' => 'قيمة أكبر للمبدعين'],
                    ['v' => 'فرص أكثر للجميع'],
                    ['v' => 'أسواق أوسع لمواهبنا'],
                    ['v' => 'أثر أكبر للمغرب'],
                ],
                'c_eyebrow' => 'مُبدعونا',
                'c_h2' => "لكل حرفيٍّ حكاية.\n<em>ولكل شريك الآن متجره الخاص.</em>",
                'c_sub' => 'في تويزا، لا نكتفي بعرض المنتجات على الإنترنت. بل نُنشئ واجهات رقمية حقيقية يستطيع فيها كل حرفي وكل شريك <b>سرد حكايتهم وإبراز مهاراتهم</b> و<b>تنمية نشاطهم</b> أمام مجتمع متفاعل.',
            ];
        }

        return [
            'h_eyebrow' => 'Artisans & Partenaires',
            'h_h1' => "Le patrimoine ne se conserve pas.\n<em>Il se fait vivre.</em>",
            'h_p1' => 'Chez TWIZA, nous croyons que les <b>savoir-faire</b> ne prennent toute leur valeur que lorsqu’ils créent des <b>opportunités</b> pour celles et ceux qui les portent.',
            'h_p2' => 'Nous construisons un <b>écosystème</b> où <b>artisans, unités de production, institutions, partenaires</b> et <b>consommateurs</b> contribuent ensemble à faire vivre ce patrimoine et à développer nos territoires.',
            'h_cta1' => 'Rejoindre l’écosystème TWIZA',
            'h_cta2' => 'Découvrir les artisans & partenaires',
            'stats' => [
                ['n' => '800+', 'l' => 'Artisans accompagnés'],
                ['n' => '60+', 'l' => 'Partenaires'],
                ['n' => '15+', 'l' => 'Territoires représentés'],
                ['n' => 'Un impact', 'l' => 'économique, social et culturel durable'],
            ],
            'q_eyebrow' => 'Pourquoi fallait-il inventer TWIZA ?',
            'q_h2' => "Les talents existent. Les marchés aussi.\n<em>Pourtant, ils se rencontrent rarement.</em>",
            'q_sub' => 'Le Maroc possède l’un des plus grands patrimoines artisanaux au monde. Pourtant, le modèle actuel ne permet pas à ceux qui créent cette richesse d’en vivre pleinement.',
            'q_band_l_label' => 'Elle crée de la valeur',
            'q_band_l_sub' => "3 jours de travail\n100% fait main",
            'q_band_l_amount' => '150 DH',
            'q_band_l_note' => 'pour l’artisan(e)',
            'q_band_c_title' => 'Entre de nombreuses mains…',
            'q_band_c_note1' => 'À chaque étape, la valeur augmente.',
            'q_band_c_note2' => 'Sauf pour celui qui crée.',
            'q_band_r_label' => 'Elle est vendue au consommateur',
            'q_band_r_amount' => '800 DH',
            'q_band_r_note' => 'ou plus',
            'q_band_r_sub' => "Sans son nom,\nsans son histoire,\nsans son territoire.",
            'q_cards_head' => 'Un modèle qui crée <em>des pertes</em> pour tous',
            'q_ban_pill1' => 'Le problème n’est pas le talent.',
            'q_ban_pill2' => 'C’est la manière dont il est connecté au marché.',
            'q_ban_text' => 'Il est temps de changer le modèle. Il est temps de reconnecter la valeur à ceux qui la créent.',
            'q_ban_cta' => 'Découvrez comment TWIZA change les règles du jeu',
            'q_flow' => [
                ['t' => 'Intermédiaires multiples'],
                ['t' => 'Marges successives'],
                ['t' => 'Transport et stockage'],
                ['t' => 'Marketing et distribution'],
            ],
            'q_cards' => [
                ['t' => 'Le savoir-faire sous-valorisé', 'd' => 'Des années d’expérience, de passion et de maîtrise artisanale vendues à un prix qui ne reflète ni le temps, ni la qualité, ni la valeur réelle.'],
                ['t' => 'Les intermédiaires captent la valeur', 'd' => 'Trop d’intermédiaires, trop de marges. L’artisan(e) reste le dernier de la chaîne et le moins payé(e).'],
                ['t' => 'Des marchés difficiles d’accès', 'd' => 'Peu de visibilité, peu d’opportunités, peu de moyens pour atteindre directement les bons clients.'],
                ['t' => 'Des revenus instables', 'd' => 'Revenus faibles et irréguliers, manque de protection, d’outils et d’accompagnement pour se développer et investir dans l’avenir.'],
            ],
            'r_eyebrow' => 'Notre réponse',
            'r_h1' => 'Changer les <em>règles</em> du jeu.',
            'r_sub' => 'Et si l’artisan retrouvait enfin toute sa place ?',
            'r_p' => 'Nous croyons que les artisans ne doivent plus s’adapter à un système qui les désavantage. <b>C’est le système qui doit évoluer.</b> TWIZA connecte les <b>artisans, les unités de production, les territoires, les institutions, les partenaires</b> et les <b>consommateurs</b> au sein d’un modèle unique où chacun <b>crée davantage de valeur</b>.',
            'r_cta' => 'Construisons un artisanat plus juste',
            'r_pillars' => [
                ['t' => 'Valoriser', 'd' => 'Révéler le savoir-faire.'],
                ['t' => 'Accompagner', 'd' => 'Développer les compétences.'],
                ['t' => 'Commercialiser', 'd' => 'Ouvrir de nouveaux marchés.'],
                ['t' => 'Partager', 'd' => 'Répartir les opportunités.'],
                ['t' => 'Développer', 'd' => 'Faire grandir les territoires.'],
            ],
            'r_trust' => [
                ['v' => 'Plus de valeur pour les créateurs'],
                ['v' => 'Plus d’opportunités pour tous'],
                ['v' => 'Plus de marchés pour nos talents'],
                ['v' => 'Plus d’impact pour le Maroc'],
            ],
            'c_eyebrow' => 'Nos créateurs',
            'c_h2' => "Chaque artisan a une histoire.\n<em>Chaque partenaire possède désormais sa boutique.</em>",
            'c_sub' => 'Chez TWIZA, nous ne mettons pas seulement les produits en ligne. Nous créons de véritables vitrines digitales où chaque artisan et chaque partenaire peuvent <b>raconter leur histoire, présenter leur savoir-faire</b> et <b>développer leur activité</b> auprès d’une communauté engagée.',
        ];
    }

    public function prepareCooperatives(array $rows)
    {
        foreach ($rows as &$row) {
            $row = $this->applyLangFallback($row);
            $row['name'] = trim((string) $row['name']);
            $row['image_url'] = _MODULE_DIR_ . 'twizasolidarity/' . 'views/img/placeholder.svg';
            $id = (int) $row['id_cooperative'];
            if ($id > 0) {
                $row['image_url'] = $this->imageUrl($id);
                $row['products_count'] = $this->countOffers($id);
            } else {
                $row['products_count'] = 0;
            }
            // TEMPORARY: every cooperative sits in territoire 11 (Khémisset), so
            // the badge repeats the same word on every card and says nothing.
            // Blanked here rather than in getTerritoireName() — the BO list
            // column and the territoire dropdown still need the real name.
            $row['territoire_name'] = self::HIDE_TERRITOIRE_BADGE
                ? ''
                : self::getTerritoireName((int) $row['id_territoire']);
            /* What this partner IS, and the eyebrow its page prints.
               196 pages said « Coopérative partenaire » from a literal in the
               template; 76 of those partners never declared that anywhere.
               An unknown or absent kind resolves to the neutral label rather
               than to the flattering one. */
            $row['partner_kind'] = PartnerKind::isValid($row['partner_kind'] ?? null)
                ? (string) $row['partner_kind']
                : PartnerKind::UNSPECIFIED;
            $row['partner_label'] = $this->t(PartnerKind::label($row['partner_kind']));
            $row['partner_makes_it'] = PartnerKind::makesWhatItSells($row['partner_kind']);

            /* ── F6 — naming the maker, when this partner is not one ──

               ONLY FOR A DECLARED INTERMEDIARY. A production unit has an empty
               `actual_producer_name` too and owes nothing; printing « fabriqué
               par » under a cooperative that made the thing itself would be
               noise at best and, on a page about authenticity, a suggestion
               that somebody else was involved.

               The resolved partner name wins over the free-text one. Both
               empty leaves this blank, and the template prints nothing —
               which is the honest state for a reseller nobody has asked yet,
               and the state ADR-291 stops from reaching `approved`. */
            $producer = trim((string) ($row['producer_partner_name'] ?? ''));

            if ($producer === '') {
                $producer = trim((string) ($row['producer_text'] ?? ''));
            }

            $row['partner_producer_name'] = PartnerKind::suppliesWhatOthersMake($row['partner_kind'])
                ? $producer
                : '';

            unset($row['producer_partner_name'], $row['producer_text']);
            $row['url'] = $this->getCooperativeUrl($row);
        }
        unset($row);

        return $rows;
    }

    public function getCooperativeUrl(array $cooperative)
    {
        return \Context::getContext()->link->getModuleLink('twizasolidarity', 'cooperative', [
            'id_cooperative' => (int) $cooperative['id_cooperative'],
            'rewrite' => isset($cooperative['link_rewrite']) ? $cooperative['link_rewrite'] : '',
        ]);
    }

    public function getListUrl()
    {
        return \Context::getContext()->link->getModuleLink('twizasolidarity', 'cooperatives');
    }

    public static function getTerritoireName($idTerritoire)
    {
        foreach (self::getTerritoires() as $territoire) {
            if ((int) $territoire['id'] === (int) $idTerritoire) {
                return $territoire['name'];
            }
        }

        return '';
    }

    private function landingUploadsUrl()
    {
        return \Context::getContext()->shop->getBaseURL(true) . 'modules/twizasolidarity/uploads/landing/';
    }

    protected function applyLangFallback(array $row)
    {
        if (!empty($row['name']) && !empty($row['description']) && !empty($row['link_rewrite'])) {
            return $row;
        }

        /* `ts_cooperative_lang` has no slug — the directory generates it — so
           only the name and description can fall back to another language. */
        $fallback = \Db::getInstance()->getRow(
            'SELECT `display_name` AS name, `short_description` AS description
               FROM `' . _DB_PREFIX_ . 'ts_cooperative_lang`
              WHERE `id_ts_cooperative` = ' . (int) $row['id_cooperative'] . '
                AND (TRIM(`display_name`) != "" OR TRIM(COALESCE(`short_description`, "")) != "")
              ORDER BY `id_lang` = ' . (int) \Configuration::get('PS_LANG_DEFAULT')
                . ' DESC, `id_lang` ASC'
        );

        if ($fallback) {
            foreach (['name', 'description'] as $field) {
                if (empty($row[$field]) && !empty($fallback[$field])) {
                    $row[$field] = $fallback[$field];
                }
            }
        }

        return $row;
    }

    public function landingDropImg($dir, array $imgMap, $key)
    {
        if (!empty($imgMap[$key]) && file_exists($dir . $imgMap[$key])) {
            @unlink($dir . $imgMap[$key]);
        }
    }

    public function ensureLandingDir()
    {
        $dir = _PS_MODULE_DIR_ . 'twizasolidarity/uploads/landing/';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir) && !file_exists($dir . 'index.php')) {
            @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\n");
        }

        return is_dir($dir);
    }

    public function landingBoImageField($slot, $label, $default, $imgMap)
    {
        $dir = _PS_MODULE_DIR_ . 'twizasolidarity/uploads/landing/';
        $variants = [];
        $any = false;
        foreach (\Language::getLanguages(true) as $l) {
            $key = $this->landingImgVariantKey($slot, $l['iso_code']);
            $has = !empty($imgMap[$key]) && file_exists($dir . $imgMap[$key]);
            $any = $any || $has;
            $variants[] = [
                'key' => $key,
                'iso' => $l['iso_code'],
                'name' => $l['name'],
                'url' => $has ? $this->landingUploadsUrl() . $imgMap[$key] : '',
            ];
        }

        return [
            'slot' => $slot,
            'label' => $label,
            'url' => $this->landingResolveImg($slot, $default, $imgMap),
            'variants' => $variants,
            'has_variant' => $any,
        ];
    }

    public function landingFormGroups()
    {
        $text = 'text';
        $area = 'textarea';

        return [
            [
                'title' => $this->t('1 · Héro'),
                'scalars' => [
                    ['h_eyebrow', $this->t('Surtitre'), $text],
                    ['h_h1', $this->t('Titre principal (2e ligne entre <em>…</em> = orange)'), $area],
                    ['h_p1', $this->t('Paragraphe 1 (balise <b> autorisée)'), $area],
                    ['h_p2', $this->t('Paragraphe 2 (balise <b> autorisée)'), $area],
                    ['h_cta1', $this->t('Bouton 1 (plein)'), $text],
                    ['h_cta2', $this->t('Bouton 2 (contour)'), $text],
                ],
                'repeat' => [
                    ['grp' => 'stats', 'label' => $this->t('Chiffres clés (4 — icône fixe selon la position)'), 'cols' => [['n', $this->t('Nombre'), $text], ['l', $this->t('Libellé'), $text]]],
                ],
                'images' => ['hero'],
            ],
            [
                'title' => $this->t('2 · Pourquoi inventer TWIZA'),
                'scalars' => [
                    ['q_eyebrow', $this->t('Surtitre'), $text],
                    ['q_h2', $this->t('Titre (2e ligne entre <em>…</em> = orange)'), $area],
                    ['q_sub', $this->t('Chapô'), $area],
                    ['q_band_l_label', $this->t('Bandeau — bloc gauche : titre'), $text],
                    ['q_band_l_sub', $this->t('Bandeau — bloc gauche : sous-texte'), $area],
                    ['q_band_l_amount', $this->t('Bandeau — bloc gauche : montant'), $text],
                    ['q_band_l_note', $this->t('Bandeau — bloc gauche : note'), $text],
                    ['q_band_c_title', $this->t('Bandeau — centre : titre du flux'), $text],
                    ['q_band_c_note1', $this->t('Bandeau — centre : note ligne 1'), $text],
                    ['q_band_c_note2', $this->t('Bandeau — centre : note ligne 2 (orange)'), $text],
                    ['q_band_r_label', $this->t('Bandeau — bloc droit : titre'), $text],
                    ['q_band_r_amount', $this->t('Bandeau — bloc droit : montant'), $text],
                    ['q_band_r_note', $this->t('Bandeau — bloc droit : note'), $text],
                    ['q_band_r_sub', $this->t('Bandeau — bloc droit : sous-texte'), $area],
                    ['q_cards_head', $this->t('Titre des cartes (partie entre <em>…</em> = orange)'), $text],
                    ['q_ban_pill1', $this->t('Bandeau final — pastille ligne 1'), $text],
                    ['q_ban_pill2', $this->t('Bandeau final — pastille ligne 2 (orange)'), $text],
                    ['q_ban_text', $this->t('Bandeau final — texte'), $area],
                    ['q_ban_cta', $this->t('Bandeau final — bouton'), $text],
                ],
                'repeat' => [
                    ['grp' => 'q_flow', 'label' => $this->t('Étapes de la chaîne de valeur (4 — icône fixe selon la position)'), 'cols' => [['t', $this->t('Libellé'), $text]]],
                    ['grp' => 'q_cards', 'label' => $this->t('Cartes « pertes » (4 — icône + photo fixes selon la position)'), 'cols' => [['t', $this->t('Titre'), $text], ['d', $this->t('Description'), $area]]],
                ],
                'images' => ['band', 'prob0', 'prob1', 'prob2', 'prob3'],
            ],
            [
                'title' => $this->t('3 · Notre réponse'),
                'scalars' => [
                    ['r_eyebrow', $this->t('Surtitre'), $text],
                    ['r_h1', $this->t('Titre (partie entre <em>…</em> = orange)'), $area],
                    ['r_sub', $this->t('Sous-titre'), $text],
                    ['r_p', $this->t('Texte (balise <b> autorisée)'), $area],
                    ['r_cta', $this->t('Bouton central'), $text],
                ],
                'repeat' => [
                    ['grp' => 'r_pillars', 'label' => $this->t('Piliers (5 — icône fixe selon la position)'), 'cols' => [['t', $this->t('Titre'), $text], ['d', $this->t('Description'), $text]]],
                    ['grp' => 'r_trust', 'label' => $this->t('Réassurance (4 — icône fixe selon la position)'), 'cols' => [['v', $this->t('Libellé'), $text]]],
                ],
                'images' => ['resp'],
            ],
            [
                'title' => $this->t('4 · Nos créateurs (chapeau de la liste)'),
                'scalars' => [
                    ['c_eyebrow', $this->t('Surtitre'), $text],
                    ['c_h2', $this->t('Titre (2e ligne entre <em>…</em> = orange)'), $area],
                    ['c_sub', $this->t('Texte (balise <b> autorisée)'), $area],
                ],
                'repeat' => [],
                'images' => ['crea'],
                'note' => $this->t('La liste des partenaires est affichée automatiquement sous ce chapeau.'),
            ],
        ];
    }

    public function saveLanding()
    {
        $langs = \Language::getLanguages(true);
        $post = \Tools::getValue('m');
        if (!is_array($post)) {
            $post = [];
        }
        $scalarKeys = $this->landingScalarKeys();
        $repeatables = $this->landingRepeatables();

        $values = [];
        foreach ($langs as $l) {
            $id = (int) $l['id_lang'];
            $rec = [];
            foreach ($scalarKeys as $k) {
                $rec[$k] = isset($post[$k][$id]) ? trim($post[$k][$id]) : '';
            }
            foreach ($repeatables as $grp => $cols) {
                $rec[$grp] = [];
                $rows = isset($post[$grp]) && is_array($post[$grp]) ? $post[$grp] : [];
                foreach ($rows as $row) {
                    $r = [];
                    foreach ($cols as $c) {
                        $r[$c] = isset($row[$c][$id]) ? trim($row[$c][$id]) : '';
                    }
                    $rec[$grp][] = $r;
                }
            }
            // base64 so PrestaShop's SQL/HTML escaping never mangles JSON that
            // legitimately contains HTML (<em>/<b>).
            $values[$id] = base64_encode(json_encode($rec, JSON_UNESCAPED_UNICODE));
        }
        \Configuration::updateValue(self::CONFIG_LANDING, $values);

        // images
        $this->ensureLandingDir();
        $dir = _PS_MODULE_DIR_ . 'twizasolidarity/uploads/landing/';
        $imgMap = json_decode((string) \Configuration::get(self::CONFIG_LANDING_IMG), true) ?: [];
        $errors = [];
        // The shared slot and its per-language variants come from the same form
        // and live in the same map, so one pass over both handles upload, replace
        // and reset — a variant used to be removable only from code.
        $keys = [];
        foreach (array_keys(self::LANDING_IMG_SLOTS) as $slot) {
            $keys[] = $slot;
            foreach (\Language::getLanguages(true) as $l) {
                $keys[] = $this->landingImgVariantKey($slot, $l['iso_code']);
            }
        }
        foreach ($keys as $key) {
            $field = 'img_' . $key;
            if (!empty($_FILES[$field]['name']) && empty($_FILES[$field]['error'])) {
                $err = \ImageManager::validateUpload($_FILES[$field], 4 * 1024 * 1024);
                if ($err) {
                    $errors[] = $key . ': ' . $err;
                    continue;
                }
                $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
                $ext = in_array($ext, ['jpg', 'jpeg', 'png', 'webp']) ? $ext : 'jpg';
                $filename = $key . '-' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES[$field]['tmp_name'], $dir . $filename)) {
                    $this->landingDropImg($dir, $imgMap, $key);
                    $imgMap[$key] = $filename;
                } else {
                    $errors[] = $key . ': ' . $this->t('échec du téléversement');
                }
            }
            if (\Tools::getValue('reset_' . $key)) {
                $this->landingDropImg($dir, $imgMap, $key);
                unset($imgMap[$key]);
            }
        }
        \Configuration::updateValue(self::CONFIG_LANDING_IMG, json_encode($imgMap, JSON_UNESCAPED_UNICODE));

        if ($errors) {
            return $this->displayError(implode('<br>', $errors));
        }

        return ($this->t('Contenu de la page « Artisans & Partenaires » enregistré.'));
    }
}
