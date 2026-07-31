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
var hiRecaptcha = {
    getToken: function(idForm) {
        return {
            token: grecaptcha.getResponse(window[idForm]),
            idForm: idForm,
        }
    },
    validateCustomForm: function(idForm) {
        // No need any actions here just yet
        // console.log(idForm);
    },
    onloadContactInvisibleRecaptcha: function() {
        var $element = $(hiRecaptchaSettings.contactFormButtonSelector);
        $element.on('click', function() {
            if (hiRecaptchaSettings.version == 2) {
                validateInvisibleRecaptcha(contactWidget);
            } else {
                validateInvisibleRecaptcha3('Contact');
            }
            return false;
        });
    },

    onSubmitContact: function() {
        if (hiRecaptchaSettings.size == 'invisible') {
            $(hiRecaptchaSettings.contactFormSelector).submit();
        }
    },

    onloadInvisibleRecaptchaRegistration: function() {
        var $element = $(hiRecaptchaSettings.registrationFormButtonSelector);
        let regForm = document.querySelector(hiRecaptchaSettings.registrationFormSelector);
        $element.on('click', function() {
            // JS submit function bypasses browsers built-in form validation
            // so here we check them manually
            if (regForm.checkValidity()) {
                if (hiRecaptchaSettings.version == 2) {
                    validateInvisibleRecaptcha(authWidget);
                } else {
                    validateInvisibleRecaptcha3('Registration');
                }
            } else {
                regForm.reportValidity();
            }
    
            return false;
        });
    },

    onSubmitRegistration: function() {
        if(hiRecaptchaSettings.size == 'invisible') {
            let regForm = document.querySelector(hiRecaptchaSettings.registrationFormSelector);
            if(hiRecaptchaSettings.psv >= 1.7) {
                regForm.submit();
            } else {
                if (regForm) {
                    regForm.submit();
                }

                // We're skipping dynamic aspect for PS 1.6 specific selectors
                // OPC invisible reCAPTCHA
                if ($('#new_account_form #submitAccount').length || $('#new_account_form #submitGuestAccount').length) {
                    $('.hi-g-recaptcha-response').val(grecaptcha.getResponse(authWidget));

                    // this will trigger the Ajax request from theme
                    $('#new_account_form #submitAccount, #new_account_form #submitGuestAccount').click();
                }
            }
        } else {
            // PS 1.6 OPC checkbox mode
            if (hiRecaptchaSettings.psv <= 1.6) {
                $('.hi-g-recaptcha-response').val(grecaptcha.getResponse(authWidget));
            }
        }
    },

    onloadNewsletterInvisibleRecaptcha: function () {
        var $element = $(hiRecaptchaSettings.newsletterFormButtonSelector);
        $element.on('click', function() {
            if (hiRecaptchaSettings.version == 2) {
                validateInvisibleRecaptcha(newsletterWidget);
            } else {
                validateInvisibleRecaptcha3('Newsletter');
            }
            return false;
        });
    },

    onSubmitNewsletter: function() {
        if(hiRecaptchaSettings.size == 'invisible') {
            $(hiRecaptchaSettings.newsletterFormSelector).submit();
        }
    },

    onloadLoginInvisibleRecaptcha: function () {
        $(hiRecaptchaSettings.loginFormButtonSelector).on('click', function(){
            if (hiRecaptchaSettings.version == 2) {
                validateInvisibleRecaptcha(loginWidget);
            } else {
                validateInvisibleRecaptcha3('Login');
            }
            return false;
        });
    },

    onSubmitLogin: function() {
        if(hiRecaptchaSettings.size == 'invisible') {
            $(hiRecaptchaSettings.loginFormSelector).submit();
        }
    },

    onloadPasswordInvisibleRecaptcha: function () {
        var $element = $(hiRecaptchaSettings.passwordResetFormButtonSelector);
        // well, guess what: if the form has an input with a name submit then form.submit() won't work.
        // know why? because form.submit property already exists which overrides the built in submit(). 
        if ($element.attr('name') == 'submit') {
            $element.attr('name', 'hi-submit');
        }
        $element.on('click', function() {
            if (hiRecaptchaSettings.version == 2) {
                validateInvisibleRecaptcha(passwordWidget);
            } else {
                validateInvisibleRecaptcha3('Password');
            }
            return false;
        });
    },

    onSubmitPassword: function() {
        if(hiRecaptchaSettings.size == 'invisible') {
            $(hiRecaptchaSettings.passwordResetFormSelector).submit();
        }
    },
}

