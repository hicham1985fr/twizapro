/**
 * 2012 - 2025 HiPresta
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0).
 * It is also available through the world-wide-web at this URL: https://opensource.org/licenses/AFL-3.0
 *
 * @author    HiPresta <support@hipresta.com>
 * @copyright HiPresta 2025
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 *
 * @website   https://hipresta.com
 */
$(function(){
    $('.hi-send-verification-email').on('click', function(){
        $.ajax({
            type: 'POST',
            dataType: 'JSON',
            url: hiRecaptchaSettings.verifictionUrl,
            data: {
                secure_key: hiRecaptchaSettings.key,
                action: 'sendVerificationEmail'
            },
            success: function(response) {
                if (response.error) {
                    $('.hi-email-verification-notification').html(response.message);
                } else {
                    $('.hi-email-verification-notification')
                        .removeClass('alert-danger')
                        .addClass('alert-success')
                        .html(response.message);
                }
            }
        });

        return false;
    });
});