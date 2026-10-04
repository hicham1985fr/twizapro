<?php
/**
 * TWIZA Solidarity — an employee's preview of a partner page nobody else sees.
 *
 * A demonstration partner is never public (ADR-303). The owner still wants to
 * see what its page shows — its badges above all (2026-10-04). The partners
 * screen therefore links each demo partner's page with a token only the back
 * office can make: the employee's id and a hash keyed by the shop's secret.
 * The admin cookie cannot serve here — it is scoped to the admin folder and a
 * storefront request never carries it.
 *
 * A preview is the employee's, never a visitor's: a page opened this way says
 * so in a banner and asks search engines not to index it.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class PartnerPreview
{
    public const PARAM_EMPLOYEE = 'ts_preview';
    public const PARAM_TOKEN = 'ts_token';

    public static function token(int $idPartner, int $idEmployee): string
    {
        /* Keyed by the shop's own secret. Without it there is no token at
           all, and isValid() refuses every preview. */
        if (!defined('_COOKIE_KEY_') || (string) _COOKIE_KEY_ === '') {
            return '';
        }

        return hash_hmac('sha256', 'ts-partner-preview|' . $idPartner . '|' . $idEmployee, (string) _COOKIE_KEY_);
    }

    /** Does this request carry a valid preview of this partner by an active employee? */
    public static function isValid(int $idPartner, int $idEmployee, string $token): bool
    {
        if ($idPartner < 1 || $idEmployee < 1 || $token === '') {
            return false;
        }

        try {
            $employee = new \Employee($idEmployee);
        } catch (\Throwable $e) {
            return false;
        }

        $expected = self::token($idPartner, $idEmployee);

        return $expected !== '' && \Validate::isLoadedObject($employee) && (int) $employee->active === 1
            && hash_equals($expected, $token);
    }

    /** @return array<string, int|string> the URL parameters of a preview */
    public static function params(int $idPartner, int $idEmployee): array
    {
        return [self::PARAM_EMPLOYEE => $idEmployee, self::PARAM_TOKEN => self::token($idPartner, $idEmployee)];
    }
}