$(function() {
    if(hiRecaptchaSettings.contact) {
        var $contactForm = $(hiRecaptchaSettings.contactFormPlaceholder);
        if(hiRecaptchaSettings.psv >= 1.7) {
            $html = '<div class="form-group row">\
                    <div class="col-md-3 form-control-label">&nbsp;</div>\
                    <div class="col-md-9">\
                        <div id="hi_recaptcha_contact"></div>\
                    </div>\
                </div>';
        } else {
            $html = '<div class="form-group"><div id="hi_recaptcha_contact"></div></div>';
        }

        $contactForm.append($html);

        if (hiRecaptchaSettings.version == 3) {
            $contactForm.append('<input type="hidden" name="g-recaptcha-response-contact" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Contact">');
        }

        if(hiRecaptchaSettings.size == 'invisible') {
            hiRecaptcha.onloadContactInvisibleRecaptcha();
            $contactForm.append('<input type="hidden" name="submitMessage">');
        }
    }

    if(hiRecaptchaSettings.registration && hiRecaptchaSettings.size == 'invisible') {
        var $regForm = $(hiRecaptchaSettings.registrationFormSelector);
        if(hiRecaptchaSettings.psv <= 1.6){
            $regForm.append('<input type="hidden" name="submitAccount">');
        }

        hiRecaptcha.onloadInvisibleRecaptchaRegistration();
        onloadAuthInvisibleRecaptchaOPC();

        if (hiRecaptchaSettings.version == 3) {
            $regForm.append('<input type="hidden" name="g-recaptcha-response-registration" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Registration">');
        }
    }

    if (hiRecaptchaSettings.newsletter) {
        var $newsletterForm = $(hiRecaptchaSettings.newsletterFormPlaceholder);
        var $html = '<div id="hi_recaptcha_newsletter" style="margin-top: 10px;"></div>';

        $newsletterForm.append($html);

        if(hiRecaptchaSettings.size == 'invisible') {
            hiRecaptcha.onloadNewsletterInvisibleRecaptcha();
        }

        if (hiRecaptchaSettings.version == 3) {
            $newsletterForm.append('<input type="hidden" name="g-recaptcha-response-newsletter" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Newsletter">');
        }
    }

    if (hiRecaptchaSettings.login) {
        var $loginForm = $(hiRecaptchaSettings.loginFormSelector);
        if (hiRecaptchaSettings.psv >= 1.7) {
            var $html = '<div class="form-group row">\
                            <label class="col-md-3 form-control-label">&nbsp;</label>\
                            <div class="col-md-9">\
                                <div id="hi_recaptcha_login"></div>\
                            </div>\
                        </div>';
        } else {
            var $html = '<div class="form-group">\
                            <div id="hi_recaptcha_login" style="margin-top: 10px;"></div>\
                        </div>';

        }
        $($html).insertBefore($(hiRecaptchaSettings.loginFormPlaceholder));

        if(hiRecaptchaSettings.size == 'invisible') {
            hiRecaptcha.onloadLoginInvisibleRecaptcha();
            if (hiRecaptchaSettings.psv >= 1.7) {
                $loginForm.append('<input type="hidden" name="submitLogin">');
            } else {
                $loginForm.append('<input type="hidden" name="SubmitLogin">');
            }
        }

        if (hiRecaptchaSettings.version == 3) {
            $loginForm.append('<input type="hidden" name="g-recaptcha-response-login" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Login">');
        }
    }

    if (hiRecaptchaSettings.passwordReset) {
        var $passwordForm = $(hiRecaptchaSettings.passwordResetFormPlaceholder);
        if (hiRecaptchaSettings.psv >= 1.7) {
            var $html = '<div class="form-group center-email-fields">\
                            <div id="hi_recaptcha_password"></div>\
                        </div>';

        } else {
            var $html = '<div class="form-group">\
                <div id="hi_recaptcha_password"></div>\
            </div>';
        }
        $passwordForm.append($html);

        if(hiRecaptchaSettings.size == 'invisible') {
            hiRecaptcha.onloadPasswordInvisibleRecaptcha();
        }

        if (hiRecaptchaSettings.version == 3) {
            $passwordForm.append('<input type="hidden" name="g-recaptcha-response-password" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Password">');
        }
    }

    if (hiRecaptchaSettings.mailAlert) {
        if (hiRecaptchaSettings.psv >= 1.7) {
            var $mailalertForm = $('.js-mailalert');
            var html = '<div class="form-group" style="display: inline-block;">\
                            <div id="hi_recaptcha_mailalert"></div>\
                        </div>';
            if ($mailalertForm.find('button[type="submit"]').length > 0) {
                $(html).insertBefore($mailalertForm.find('button[type="submit"]'));
            } else {
                $(html).insertBefore($mailalertForm.find('button.js-mailalert-add'));
            }
        } else {
            var $mailalertForm = $('#oosHook form');
            var $mailalertButton = $('#mailalert_link');
            var html = '<div class="form-group">\
                            <div id="hi_recaptcha_mailalert"></div>\
                        </div>';

            $(html).insertBefore($mailalertButton);
        }

        if (hiRecaptchaSettings.version == 3) {
            $mailalertForm.append('<input type="hidden" name="g-recaptcha-response-mailalert" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Mailalert">');
        }
    }

    if (hiRecaptchaSettings.productComment) {
        if (hiRecaptchaSettings.psv >= 1.7) {
            var $productcommentForm = $('#post-product-comment-form');
            var html = '<div class="row">\
                            <div class="col-md-12 col-sm-12">\
                                <div id="hi_recaptcha_productcomment"></div>\
                            </div>\
                        </div>';

            if (hiRecaptchaSettings.size == 'invisible' && hiRecaptchaSettings.productCommentPosition != 'inline') {
                $('#post-product-comment-modal').append(html);
            } else {
                $(html).insertBefore($productcommentForm.find('.row').last());
            }
        } else {
            var $productcommentForm = $('#id_new_comment_form');
            var html = '<label>&nbsp;</label><div id="hi_recaptcha_productcomment"></div>';

            $(html).insertBefore($productcommentForm.find('#new_comment_form_footer'));
        }

        if (hiRecaptchaSettings.version == 3) {
            $productcommentForm.append('<input type="hidden" name="g-recaptcha-response-productcomment" class="g-recaptcha-response hi-recaptcha-responsoe" data-action="Productcomment">');
        }
    }
});

