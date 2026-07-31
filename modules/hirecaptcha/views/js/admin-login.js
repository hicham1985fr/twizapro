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
    var $adminForm = $('#login_form');
    var html = '<div class="form-group">\
                    <div id="hi_recaptcha_admin"></div>\
                </div>';
    if ($('#hi_recaptcha_admin').length == 0) {
        if (hirecaptchaSize == 'invisible' && recaptcha_position_admin != 'inline') {
            $('#login-panel').append(html);
        } else {
            $(html).insertBefore($adminForm.find('[name="submitLogin"]').parent());
        }
    }

    if (hirVersion == 3) {
        if ($('input[name="g-recaptcha-response-admin"]').length == 0) {
            $adminForm.append('<input type="hidden" name="g-recaptcha-response-admin" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Admin">');
        }
    }
});

var adminWidget;

var hirecaptchaOnloadCallback = function() {
    var adminCaptchaCounter = 0;
    var adminCaptchaInterval = setInterval(function() {
        adminCaptchaCounter++;
        if ($('#hi_recaptcha_admin').length > 0) {
            clearInterval(adminCaptchaInterval);

            try {
                if (hirVersion == 2 && hirecaptchaSize == 'invisible') {
                    adminWidget = grecaptcha.render('hi_recaptcha_admin', {
                        'sitekey' : hiRecaptchaSiteKey,
                        'theme' : hirecaptchaTheme,
                        'size' : hirecaptchaSize,
                        'callback': hirecaptcha_doAjaxLogin,
                        'badge': recaptcha_position_admin
                    });
                } else {
                    adminWidget = grecaptcha.render('hi_recaptcha_admin', {
                        'sitekey' : hiRecaptchaSiteKey,
                        'theme' : hirecaptchaTheme,
                        'size' : hirecaptchaSize,
                        'badge': recaptcha_position_admin
                    });
                }
            } catch(error) {}
        } else if (contactCaptchaCounter >= 20) {
            // stop the loop after 20 attempts
            clearInterval(adminCaptchaInterval);
        }
    }, 200);
}

var hirecaptchaOnloadCallback3 = function() {
    var adminCaptchaCounter = 0;
    var adminCaptchaInterval = setInterval(function() {
        adminCaptchaCounter++;
        if ($('#hi_recaptcha_admin').length > 0) {
            clearInterval(adminCaptchaInterval);

            try {
                adminWidget = grecaptcha.render('hi_recaptcha_admin', {
                    sitekey: hiRecaptchaSiteKey,
                    theme: hirecaptchaTheme,
                    size: 'invisible',
                    badge: recaptcha_position_admin
                });
            } catch(error) {}
        } else if (contactCaptchaCounter >= 20) {
            // stop the loop after 20 attempts
            clearInterval(adminCaptchaInterval);
        }
    }, 200);
}

function validateInvisibleRecaptcha(widget_id) {
    grecaptcha.execute(widget_id);
}

function validateInvisibleRecaptcha3(action) {
    grecaptcha.execute(0, {action: action}).then(function(token) {
        $('[data-action="'+action+'"]').val(token);

        hirecaptcha_doAjaxLogin($('#redirect').val());
    });
}

function doAjaxLogin() {
    if (hirecaptchaSize == 'invisible') {
        if (hirVersion == 2) {
            validateInvisibleRecaptcha();
        } else {
            validateInvisibleRecaptcha3('Admin');
        }
    } else {
        hirecaptcha_doAjaxLogin($('#redirect').val());
    }

    return false;
}

function hirecaptcha_doAjaxLogin(redirect) {
    $('#error').hide();
    $('#login_form').fadeIn('slow', function() {
        if (hirVersion == 2) {
            var g_response = grecaptcha.getResponse(adminWidget);
        } else {
            var g_response = $('input[name="g-recaptcha-response-admin"]').val();
        }
        $.ajax({
            type: "POST",
            headers: { "cache-control": "no-cache" },
            url: "index.php" + '?rand=' + new Date().getTime(),
            async: true,
            dataType: "json",
            data: {
                ajax: "1",
                token: "",
                controller: "AdminLogin",
                submitLogin: "1",
                passwd: $('#passwd').val(),
                email: $('#email').val(),
                redirect: redirect,
                stay_logged_in: $('#stay_logged_in:checked').val(),
                'g-recaptcha-response': g_response
            },
            beforeSend: function() {
                feedbackSubmit();
                l.start();
            },
            success: function(jsonData) {
                if (jsonData.hasErrors) {
                    displayErrors(jsonData.errors);
                    l.stop();
                    if (hirVersion == 2) {
                        grecaptcha.reset(adminWidget);
                    } else {
                        grecaptcha.execute(0, {action: 'Admin'}).then(function(token) {
                            $('input[name="g-recaptcha-response-admin"]').val(token);
                        });
                    }
                } else {
                    window.location.assign(jsonData.redirect);
                }
            },
            error: function(XMLHttpRequest, textStatus, errorThrown) {
                l.stop();
                $('#error').html('<h3>TECHNICAL ERROR:</h3><p>Details: Error thrown: ' + XMLHttpRequest + '</p><p>Text status: ' + textStatus + '</p>').removeClass('hide');
                $('#login_form').fadeOut('slow');
            }
        });
    });
}