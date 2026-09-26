<?php
/**
 * TWIZA Solidarity — the language a SCREEN is written in, and its direction.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS EXISTS, AND WHAT IT IS NOT.                                  │
 * │                                                                        │
 * │  `Context::getContext()->language` is ambient: PrestaShop sets it from  │
 * │  the employee's cookie, and any code in the same request may move it.   │
 * │  `CounterCustomer` did exactly that — it borrowed the shop language to  │
 * │  build a counter cart and never gave it back — and the cashier's screen │
 * │  turned Arabic mid-sale, product names included, on a French session.   │
 * │  The borrowing is now returned, and the screens no longer depend on     │
 * │  nobody ever doing it again.                                           │
 * │                                                                        │
 * │  THE EMPLOYEE'S OWN LANGUAGE IS THE ANSWER, with one exception written  │
 * │  below, because a cashier reads the screen, not the shop.               │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Infrastructure\PrestaShop;

final class EmployeeLanguage
{
    /**
     * The language this employee's screens are written in.
     *
     * THE EXCEPTION: an employee whose language is INSTALLED BUT SWITCHED OFF.
     * Employee 12 on this shop carries `id_lang = 1` and English is inactive —
     * its translations are not maintained and its product names are whatever
     * was imported years ago. Honouring it would hand a real cashier a screen
     * half in English and half in French. The shop's default language is used
     * instead, which is at least a language somebody keeps up to date.
     */
    public static function id(\Context $context): int
    {
        $employee = $context->employee ?? null;
        $idLang = ($employee !== null && (int) $employee->id_lang > 0)
            ? (int) $employee->id_lang
            : 0;

        if ($idLang > 0 && self::isActive($idLang)) {
            return $idLang;
        }

        return (int) \Configuration::get('PS_LANG_DEFAULT');
    }

    /** Right to left? Read from the language record, never from a list of codes. */
    public static function isRtl(int $idLang): bool
    {
        $language = new \Language($idLang);

        return \Validate::isLoadedObject($language) && (bool) $language->is_rtl;
    }

    /** `rtl` or `ltr`, ready for a `dir` attribute. */
    public static function direction(int $idLang): string
    {
        return self::isRtl($idLang) ? 'rtl' : 'ltr';
    }

    private static function isActive(int $idLang): bool
    {
        foreach (\Language::getLanguages(true) as $language) {
            if ((int) $language['id_lang'] === $idLang) {
                return true;
            }
        }

        return false;
    }
}