function onloadAuthInvisibleRecaptchaOPC() {
    if (hiRecaptchaSettings.psv >= 1.7) {
        return true;
    }

    // We create new submit buttons for OPC registration form
    // it'll generate the token and then we'll click on actual buttons
    // see onSubmitRegistration from hiRecaptcha object
    $('#new_account_form #submitAccount').clone().attr('id', 'hi-submitAccount').insertAfter('#new_account_form #submitAccount');
    $('#new_account_form #submitAccount, #new_account_form #submitGuestAccount').hide();

    $(document).on('click', '#hi-submitAccount', function(e) {
        e.preventDefault();

        if (hiRecaptchaSettings.version == 2) {
            validateInvisibleRecaptcha(authWidget);
        } else {
            validateInvisibleRecaptcha3('Registration');
        }
    });
}

function validateInvisibleRecaptcha(widget_id) {
    // for some reason reCAPTCHA v2 invisible works only once unless it's been reseted
    // as newsletter form uses ajax form, we need to reset to make sure it works every time the form is submitted
    if (widget_id === newsletterWidget) {
        grecaptcha.reset(widget_id);
    }
    grecaptcha.execute(widget_id);
}

function validateInvisibleRecaptcha3(action) {
    grecaptcha.execute(0, {action: action}).then(function(token) {
        $('[data-action="'+action+'"]').val(token);

        if (action == 'Contact') {
            hiRecaptcha.onSubmitContact();
        } else if (action == 'Registration') {
            hiRecaptcha.onSubmitRegistration();
        } else if (action == 'Newsletter') {
            hiRecaptcha.onSubmitNewsletter();
        } else if (action == 'Login') {
            hiRecaptcha.onSubmitLogin();
        } else if (action == 'Password') {
            hiRecaptcha.onSubmitPassword();
        } else if (action == 'Mailalert') {
            validateMailAlertForm();
        } else if (action == 'Productcomment') {
            validateProductcommentForm();
        }
    });
}

