<?php
/**
 * AdminLandingAIController — AJAX endpoint for AI generation & settings.
 *
 * Actions (POST):
 *   - testConnection  : test a provider with a key
 *   - saveProvider    : save provider config (encrypted)
 *   - deleteProvider  : remove a provider
 *   - generateFeatures: generate features for a product
 *   - generateReviews : generate reviews for a product
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'landingpagecod/classes/AI/AIProviderFactory.php';
require_once _PS_MODULE_DIR_ . 'landingpagecod/classes/AI/PromptBuilder.php';
require_once _PS_MODULE_DIR_ . 'landingpagecod/classes/LpcodProductLanding.php';

class AdminLandingAIController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->context = Context::getContext();
        parent::__construct();
    }

    public function postProcess()
    {
        // Permission check: must be a logged-in employee with admin access.
        if (!$this->context->employee || !$this->context->employee->isLoggedBack()) {
            $this->jsonFail('Unauthorized');
        }

        $action = Tools::getValue('action');

        try {
            switch ($action) {
                case 'testConnection':
                    $this->actionTestConnection();
                    break;
                case 'saveProvider':
                    $this->actionSaveProvider();
                    break;
                case 'deleteProvider':
                    $this->actionDeleteProvider();
                    break;
                case 'generateFeatures':
                    $this->actionGenerateFeatures();
                    break;
                case 'generateReviews':
                    $this->actionGenerateReviews();
                    break;
                default:
                    $this->jsonFail('Unknown action: ' . $action);
            }
        } catch (\Throwable $t) {
            PrestaShopLogger::addLog('[LandingPageCod AI] ' . $t->getMessage(), 3);
            $this->jsonFail($t->getMessage());
        }
    }

    /* ──────────────── Actions ──────────────── */

    private function actionTestConnection()
    {
        $providerKey = Tools::getValue('provider_key', 'gemini');
        $apiKey = Tools::getValue('api_key', '');
        $model = Tools::getValue('model', '');

        if (empty($apiKey)) {
            $this->jsonFail('API key is required');
        }

        $provider = AIProviderFactory::makeForTest($providerKey, $apiKey, $model);
        if (!$provider) {
            $this->jsonFail('Unknown provider: ' . $providerKey);
        }

        $result = $provider->testConnection();
        $this->jsonResponse($result['success'], $result['message']);
    }

    private function actionSaveProvider()
    {
        $providerKey = Tools::getValue('provider_key');
        $apiKey = Tools::getValue('api_key', '');
        $model = Tools::getValue('model', '');
        $isActive = (int) Tools::getValue('is_active', 1);
        $isDefault = (int) Tools::getValue('is_default', 0);

        if (empty($providerKey)) {
            $this->jsonFail('provider_key required');
        }

        $registry = AIProviderFactory::getRegistry();
        if (!isset($registry[$providerKey])) {
            $this->jsonFail('Unknown provider: ' . $providerKey);
        }

        // If keeping existing key (sentinel), reload it from DB
        $existing = AIConfig::getProvider($providerKey);
        if ($apiKey === '___KEEP___' && $existing) {
            $apiKey = $existing['api_key'];
        }

        $className = $registry[$providerKey];
        $tmpInstance = new $className();
        $displayName = $tmpInstance->getDisplayName();

        $ok = AIConfig::saveProvider($providerKey, $displayName, $apiKey, $model, null, $isActive, $isDefault);
        if (!$ok) {
            $this->jsonFail('Failed to save provider');
        }
        $this->jsonResponse(true, 'Provider saved successfully');
    }

    private function actionDeleteProvider()
    {
        $providerKey = Tools::getValue('provider_key');
        if (empty($providerKey)) {
            $this->jsonFail('provider_key required');
        }
        $ok = AIConfig::deleteProvider($providerKey);
        $this->jsonResponse((bool) $ok, $ok ? 'Provider deleted' : 'Delete failed');
    }

    private function actionGenerateFeatures()
    {
        $idProduct = (int) Tools::getValue('id_product');
        $providerKey = Tools::getValue('provider_key', '');
        if (!$idProduct) {
            $this->jsonFail('id_product required');
        }

        $provider = $providerKey
            ? AIProviderFactory::make($providerKey)
            : AIProviderFactory::makeDefault();

        if (!$provider) {
            $this->jsonFail('No AI provider configured. Configure one first in module settings.');
        }

        $product = $this->loadProductData($idProduct);
        $langs = $this->getEnabledLangs();

        $prompts = PromptBuilder::buildFeaturesPrompt($product, $langs);

        $start = microtime(true);
        $result = $provider->chat($prompts['system'], $prompts['user'], [
            'temperature' => 0.85,
            'max_tokens'  => 4096,
            'json_mode'   => true,
        ]);
        $duration = (int) ((microtime(true) - $start) * 1000);

        AIConfig::logGeneration(
            $idProduct,
            $provider->getKey(),
            method_exists($provider, 'getDefaultModel') ? '' : '',
            'features',
            $result['tokens_in'] ?? 0,
            $result['tokens_out'] ?? 0,
            $result['success'] ?? false,
            $result['error'] ?? null,
            $duration
        );

        if (!$result['success']) {
            $this->jsonFail('Generation failed: ' . $result['error']);
        }

        $parsed = $this->parseJson($provider, $result['text']);
        if (!isset($parsed['features']) || !is_array($parsed['features'])) {
            $this->jsonFail('Invalid response shape (no features key)');
        }

        $this->jsonResponse(true, 'Generated', [
            'features'   => array_values($parsed['features']),
            'tokens_in'  => $result['tokens_in'],
            'tokens_out' => $result['tokens_out'],
            'duration_ms' => $duration,
        ]);
    }

    private function actionGenerateReviews()
    {
        $idProduct = (int) Tools::getValue('id_product');
        $count = (int) Tools::getValue('count', 10);
        $providerKey = Tools::getValue('provider_key', '');
        $distRaw = Tools::getValue('distribution', '5:70,4:25,3:5');

        if (!$idProduct) {
            $this->jsonFail('id_product required');
        }

        $count = max(1, min(50, $count));
        $distribution = $this->parseDistribution($distRaw);

        $provider = $providerKey
            ? AIProviderFactory::make($providerKey)
            : AIProviderFactory::makeDefault();

        if (!$provider) {
            $this->jsonFail('No AI provider configured');
        }

        $product = $this->loadProductData($idProduct);
        $langs = $this->getEnabledLangs();

        $prompts = PromptBuilder::buildReviewsPrompt($product, $count, $distribution, $langs);

        $start = microtime(true);
        $result = $provider->chat($prompts['system'], $prompts['user'], [
            'temperature' => 0.9,
            'max_tokens'  => 8192,
            'json_mode'   => true,
        ]);
        $duration = (int) ((microtime(true) - $start) * 1000);

        AIConfig::logGeneration(
            $idProduct,
            $provider->getKey(),
            '',
            'reviews',
            $result['tokens_in'] ?? 0,
            $result['tokens_out'] ?? 0,
            $result['success'] ?? false,
            $result['error'] ?? null,
            $duration
        );

        if (!$result['success']) {
            $this->jsonFail('Generation failed: ' . $result['error']);
        }

        $parsed = $this->parseJson($provider, $result['text']);
        if (!isset($parsed['reviews']) || !is_array($parsed['reviews'])) {
            $this->jsonFail('Invalid response shape (no reviews key)');
        }

        $this->jsonResponse(true, 'Generated', [
            'reviews'    => array_values($parsed['reviews']),
            'tokens_in'  => $result['tokens_in'],
            'tokens_out' => $result['tokens_out'],
            'duration_ms' => $duration,
        ]);
    }

    /* ──────────────── Helpers ──────────────── */

    private function loadProductData($idProduct)
    {
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $product = new Product($idProduct, false, $idLang);
        if (!Validate::isLoadedObject($product)) {
            throw new Exception('Product not found');
        }
        $catName = '';
        if ($product->id_category_default) {
            $cat = new Category((int) $product->id_category_default, $idLang);
            if (Validate::isLoadedObject($cat)) {
                $catName = (string) $cat->name;
            }
        }
        return [
            'name'              => (string) $product->name,
            'description'       => (string) $product->description,
            'description_short' => (string) $product->description_short,
            'category'          => $catName,
        ];
    }

    private function getEnabledLangs()
    {
        $raw = Configuration::get('LANDINGPAGECOD_AI_LANGS');
        if (!$raw) {
            return ['fr', 'ar'];
        }
        $codes = array_filter(array_map('trim', explode(',', $raw)));
        return $codes ?: ['fr', 'ar'];
    }

    private function parseDistribution($raw)
    {
        $out = [];
        foreach (explode(',', (string) $raw) as $pair) {
            $p = explode(':', $pair);
            if (count($p) === 2) {
                $out[(int) $p[0]] = (int) $p[1];
            }
        }
        if (empty($out)) {
            $out = [5 => 70, 4 => 25, 3 => 5];
        }
        return $out;
    }

    private function parseJson($provider, $text)
    {
        // Use the abstract provider's helper via reflection-friendly fallback
        $decoded = json_decode($text, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }
        if (preg_match('/```(?:json)?\s*([\s\S]*?)```/i', $text, $m)) {
            $decoded = json_decode(trim($m[1]), true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $candidate = substr($text, $start, $end - $start + 1);
            $decoded = json_decode($candidate, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        return null;
    }

    /* ──────────────── JSON responses ──────────────── */

    private function jsonResponse($success, $message, array $extra = [])
    {
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');
        $payload = array_merge([
            'success' => (bool) $success,
            'message' => (string) $message,
        ], $extra);
        die(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function jsonFail($message)
    {
        $this->jsonResponse(false, $message);
    }
}
