<?php
/**
 * AIConfig — manages provider settings stored in DB.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/EncryptionHelper.php';

class AIConfig
{
    const TABLE = 'landingpagecod_ai_provider';

    /**
     * Get all configured providers (with decrypted keys).
     * @return array<array>
     */
    public static function getAllProviders()
    {
        $rows = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '` ORDER BY id_provider ASC'
        );
        if (!$rows) {
            return [];
        }
        foreach ($rows as &$r) {
            $r['api_key'] = EncryptionHelper::decrypt($r['api_key_enc']);
            $r['api_key_masked'] = EncryptionHelper::mask($r['api_key']);
        }
        return $rows;
    }

    /**
     * Get a single provider by its key (e.g. 'gemini').
     */
    public static function getProvider($providerKey)
    {
        $row = Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `provider_key` = "' . pSQL($providerKey) . '"'
        );
        if (!$row) {
            return null;
        }
        $row['api_key'] = EncryptionHelper::decrypt($row['api_key_enc']);
        return $row;
    }

    /**
     * Save (insert or update) a provider configuration.
     */
    public static function saveProvider($providerKey, $displayName, $apiKey, $model, $endpoint = null, $isActive = 1, $isDefault = 0)
    {
        $existing = self::getProvider($providerKey);
        $now = date('Y-m-d H:i:s');

        $data = [
            'display_name' => pSQL($displayName),
            'api_key_enc'  => pSQL(EncryptionHelper::encrypt($apiKey), true),
            'model'        => pSQL($model),
            'endpoint'     => $endpoint ? pSQL($endpoint) : null,
            'is_active'    => (int) $isActive,
            'is_default'   => (int) $isDefault,
            'date_upd'     => $now,
        ];

        if ($existing) {
            return Db::getInstance()->update(
                self::TABLE,
                $data,
                'id_provider = ' . (int) $existing['id_provider']
            );
        }

        $data['provider_key'] = pSQL($providerKey);
        $data['date_add'] = $now;
        return Db::getInstance()->insert(self::TABLE, $data);
    }

    /**
     * Get the default provider (or first active if no default set).
     */
    public static function getDefaultProvider()
    {
        $row = Db::getInstance(_PS_USE_SQL_SLAVE_)->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . self::TABLE . '`
             WHERE `is_active` = 1
             ORDER BY `is_default` DESC, `id_provider` ASC'
        );
        if (!$row) {
            return null;
        }
        $row['api_key'] = EncryptionHelper::decrypt($row['api_key_enc']);
        return $row;
    }

    /**
     * Delete a provider by key.
     */
    public static function deleteProvider($providerKey)
    {
        return Db::getInstance()->delete(self::TABLE, '`provider_key` = "' . pSQL($providerKey) . '"');
    }

    /**
     * Log an AI generation event.
     */
    public static function logGeneration($idProduct, $providerKey, $model, $type, $tokensIn, $tokensOut, $success, $error = null, $durationMs = 0)
    {
        return Db::getInstance()->insert('landingpagecod_ai_log', [
            'id_product'    => (int) $idProduct,
            'provider_key'  => pSQL($providerKey),
            'model'         => pSQL((string) $model),
            'gen_type'      => pSQL($type),
            'tokens_in'     => (int) $tokensIn,
            'tokens_out'    => (int) $tokensOut,
            'success'       => $success ? 1 : 0,
            'error_message' => $error ? pSQL((string) $error, true) : null,
            'duration_ms'   => (int) $durationMs,
            'date_add'      => date('Y-m-d H:i:s'),
        ]);
    }
}