if (hiRecaptchaSettings.mailAlert) {
    function addNotification() {
        if (hiRecaptchaSettings.size == 'invisible') {
            if (hiRecaptchaSettings.version == 2) {
                validateInvisibleRecaptcha(mailalertWidget);
            } else {
                validateInvisibleRecaptcha3('Mailalert');
            }
        } else {
            validateMailAlertForm();
        }

        return false;
    }

    function hirecaptcha_addNotification17() {
        var ids = $('div.js-mailalert > input[type=hidden]');
        if (typeof ids != 'undefined' && typeof ids[0] != 'undefined') {
            var id_product = ids[0].value;
            var id_product_attribute = ids[1].value;
        } else {
            var id_product = $('.js-mailalert-add').attr('data-product');
            var id_product_attribute = $('.js-mailalert-add').attr('data-product-attribute');
        }

        $.ajax({
            type: 'POST',
            url: $('div.js-mailalert').data('url'),
            data: 'id_product='+id_product+'&id_product_attribute='+id_product_attribute+'&customer_email='+$('div.js-mailalert > input[type=email]').val(),
            success: function (resp) {
                resp = JSON.parse(resp);

                if ($('div.js-mailalert > span').length > 0) {
                    $('div.js-mailalert > span').html('<article class="alert alert-info" role="alert" data-alert="success">'+resp.message+'</article>').show();
                } else {
                    $('div.js-mailalert .js-mailalert-alerts').html('<article class="alert alert-info" role="alert" data-alert="success">'+resp.message+'</article>');
                }
                if (hiRecaptchaSettings.version == 2) {
                    grecaptcha.reset(mailalertWidget);
                } else {
                    grecaptcha.execute(0, {action: 'Mailalert'}).then(function(token) {
                        $('[data-action="Mailalert"]').val(token);
                    });
                }
                if (!resp.error) {
                    $('div.js-mailalert > button').hide();
                    $('div.js-mailalert > input[type=email]').hide();
                    $('div.js-mailalert > #gdpr_consent').hide();
                    $('#hi_recaptcha_mailalert').hide();
                }
            }
        });
    }

    function hirecaptcha_addNotification16()
    {
        if ($('#oos_customer_email').val() == mailalerts_placeholder || (typeof mailalerts_url_add == 'undefined')) {
            return;
        }

        $.ajax({
            type: 'POST',
            url: mailalerts_url_add,
            data: 'id_product=' + id_product + '&id_product_attribute='+$('#idCombination').val()+'&customer_email='+$('#oos_customer_email').val()+'',
            success: function (msg) {
                if (hiRecaptchaSettings.version == 2) {
                    grecaptcha.reset(mailalertWidget);
                } else {
                    grecaptcha.execute(0, {action: 'Mailalert'}).then(function(token) {
                        $('[data-action="Mailalert"]').val(token);
                    });
                }
                if (msg == '1')
                {
                    $('#mailalert_link').hide();
                    $('#oos_customer_email').hide();
                    $('#oosHook').find('#gdpr_consent').hide();
                    $('#oos_customer_email_result').html(mailalerts_registered);
                    $('#oos_customer_email_result').css('color', 'green').show();

                    $('#hi_recaptcha_mailalert').hide();
                }
                else if (msg == '2' )
                {
                    $('#oos_customer_email_result').html(mailalerts_already);
                    $('#oos_customer_email_result').css('color', 'red').show();
                }
                else
                {
                    $('#oos_customer_email_result').html(mailalerts_invalid);
                    $('#oos_customer_email_result').css('color', 'red').show();
                }
            }
        });
    }

    function validateMailAlertForm() {
        if (hiRecaptchaSettings.version == 2) {
            var g_response = grecaptcha.getResponse(mailalertWidget);
        } else {
            var g_response = $('input[name="g-recaptcha-response-mailalert"]').val();
            console.log($('input[name="g-recaptcha-response-mailalert"]').val());
        }
        if (hiRecaptchaSettings.psv >= 1.7) {
            var ma_email = $('.js-mailalert input[type="email"]').val();
        } else {
            var ma_email = $('input[name="customer_email"]').val();
        }
        $.ajax({
            type: 'POST',
            dataType: 'JSON',
            url: hiRecaptchaSettings.validationUrl,
            data: {
                secure_key: hiRecaptchaSettings.key,
                action: 'validateMailAlert',
                email: ma_email,
                'g-recaptcha-response': g_response
            },
            success: function (response) {
                if (response.error) {
                    if (hiRecaptchaSettings.psv >= 1.7) {
                        if ($('div.js-mailalert > span').length > 0) {
                            $('div.js-mailalert > span').html('<article class="alert alert-info" role="alert" data-alert="success">'+response.message+'</article>').show();
                        } else {
                            $('div.js-mailalert .js-mailalert-alerts').html('<article class="alert alert-info" role="alert" data-alert="success">'+response.message+'</article>').show();
                        }
                    } else {
                        $('#oos_customer_email_result').html(response.message);
                        $('#oos_customer_email_result').css('color', 'red').show();
                    }
                } else {
                    if (hiRecaptchaSettings.psv >= 1.7) {
                        hirecaptcha_addNotification17();
                    } else {
                        hirecaptcha_addNotification16();
                    }
                }
            }
        });
    }
}

