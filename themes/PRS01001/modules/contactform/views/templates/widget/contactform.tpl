{**
 * 2007-2017 PrestaShop
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License 3.0 (AFL-3.0)
 * that is bundled with this package in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to http://www.prestashop.com for more information.
 *
 * @author    PrestaShop SA <contact@prestashop.com>
 * @copyright 2007-2017 PrestaShop SA
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License 3.0 (AFL-3.0)
 * International Registered Trademark & Property of PrestaShop SA
 *}
<section class="contact-form">
  <form action="{$urls.pages.contact|escape:'htmlall':'UTF-8'}" method="post" {if $contact.allow_file_upload}enctype="multipart/form-data"{/if}>

    {if $notifications}
      <div class="col-xs-12 alert {if $notifications.nw_error}alert-danger{else}alert-success{/if}">
        <ul>
          {foreach $notifications.messages as $notif}
            <li>{$notif|escape:'htmlall':'UTF-8'}</li>
          {/foreach}
        </ul>
      </div>
    {/if}

    {if !$notifications || $notifications.nw_error}
    <section class="form-fields">

      <div class="form-group row">
        <div class="col-md-9 col-md-offset-3">
            <h1 class="h1">{l s='Contact us' d='Shop.Theme.Global'}</h1>
        </div>
      </div>

      <div class="form-group row">
        <label class="col-md-3 form-control-label" for="id_contact">{l s='Subject' d='Shop.Theme.Global'}</label>
        <div class="col-md-6">
          <select name="id_contact" id="id_contact"class="form-control form-control-select">
            {foreach from=$contact.contacts item=contact_elt}
              <option value="{$contact_elt.id_contact|escape:'htmlall':'UTF-8'}">{$contact_elt.name|escape:'htmlall':'UTF-8'}</option>
            {/foreach}
          </select>
        </div>
      </div>

      <div class="form-group row">
        <label class="col-md-3 form-control-label" for="email">{l s='Email address' d='Shop.Theme.Global'}</label>
        <div class="col-md-6">
          <input
            class="form-control"
            name="from"
            type="email"
            value="{$contact.email|escape:'htmlall':'UTF-8'}"
            placeholder="{l s='your@email.com' d='Shop.Theme.Global'}"
          >
        </div>
      </div>

      {if $contact.orders}
        <div class="form-group row">
          <label class="col-md-3 form-control-label" for="id-order">{l s='Order reference' d='Shop.Theme.Global'}</label>
          <div class="col-md-6">
            <select id="id-order" name="id_order" class="form-control form-control-select">
              <option value="">{l s='Select reference' d='Shop.Theme.Global'}</option>
              {foreach from=$contact.orders item=order}
                <option value="{$order.id_order|escape:'htmlall':'UTF-8'}">{$order.reference|escape:'htmlall':'UTF-8'}</option>
              {/foreach}
            </select>
          </div>
          <span class="col-md-3 form-control-comment">
            {l s='optional' d='Shop.Theme.Global'}
          </span>
        </div>
      {/if}

      {if $contact.allow_file_upload}
        <div class="form-group row">
          <label class="col-md-3 form-control-label" for="file-upload">{l s='Attachment' d='Shop.Theme.Global'}</label>
          <div class="col-md-6">
              <input id="file-upload" type="file" name="fileUpload" class="filestyle" data-buttonText="{l s='Choose file' d='Shop.Theme.Global'}">
          </div>
          <span class="col-md-3 form-control-comment">
            {l s='optional' d='Shop.Theme.Global'}
          </span>
        </div>
      {/if}

      <div class="form-group row">
        <label class="col-md-3 form-control-label" for="contactform-message">{l s='Message' d='Shop.Theme.Global'}</label>
        <div class="col-md-9">
          <textarea
              id="contactform-message"
            class="form-control"
            name="message"
            placeholder="{l s='How can we help?' d='Shop.Theme.Global'}"
            rows="3"
          >{if $contact.message}{$contact.message|escape:'htmlall':'UTF-8'}{/if}</textarea>
        </div>
      </div>

        {if isset($id_module)}
          <div class="form-group row">
            <div class="offset-md-3">
              {hook h='displayGDPRConsent' id_module=$id_module}
            </div>
          </div>
        {/if}

    </section>

      <footer class="form-footer text-sm-right">
<style>
          input[name=url] {
            display: none !important;
          }
        </style>
        <input type="text" name="url" value=""/>
        <input type="hidden" name="token" value="{$token|escape:'htmlall':'UTF-8'}" />
      <input class="btn btn-primary" type="submit" name="submitMessage" value="{l s='Send' d='Shop.Theme.Global'}">
    </footer>
    {/if}

  </form>
</section>
