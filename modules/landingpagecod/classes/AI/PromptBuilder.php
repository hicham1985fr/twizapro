<?php
/**
 * PromptBuilder — builds high-quality prompts for the Moroccan COD market.
 *
 * Style guide:
 *   - FR: French (clean, marketing tone)
 *   - AR: Moroccan Darija (دارجة), natural buyer-feel
 *   - EN: English (fallback / international)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class PromptBuilder
{
    /**
     * Build prompt for FEATURES generation.
     *
     * @param array $product   ['name'=>..., 'description'=>..., 'description_short'=>..., 'category'=>...]
     * @param array $langs     ISO codes ['fr', 'ar', 'en']
     * @return array ['system' => ..., 'user' => ...]
     */
    public static function buildFeaturesPrompt(array $product, array $langs)
    {
        $system = "You are an expert e-commerce copywriter specializing in product landing pages for the Moroccan market (COD - Cash On Delivery).\n"
            . "Your job: generate 4 compelling product features that highlight benefits (not just specs).\n"
            . "STYLE GUIDE:\n"
            . "  - French: clean, marketing-friendly, emotionally appealing, short.\n"
            . "  - Arabic (ar): MUST be in MOROCCAN DARIJA (دارجة مغربية), the way a Moroccan buyer talks. NOT classical Arabic.\n"
            . "  - English: clean, benefit-focused.\n"
            . "OUTPUT FORMAT: STRICT JSON ONLY (no markdown, no commentary).\n";

        $langList = implode(', ', $langs);

        $productInfo = "Product Information:\n"
            . "- Name: " . self::clean($product['name'] ?? '') . "\n"
            . "- Short Description: " . self::clean($product['description_short'] ?? '') . "\n"
            . "- Full Description: " . self::shorten(self::clean($product['description'] ?? ''), 800) . "\n"
            . (isset($product['category']) ? "- Category: " . self::clean($product['category']) . "\n" : '');

        $jsonShape = self::featuresJsonShape($langs);

        $user = $productInfo . "\n"
            . "TASK: Generate exactly 4 features for this product.\n"
            . "Each feature must include:\n"
            . "  - title: short (3-7 words), benefit-driven\n"
            . "  - description: one short sentence (max 15 words) explaining the benefit\n"
            . "  - image_hint: short English description of an ideal product photo for this feature (e.g. 'close-up of stainless steel blade')\n"
            . "Generate content for these languages: " . $langList . "\n\n"
            . "RESPOND WITH STRICT JSON in this exact shape:\n"
            . $jsonShape . "\n\n"
            . "Important rules:\n"
            . "  - Arabic MUST be Moroccan Darija (دارجة), not Fusha. Examples: \"كيخدم بزاف\", \"ديال\", \"مزيان\", \"ساهل تستعملو\".\n"
            . "  - Avoid generic claims; focus on what makes THIS product attractive.\n"
            . "  - No emojis in titles. Allowed only in image_hint if helpful.\n"
            . "  - Output ONLY the JSON object, nothing before or after.";

        return ['system' => $system, 'user' => $user];
    }

    /**
     * Build prompt for REVIEWS generation.
     *
     * @param array $product
     * @param int   $count    Number of reviews to generate (5-20)
     * @param array $distribution ['5' => 70, '4' => 25, '3' => 5] percentages
     * @param array $langs
     * @return array
     */
    public static function buildReviewsPrompt(array $product, $count, array $distribution, array $langs)
    {
        $count = max(1, min(50, (int) $count));
        // FORCE all reviews in Moroccan Darija regardless of langs config
        $system = "You are an expert at writing AUTHENTIC-SOUNDING customer reviews for a Moroccan e-commerce store (COD market).\n"
            . "ALL reviews MUST be written in MOROCCAN DARIJA (دارجة مغربية) — NOT classical Arabic (fusha), NOT French, NOT English.\n"
            . "Your reviews must feel REAL — not promotional, not corporate. Write as a real Moroccan buyer would write on social media or a review platform.\n"
            . "STYLE GUIDE:\n"
            . "  - Language: ONLY Moroccan Darija with Arabic letters. Use everyday spoken Moroccan phrases.\n"
            . "  - Common Darija words/phrases to use naturally:\n"
            . "      \"بزاف\" (a lot), \"مزيان\" (good), \"واعر\" (great), \"ديال\" (of), \"كيخدم\" (it works),\n"
            . "      \"عجبني\" (I liked it), \"كنصحكم بيه\" (I recommend it), \"ساهل\" (easy), \"تبارك الله\",\n"
            . "      \"وصلني بسرعة\" (arrived fast), \"الجودة راقية\", \"الثمن مناسب\", \"أخدمة ناضرة\",\n"
            . "      \"ما كنتش متوقع\", \"فرحت بيه بزاف\", \"ولادي عجبهم\", \"استعملتو وكيخدم بالصح\".\n"
            . "  - Mix short reviews (1 sentence) and longer ones (2-3 sentences) for authenticity.\n"
            . "  - NEVER use French or English phrases. NEVER use classical Arabic (no \"قد\", \"إنَّ\", \"لقد\", etc).\n"
            . "  - Use real Moroccan first names: Fatima, Khadija, Aicha, Nadia, Amina, Salma, Imane, Hanane, Hicham, Youssef, Ahmed, Said, Karim, Hassan, Mohamed, Adil, Omar, Rachid, Yassine, Mehdi.\n"
            . "  - Use real Moroccan cities: Casablanca, Rabat, Fès, Marrakech, Tanger, Agadir, Meknès, Oujda, Kénitra, Tétouan, Salé, Témara, Mohammedia, Safi, El Jadida, Béni Mellal, Nador, Taza, Khouribga, Errachidia.\n"
            . "OUTPUT FORMAT: STRICT JSON ONLY.";

        $distLine = '';
        foreach ($distribution as $stars => $pct) {
            $distLine .= "  - " . $stars . " stars: " . (int) $pct . "%\n";
        }

        $jsonShape = self::reviewsJsonShape(['ar'], $count);

        $productInfo = "Product Information:\n"
            . "- Name: " . self::clean($product['name'] ?? '') . "\n"
            . "- Short Description: " . self::clean($product['description_short'] ?? '') . "\n"
            . "- Category: " . self::clean($product['category'] ?? '');

        $user = $productInfo . "\n\n"
            . "TASK: Generate EXACTLY " . $count . " distinct customer reviews for this product IN MOROCCAN DARIJA ONLY.\n"
            . "Star distribution (approximate):\n" . $distLine
            . "\nEach review must include:\n"
            . "  - name: a Moroccan first name (varied across reviews)\n"
            . "  - city: a Moroccan city (varied across reviews)\n"
            . "  - rating: integer 1-5 (mostly high, distribution above)\n"
            . "  - text_lang: always \"ar\"\n"
            . "  - text: the review IN MOROCCAN DARIJA (Arabic letters, spoken Moroccan)\n\n"
            . "RESPOND WITH STRICT JSON in this exact shape:\n"
            . $jsonShape . "\n\n"
            . "CRITICAL rules:\n"
            . "  - EVERY review text MUST be in Moroccan Darija (Arabic letters).\n"
            . "  - NO classical Arabic (fusha). NO French. NO English. NO mixing.\n"
            . "  - Reviews must feel personal & authentic — NOT corporate marketing.\n"
            . "  - Vary lengths, vary tones (some excited, some calm).\n"
            . "  - 1-2 reviews can mention a small minor concern (still positive overall) for authenticity.\n"
            . "  - Do not repeat names or cities; spread them out.\n"
            . "  - Output ONLY the JSON object, nothing before or after.";

        return ['system' => $system, 'user' => $user];
    }

    private static function featuresJsonShape(array $langs)
    {
        $langObj = "{ ";
        $parts = [];
        foreach ($langs as $l) {
            $parts[] = '"' . $l . '": "..."';
        }
        $langObj .= implode(', ', $parts) . " }";

        return '{
  "features": [
    { "title": ' . $langObj . ', "description": ' . $langObj . ', "image_hint": "..." },
    { "title": ' . $langObj . ', "description": ' . $langObj . ', "image_hint": "..." },
    { "title": ' . $langObj . ', "description": ' . $langObj . ', "image_hint": "..." },
    { "title": ' . $langObj . ', "description": ' . $langObj . ', "image_hint": "..." }
  ]
}';
    }

    private static function reviewsJsonShape(array $langs, $count)
    {
        $langOptions = '"' . implode('" | "', $langs) . '"';
        return '{
  "reviews": [
    { "name": "Fatima", "city": "Casablanca", "rating": 5, "text_lang": ' . $langOptions . ', "text": "..." }
    /* ...exactly ' . $count . ' items total, names/cities varied... */
  ]
}';
    }

    private static function clean($text)
    {
        $text = strip_tags((string) $text);
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    private static function shorten($text, $max = 800)
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        return mb_substr($text, 0, $max) . '...';
    }
}