$(function(){
    if (hiRecaptchaSettings.productComment) {
        window.postCommentModal = $('#post-product-comment-modal');
        window.commentPostedModal = $('#product-comment-posted-modal');
        window.commentPostErrorModal = $('#product-comment-post-error');

        $('#post-product-comment-form').unbind();
        $('#post-product-comment-form').submit(submitCommentForm);

        function submitCommentForm(event) {
            if (hiRecaptchaSettings.size == 'invisible') {
                if (hiRecaptchaSettings.version == 2) {
                    validateInvisibleRecaptcha(productcommentWidget);
                } else {
                    validateInvisibleRecaptcha3('Productcomment');
                }
            } else {
                validateProductcommentForm();
            }

            return false;
        }

        function hirecaptcha_submitCommentForm17(event) {
            var formData = $('#post-product-comment-form').serializeArray();
            if (!validateFormData(formData)) {
                if (hiRecaptchaSettings.version == 2) {
                    grecaptcha.reset(productcommentWidget);
                } else {
                    grecaptcha.execute(0, {action: 'Productcomment'}).then(function(token) {
                        $('input[name="g-recaptcha-response-productcomment"]').val(token);
                    });
                }
                return;
            }
            $.post($('#post-product-comment-form').attr('action'), $('#post-product-comment-form').serialize(), function(jsonResponse) {
                var jsonData = false;
                try {
                    jsonData = JSON.parse(jsonResponse);
                } catch (e) {}
                if (jsonData) {
                    if (jsonData.success) {
                        clearPostCommentForm();
                        showCommentPostedModal();
                    } else {
                        if (jsonData.errors) {
                            var errorList = '<ul>';
                            for (var i = 0; i < jsonData.errors.length; ++i) {
                                errorList += '<li>' + jsonData.errors[i] + '</li>';
                            }
                            errorList += '</ul>';
                            showPostErrorModal(errorList);
                        } else {
                            const decodedErrorMessage = $("<div/>").html(jsonData.error).text();
                            showPostErrorModal(decodedErrorMessage);
                            if (hiRecaptchaSettings.version == 2) {
                                grecaptcha.reset(productcommentWidget);
                            } else {
                                grecaptcha.execute(0, {action: 'Productcomment'}).then(function(token) {
                                    $('input[name="g-recaptcha-response-productcomment"]').val(token);
                                });
                            }
                        }
                    }
                } else {
                    showPostErrorModal(productCommentPostErrorMessage);
                    if (hiRecaptchaSettings.version == 2) {
                        grecaptcha.reset(productcommentWidget);
                    } else {
                        grecaptcha.execute(0, {action: 'Productcomment'}).then(function(token) {
                            $('input[name="g-recaptcha-response-productcomment"]').val(token);
                        });
                    }
                }
            }).fail(function() {
                showPostErrorModal(productCommentPostErrorMessage);
                if (hiRecaptchaSettings.version == 2) {
                    grecaptcha.reset(productcommentWidget);
                } else {
                    grecaptcha.execute(0, {action: 'Productcomment'}).then(function(token) {
                        $('input[name="g-recaptcha-response-productcomment"]').val(token);
                    });
                }
            });

            return false;
        }

        function hirecaptcha_submitCommentForm16() {
            url_options = '?';
            if (!productcomments_url_rewrite) {
                url_options = '&';
            }

            $.ajax({
                url: productcomments_controller_url + url_options + 'action=add_comment&secure_key=' + secure_key + '&rand=' + new Date().getTime(),
                data: $('#id_new_comment_form').serialize(),
                type: 'POST',
                headers: { "cache-control": "no-cache" },
                dataType: "json",
                success: function(data){
                    if (data.result) {
                        $.fancybox.close();
                        var buttons = {};
                        buttons[productcomment_ok] = "productcommentRefreshPage";
                        fancyChooseBox(moderation_active ? productcomment_added_moderation : productcomment_added, productcomment_title, buttons);
                    } else {
                        $('#new_comment_form_error ul').html('');
                        $.each(data.errors, function(index, value) {
                            $('#new_comment_form_error ul').append('<li>'+value+'</li>');
                        });
                        $('#new_comment_form_error').slideDown('slow');

                        if (hiRecaptchaSettings.version == 2) {
                            grecaptcha.reset(productcommentWidget);
                        } else {
                            grecaptcha.execute(hiRecaptchaSettings.siteKey, {action: 'Productcomment'}).then(function(token) {
                                $('input[name="g-recaptcha-response-productcomment"]').val(token);
                            });
                        }
                    }
                }
            });

            return false;
        }

        $(document).on('click', '#submitNewMessage', function(e){
            e.stopImmediatePropagation();

            if (hiRecaptchaSettings.size == 'invisible') {
                validateInvisibleRecaptcha(productcommentWidget);
            } else {
                validateProductcommentForm();
            }

            return false;
        });
    }

    window.validateProductcommentForm = function() {
        if (hiRecaptchaSettings.version == 2) {
            var g_response = grecaptcha.getResponse(productcommentWidget);
        } else {
            var g_response = $('input[name="g-recaptcha-response-productcomment"]').val();
        }
        $.ajax({
            type: 'POST',
            dataType: 'JSON',
            url: hiRecaptchaSettings.validationUrl,
            data: {
                secure_key: hiRecaptchaSettings.key,
                action: 'validateProductcomment',
                'g-recaptcha-response': g_response
            },
            success: function (response) {
                if (response.error) {
                    if (hiRecaptchaSettings.psv >= 1.7) {
                        var errorList = '<ul><li>'+response.message+'</li></ul>';
                        showPostErrorModal(errorList);
                    } else {
                        $('#new_comment_form_error ul').html('<li>'+response.message+'</li>');
                        $('#new_comment_form_error').slideDown('slow');
                    }
                } else {
                    if (hiRecaptchaSettings.psv >= 1.7) {
                        hirecaptcha_submitCommentForm17();
                    } else {
                        hirecaptcha_submitCommentForm16();
                    }
                }
            }
        });
    }

    function showPostErrorModal(errorMessage) {
        postCommentModal.modal('hide');
        commentPostedModal.modal('hide');
        clearPostCommentForm();
        $('#product-comment-post-error-message').html(errorMessage);
        commentPostErrorModal.modal('show');
    }
    function showCommentPostedModal() {
        postCommentModal.modal('hide');
        commentPostErrorModal.modal('hide');
        clearPostCommentForm();
        commentPostedModal.modal('show');
    }
    function clearPostCommentForm() {
        $('#post-product-comment-form input[type="text"]').val('');
        $('#post-product-comment-form input[type="text"]').removeClass('valid error');
        $('#post-product-comment-form textarea').val('');
        $('#post-product-comment-form textarea').removeClass('valid error');
        $('#post-product-comment-form .criterion-rating input').val(3).change();
    }

    function validateFormData(formData) {
        var isValid = true;
        formData.forEach(function(formField) {
          const fieldSelector = '#post-product-comment-form [name="'+formField.name+'"]';
          if (!formField.value) {
            $(fieldSelector).addClass('error');
            $(fieldSelector).removeClass('valid');
            isValid = false;
          } else {
            $(fieldSelector).removeClass('error');
            $(fieldSelector).addClass('valid');
          }
        });

        return isValid;
    }
});