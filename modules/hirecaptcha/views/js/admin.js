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
$(document).ready(function() {
    if ($('[name="recaptcha_version"]:checked').val() == 2 && $('[name="recaptcha_type"]:checked').val() != 2) {
        $('.hi-recaptcha-invisible-position').addClass('hi-module-hide');
    }

    $('[name="recaptcha_version"]').on('change', function() {
        if($('[name="recaptcha_version"]:checked').val() == 3) {
            $('.recaptcha-type').addClass('hi-module-hide');
            $('.recaptcha_min_score').removeClass('hi-module-hide');
        } else {
            $('.recaptcha-type').removeClass('hi-module-hide');
            $('.recaptcha_min_score').addClass('hi-module-hide');
        }
    });

    $('[name="recaptcha_version"], [name="recaptcha_type"]').on('change', function(){
        if ($('[name="recaptcha_version"]:checked').val() == 2 && $('[name="recaptcha_type"]:checked').val() != 2) {
            $('.hi-recaptcha-invisible-position').addClass('hi-module-hide');

            $('.hi-recaptcha-size').removeClass('hi-module-hide');
        } else {
            $('.hi-recaptcha-invisible-position').removeClass('hi-module-hide');

            $('.hi-recaptcha-size').addClass('hi-module-hide');
        }

        if ($('[name="recaptcha_version"]:checked').val() == 3) {
            $('.site_key_2_checkbox, .site_key_2_invisible').addClass('hi-module-hide');
            $('.site_key_3').removeClass('hi-module-hide');
        } else {
            if ($('[name="recaptcha_type"]:checked').val() == 1) {
                $('.site_key_3, .site_key_2_invisible').addClass('hi-module-hide');
                $('.site_key_2_checkbox').removeClass('hi-module-hide');
            } else {
                $('.site_key_3, .site_key_2_checkbox').addClass('hi-module-hide');
                $('.site_key_2_invisible').removeClass('hi-module-hide');
            }
        }
    });

    $('#form-hiemailverification').hiPrestaTable({
        friendlyName: 'EmailVerification',
        secureKey: hirecaptcha_secure_key,
        ajaxUrl: hirecaptcha_admin_controller,
        identifier: 'id_hiemailverification'
    });
    
    $('#form-hirecaptchalog').hiPrestaTable({
        friendlyName: 'RecaptchaLogs',
        secureKey: hirecaptcha_secure_key,
        ajaxUrl: hirecaptcha_admin_controller,
        identifier: 'id_hirecaptchalog'
    });
    
    $(document).on('click', '#desc-hiemailverification-import', function(e) {
        e.preventDefault();
        var $this = $(this);

        $.ajax({
            type: 'POST',
            dataType: 'JSON',
            url: hirecaptcha_admin_controller,
            data: {
                ajax: true,
                action: 'importExistingCustomers',
                secure_key: hirecaptcha_secure_key,
            },
            beforeSend: function() {
                $this.find('i').removeClass('process-icon-import').addClass('process-icon-refresh icon-spin');
            },
            success: function(response) {
                $this.find('i').removeClass('process-icon-refresh icon-spin').addClass('process-icon-import');

                if (response.error) {
                    showErrorMessage(response.error);
                } else {
                    showSuccessMessage(response.message);
                    var form = $this.closest('form').attr('id');
                    $('#' + form).replaceWith(response.content);
                }
            },
            error: function(jqXHR, error, errorThrown) {
                $this.find('i').removeClass('process-icon-refresh icon-spin').addClass('process-icon-import');

                if (jqXHR.status && jqXHR.status == 400) {
                    showErrorMessage(jqXHR.responseText);
                } else {
                    showErrorMessage(ajaxErrorMessage);
                }
            }
        });
    });

    if ($('#recaptcha_countries').length > 0) {
        $('#recaptcha_countries').select2({
            multiple: true,
            theme: 'bootstrap',
            width: '90%',
            placeholder: select2Placeholder
        });
    }

    $(document).on('click', '.hi-recaptcha-reset-selector', function(e) {
        e.preventDefault();

        $(this).closest('.hi-recaptcha-selector-form-input').find('input').val($(this).attr('data-default-selector'));
    });
});