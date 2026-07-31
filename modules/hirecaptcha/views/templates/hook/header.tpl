{**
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
 *}
{if $hirVersion == 2}
    <script src="https://www.google.com/recaptcha/api.js?onload=hirecaptchaOnloadCallback&render=explicit{if $langISO}&hl={$langISO|escape:'htmlall':'UTF-8'}{/if}"
            async defer>
    </script>
{else}
    <script src="https://www.google.com/recaptcha/api.js?onload=hirecaptchaOnloadCallback3&render=explicit{if $langISO}&hl={$langISO|escape:'htmlall':'UTF-8'}{/if}"></script>
{/if}
<script type="text/javascript">
    {literal}
        var contactWidget;
        var authWidget;
        var newsletterWidget;
        var loginWidget;
        var passwordWidget;
        var mailalertWidget;
        var productcommentWidget;
        var hirecaptchaOnloadCallback = function() {
            if(hiRecaptchaSettings.contact) {
                var contactCaptchaCounter = 0;
                var contactCaptchaInterval = setInterval(function() {
                    contactCaptchaCounter++;
                    if ($('#hi_recaptcha_contact').length > 0) {
                        clearInterval(contactCaptchaInterval);

                        contactWidget = grecaptcha.render('hi_recaptcha_contact', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.onSubmitContact,
                            badge: hiRecaptchaSettings.contactPosition
                        });
                    } else if (contactCaptchaCounter >= 20) {
                        // stop the loop after 20 attempts
                        clearInterval(contactCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.registration) {
                var authCaptchaCounter = 0;
                var authCaptchaInterval = setInterval(function() {
                    authCaptchaCounter++;
                    if ($('#hi_recaptcha_auth').length > 0) {
                        clearInterval(authCaptchaInterval);

                        authWidget = grecaptcha.render('hi_recaptcha_auth', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.onSubmitRegistration,
                            badge: hiRecaptchaSettings.registrationPosition
                        });
                    } else if (authCaptchaInterval >= 20) {
                        // stop the loop after 20 attempts
                        clearInterval(authCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.newsletter) {
                var newsletterCaptchaCounter = 0;
                var newsletterCaptchaInterval = setInterval(function() {
                    newsletterCaptchaCounter++;

                    if ($('#hi_recaptcha_newsletter').length > 0) {
                        clearInterval(newsletterCaptchaInterval);

                        newsletterWidget = grecaptcha.render('hi_recaptcha_newsletter', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.onSubmitNewsletter,
                            badge: hiRecaptchaSettings.newsletterPosition
                        });
                    } else if (newsletterCaptchaCounter >= 20) {
                        clearInterval(newsletterCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.login) {
                var loginCaptchaCounter = 0;
                var loginCaptchaInterval = setInterval(function() {
                    loginCaptchaCounter++;

                    if ($('#authentication #hi_recaptcha_login').length > 0) {
                        clearInterval(loginCaptchaInterval);

                        loginWidget = grecaptcha.render('hi_recaptcha_login', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.onSubmitLogin,
                            badge: hiRecaptchaSettings.loginPosition
                        });
                    } else if (loginCaptchaCounter >= 20) {
                        clearInterval(loginCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.passwordReset) {
                var passwordCaptchaCounter = 0;
                var passwordCaptchaInterval = setInterval(function() {
                    passwordCaptchaCounter++;

                    if ($('#password #hi_recaptcha_password').length > 0) {
                        clearInterval(passwordCaptchaInterval);

                        passwordWidget = grecaptcha.render('hi_recaptcha_password', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.onSubmitPassword,
                            badge: hiRecaptchaSettings.passwordResetPosition
                        });
                    } else if (passwordCaptchaCounter >= 20) {
                        clearInterval(passwordCaptchaInterval);
                    }
                }, 200);
                
            }
            if (hiRecaptchaSettings.mailAlert) {
                var mailalertCaptchaCounter = 0;
                var mailalertCaptchaInterval = setInterval(function() {
                    mailalertCaptchaCounter++;

                    if (($('.js-mailalert').length > 0 || $('#mailalert_link').length > 0) && $('#hi_recaptcha_mailalert').length > 0) {
                        clearInterval(mailalertCaptchaInterval);

                        if (hiRecaptchaSettings.version == 2 && hiRecaptchaSettings.size == 'invisible') {
                            mailalertWidget = grecaptcha.render('hi_recaptcha_mailalert', {
                                sitekey: hiRecaptchaSettings.siteKey,
                                theme: hiRecaptchaSettings.theme,
                                size: hiRecaptchaSettings.size,
                                callback: validateMailAlertForm,
                                badge: hiRecaptchaSettings.mailAlertPosition
                            });
                        } else {
                            mailalertWidget = grecaptcha.render('hi_recaptcha_mailalert', {
                                sitekey: hiRecaptchaSettings.siteKey,
                                theme: hiRecaptchaSettings.theme,
                                size: hiRecaptchaSettings.size,
                                badge: hiRecaptchaSettings.mailAlertPosition
                            });
                        }
                    } else if (mailalertCaptchaCounter >= 20) {
                        clearInterval(mailalertCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.productComment) {
                var commentCaptchaCounter = 0;
                var commentCaptchaInterval = setInterval(function() {
                    commentCaptchaCounter++;

                    if ($('#post-product-comment-form').length > 0 || $('#id_new_comment_form').length > 0) {
                        clearInterval(commentCaptchaInterval);

                        if (hiRecaptchaSettings.version == 2 && hiRecaptchaSettings.size == 'invisible') {
                            productcommentWidget = grecaptcha.render('hi_recaptcha_productcomment', {
                                sitekey: hiRecaptchaSettings.siteKey,
                                theme: hiRecaptchaSettings.theme,
                                size: hiRecaptchaSettings.size,
                                callback: validateProductcommentForm,
                                badge: hiRecaptchaSettings.productCommentPosition
                            });
                        } else {
                            productcommentWidget = grecaptcha.render('hi_recaptcha_productcomment', {
                                sitekey: hiRecaptchaSettings.siteKey,
                                theme: hiRecaptchaSettings.theme,
                                size: hiRecaptchaSettings.size,
                                badge: hiRecaptchaSettings.productCommentPosition
                            });
                        }
                    } else if (commentCaptchaCounter >= 20) {
                        clearInterval(commentCaptchaInterval);
                    }
                }, 200);
            }

            // init custom reCAPTCHA'
            grecaptcha.ready(function() {
                var $customReCaptchas = $('.hi-recaptcha-custom');
                if ($customReCaptchas.length > 0) {
                    $customReCaptchas.each(function(){
                        let $id = $(this).attr('id');
                        let idForm = $(this).attr('data-id-form');

                        window[idForm] = grecaptcha.render($id, {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: hiRecaptchaSettings.size,
                            callback: hiRecaptcha.validateCustomForm(idForm),
                        });
                    });
                }
            });
        };

        var hirecaptchaOnloadCallback3 = function() {
            if(hiRecaptchaSettings.contact) {
                var contactCaptchaCounter = 0;
                var contactCaptchaInterval = setInterval(function() {
                    contactCaptchaCounter++;

                    if ($('#hi_recaptcha_contact').length > 0) {
                        clearInterval(contactCaptchaInterval);

                        contactWidget = grecaptcha.render('hi_recaptcha_contact', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.contactPosition
                        });
                    } else if (contactCaptchaCounter >= 20) {
                        clearInterval(contactCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.registration) {
                var authCaptchaCounter = 0;
                var authCaptchaInterval = setInterval(function() {
                    authCaptchaCounter++;

                    if ($('#hi_recaptcha_auth').length > 0) {
                        clearInterval(authCaptchaInterval);

                        authWidget = grecaptcha.render('hi_recaptcha_auth', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.registrationPosition
                        });
                    } else if (authCaptchaCounter >= 20) {
                        clearInterval(authCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.newsletter) {
                var newsletterCaptchaCounter = 0;
                var newsletterCaptchaInterval = setInterval(function() {
                    newsletterCaptchaCounter++;

                    if ($('#hi_recaptcha_newsletter').length > 0) {
                        clearInterval(newsletterCaptchaInterval);

                        newsletterWidget = grecaptcha.render('hi_recaptcha_newsletter', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.newsletterPosition
                        });
                    } else if (newsletterCaptchaCounter >= 20) {
                        clearInterval(newsletterCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.login) {
                var loginCaptchaCounter = 0;
                var loginCaptchaInterval = setInterval(function() {
                    loginCaptchaCounter++;

                    if ($('#authentication #hi_recaptcha_login').length > 0) {
                        clearInterval(loginCaptchaInterval);

                        loginWidget = grecaptcha.render('hi_recaptcha_login', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.loginPosition
                        });
                    } else if (loginCaptchaCounter >= 20) {
                        clearInterval(loginCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.passwordReset) {
                var passwordCaptchaCounter = 0;
                var passwordCaptchaInterval = setInterval(function() {
                    passwordCaptchaCounter++;

                    if ($('#password #hi_recaptcha_password').length > 0) {
                        clearInterval(passwordCaptchaInterval);

                        passwordWidget = grecaptcha.render('hi_recaptcha_password', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.passwordResetPosition
                        });
                    } else if (passwordCaptchaCounter >= 20) {
                        clearInterval(passwordCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.mailAlert) {
                var mailalertCaptchaCounter = 0;
                var mailalertCaptchaInterval = setInterval(function() {
                    mailalertCaptchaCounter++;

                    if ($('.js-mailalert').length > 0 || $('#mailalert_link').length > 0) {
                        clearInterval(mailalertCaptchaInterval);

                        mailalertWidget = grecaptcha.render('hi_recaptcha_mailalert', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.mailAlertPosition
                        });
                    } else if (mailalertCaptchaCounter >= 20) {
                        clearInterval(mailalertCaptchaInterval);
                    }
                }, 200);
            }
            if (hiRecaptchaSettings.productComment) {
                var commentCaptchaCounter = 0;
                var commentCaptchaInterval = setInterval(function() {
                    commentCaptchaCounter++;

                    if ($('#post-product-comment-form').length > 0 || $('#id_new_comment_form').length > 0) {
                        clearInterval(commentCaptchaInterval);

                        productcommentWidget = grecaptcha.render('hi_recaptcha_productcomment', {
                            sitekey: hiRecaptchaSettings.siteKey,
                            theme: hiRecaptchaSettings.theme,
                            size: 'invisible',
                            badge: hiRecaptchaSettings.productCommentPosition
                        });
                    } else if (commentCaptchaCounter >= 200) {
                        clearInterval(commentCaptchaInterval);
                    }
                }, 200);
            }
        };
    {/literal}
</script>
