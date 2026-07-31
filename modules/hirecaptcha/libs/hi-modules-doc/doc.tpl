<nav id="hmd-modal" class="col-lg-3 hmd-sidebar-right hmd-sidebar-animate text-sm-center">
    <div class="hmd-container">
        <div class="hmd-header">
            <a href="#" class="hmd-dismiss-modal">×</a>
            <h2>{l s='Help' mod='hirecaptcha'}</h2>
        </div>
        <div class="hmd-content">
            <div class="hmd-item" data-doc="disableSelectedCountries">
                <h2>{l s='Disable reCAPTCHA for selected countries' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Here, you can select to deactivate reCAPTCHA for specific countries. If you prefer to utilize captcha solely for a select few countries, you have the option to disable it for all countries except those.' mod='hirecaptcha'}</p>
                    <hr />
                    <p>{l s='Once this option is activated, the module will utilize the MaxMind Database to identify the countries from which users are accessing the website' mod='hirecaptcha'}</p>
                    <p>{l s='You can update the database file once in a month or two to get more acurrate data.' mod='hirecaptcha'}</p>
                    <p><a href="https://www.youtube.com/watch?v=N-CgiX51GiY" target="_blank">{l s='Click here' mod='hirecaptcha'}</a> {l s='for video instruction on how to find and download the database file' mod='hirecaptcha'}</p>
                    <p>{l s='After downloading the file, extract the data using either Winrar or Gzip into the /modules/hirecaptcha/libs/GeoLite2-database/ directory' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableContactFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Contact Us form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the contact form from spam submissions.' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="contactFormSelector">
                <h2>{l s='Contact Form Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the Contact Us form element.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="contactFormPlaceholder">
                <h2>{l s='Contact Form Placeholder' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='Our module uses a JavaScript selector to embed reCAPTCHA in the Contact Us form. You can enter any valid JavaScript selector, and reCAPTCHA will be embedded accordingly.' mod='hirecaptcha'}</p>
                    <p>{l s='Please note: if an invalid or non-existent selector is entered, the reCAPTCHA will not display.' mod='hirecaptcha'}</p>
                    <p>{l s='Only change this if your theme is heavily customized and the default selector doesn\'t function properly with it.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="contactFormButtonSelector">
                <h2>{l s='Contact Form Button Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the submit button of the Contact Us form.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            
            <div class="hmd-item" data-doc="invisibleCaptchaPosition">
                <h2>{l s='invisible reCAPTCHA position' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='When using invisible reCAPTCHA, you can choose where the widget will be displayed. There are three options available:' mod='hirecaptcha'}</p>
                    <ul>
                        <li><b>{l s='Left:' mod='hirecaptcha'}</b> {l s='The reCAPTCHA widget will appear on the left side of the screen' mod='hirecaptcha'}</li>
                        <li><b>{l s='Right:' mod='hirecaptcha'}</b> {l s='The reCAPTCHA widget will appear on the right side of the screen' mod='hirecaptcha'}</li>
                        <li><b>{l s='Inline:' mod='hirecaptcha'}</b> {l s='The reCAPTCHA widget will be displayed within the form' mod='hirecaptcha'}</li>
                    </ul>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableRegistrationFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for registration form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to add reCAPTCHA protection to the registration form.' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableCheckoutRegistrationFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for checkout registration form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on if you wish to add reCAPTCHA protection to the checkout registration form.' mod='hirecaptcha'}</p>
                    <div class="alert alert-warning">{l s='Adding reCAPTCHA to checkout pages is generally not recommended as it may slow down the process, and checkout pages typically have stronger protection than regular registration pages. However, enable this option if you\'re experiencing spam registrations from the checkout page.' mod='hirecaptcha'}</div>
                </div>
            </div>

            <div class="hmd-item" data-doc="registrationFormSelector">
                <h2>{l s='Registration Form Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the Registration form element.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="registrationFormButtonSelector">
                <h2>{l s='Registration Form Button Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the submit button of the Registration form.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="enableNewsletterFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Newsletter Subscription form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the newsletter subscription form from spam submissions.' mod='hirecaptcha'}</p>
                </div>
            </div>

            <div class="hmd-item" data-doc="newsletterFormSelector">
                <h2>{l s='Newsletter Form Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the Newsletter Subscription form element.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="newsletterFormPlaceholder">
                <h2>{l s='Newsletter Form Placeholder' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='Our module uses a JavaScript selector to embed reCAPTCHA in the Newsletter Subscription form. You can enter any valid JavaScript selector, and reCAPTCHA will be embedded accordingly.' mod='hirecaptcha'}</p>
                    <p>{l s='Please note: if an invalid or non-existent selector is entered, the reCAPTCHA will not display.' mod='hirecaptcha'}</p>
                    <p>{l s='Only change this if your theme is heavily customized and the default selector doesn\'t function properly with it.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="newsletterFormButtonSelector">
                <h2>{l s='Newsletter Form Button Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the submit button of the Newsletter Subscription form.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableLoginFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Login form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the Login Form from bots.' mod='hirecaptcha'}</p>
                </div>
            </div>

            <div class="hmd-item" data-doc="loginFormSelector">
                <h2>{l s='Login Form Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the Login form element.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="loginFormPlaceholder">
                <h2>{l s='Login Form Placeholder' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='Our module uses a JavaScript selector to embed reCAPTCHA in the Login form. You can enter any valid JavaScript selector, and reCAPTCHA will be embedded accordingly.' mod='hirecaptcha'}</p>
                    <p>{l s='Please note: if an invalid or non-existent selector is entered, the reCAPTCHA will not display.' mod='hirecaptcha'}</p>
                    <p>{l s='Only change this if your theme is heavily customized and the default selector doesn\'t function properly with it.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="loginFormButtonSelector">
                <h2>{l s='Login Form Button Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the submit button of the Login form.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enablePasswordResetFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Password Reset form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the Password Reset Form from bots.' mod='hirecaptcha'}</p>
                </div>
            </div>

            <div class="hmd-item" data-doc="passwordResetFormSelector">
                <h2>{l s='Password Reset Form Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the Password Reset form element.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="passwordResetFormPlaceholder">
                <h2>{l s='Password Reset Form Placeholder' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='Our module uses a JavaScript selector to embed reCAPTCHA in the Password Reset form. You can enter any valid JavaScript selector, and reCAPTCHA will be embedded accordingly.' mod='hirecaptcha'}</p>
                    <p>{l s='Please note: if an invalid or non-existent selector is entered, the reCAPTCHA will not display.' mod='hirecaptcha'}</p>
                    <p>{l s='Only change this if your theme is heavily customized and the default selector doesn\'t function properly with it.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="passwordResetFormButtonSelector">
                <h2>{l s='Password Reset Form Button Selector' mod='hirecaptcha'}</h2>
                
                <div class="hmd-item-content">
                    <p>{l s='This should be a valid JavaScript selector that targets the submit button of the Password Reset form.' mod='hirecaptcha'}</p>

                    <div class="alert alert-info">
                        {l s='Don\'t worry if you\'re unsure about this. Most of the time, you won\'t need to change it, but if you do, we\'re [1]here[/1] to assist you.' tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
                    </div>
                </div>
            </div>

            <div class="hmd-item" data-doc="enableMailAlertFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Mail Alert form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the Mail Alert Form from bots.' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableProductCommentFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Product Comment form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the Product Comment Form from bots.' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="enableAdminLoginFormCaptcha">
                <h2>{l s='Enable reCAPTCHA for Admin Login form' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Turn this on to protect the Admin Login Form from bots.' mod='hirecaptcha'}</p>
                </div>
            </div>
            
            <div class="hmd-item" data-doc="blockIPs">
                <h2>{l s='Block access for these IP Addresses' mod='hirecaptcha'}</h2>

                <div class="hmd-item-content">
                    <p>{l s='Enter the IP addresses you want to block, one per line. You can specify full IP addresses or use wildcards (*) to block a range of addresses' mod='hirecaptcha'}</p>
                    <p>{l s='Examples:' mod='hirecaptcha'}</p>
<pre>
192.168.1.0
192.168.1.*
192.168.*.*
192.*.*.*
</pre>
                </div>
            </div>
        </div>

        <div class="hmd-footer">
            {l s="Feel free to [1]Contact Us[/1] if you need further assistance." tags=["<a href='{$contactLink}' target='_blank'>"] mod='hirecaptcha'}
        </div>
    </div>
</nav>