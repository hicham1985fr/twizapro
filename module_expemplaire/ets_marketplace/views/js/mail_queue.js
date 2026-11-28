/**
 * Copyright ETS Software Technology Co., Ltd
 *
 * NOTICE OF LICENSE
 *
 * This file is not open source! Each license that you purchased is only available for 1 website only.
 * If you want to use this file on more websites (or projects), you need to purchase additional licenses.
 * You are not allowed to redistribute, resell, lease, license, sub-license or offer our resources to any third party.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future.
 *
 * @author ETS Software Technology Co., Ltd
 * @copyright  ETS Software Technology Co., Ltd
 * @license    Valid for 1 website (or project) for each purchase of license
 */
$(document).on('click','.btn-send-mail',function(e){
    e.preventDefault();
    if(!$(this).hasClass('loading'))
    {
        $(this).addClass('loading');
        var $this = $(this);
        $.ajax({
            type: 'POST',
            headers: { "cache-control": "no-cache" },
            url: $this.attr('href'),
            data:'ajax=1',
            async: true,
            cache: false,
            dataType : "json",
            success: function(json)
            {
                if(json.success)
                {
                    showSuccessMessage(json.success);
                    $this.parents('tr').remove();
                }
                if(json.errors)
                {
                    showErrorMessage(json.errors)
                }
                $this.removeClass('loading');
            }
        });
    }
});
$(document).on('click','#list-mail_log .link_view',function(){
    if(!$(this).hasClass('loading'))
    {
        $(this).addClass('loading') ;
        var $button = $(this);
        url_ajax = $(this).attr('href');
        $.ajax({
            url: url_ajax,
            data: 'ajax=1',
            type: 'post',
            dataType: 'json',
            success: function(json){
                $button.removeClass('loading');
                if(json.mail_content)
                {
                    if($('.ets_mp_mail_popup').length>0)
                        $('.ets_mp_mail_popup').remove();
                    if($('.ets_mp_mail_popup').length==0)
                    {
                        var $popup = $('<div>', {'class': 'ets_mp_mail_popup show'});
                        var $popupContent = $('<div>', {'class': 'popup_content table'});
                        var $popupTableCell = $('<div>', {'class': 'popup_content_tablecell'});
                        var $popupWrap = $('<div>', {'class': 'popup_content_wrap', 'style': 'position: relative'});
                        var $closePopup = $('<span>', {'class': 'close_popup'}).text('+');
                        var $blockForm = $('<div>', {'id': 'block-form-popup-dublicate'});
                        var $quickView = $('<div>', {'id': 'quick-view-mail', 'class': 'quick-view-mail'});
                        var $headerPopup = $('<div>', {'class': 'header_poup'}).text(json.title || '');
                        var $contentPopup = $('<div>', {'class': 'content_poup'});
                        var $subjectMail = $('<div>', {'class': 'row form-group subject-mail'});
                        var $subjectDiv = $('<div>').text(json.subject || '');
                        $subjectMail.append($subjectDiv);
                        $contentPopup.append($subjectMail);
                        $quickView.append($headerPopup).append($contentPopup);
                        $blockForm.append($quickView);
                        $popupWrap.append($closePopup).append($blockForm);
                        $popupTableCell.append($popupWrap);
                        $popupContent.append($popupTableCell);
                        $popup.append($popupContent);
                        $('body').append($popup);
                    }
                    else
                        $('.ets_mp_mail_popup').addClass('show');
                    createIframe = $('<iframe>', {
                        'id': 'preview_template_html_mail',
                        'srcdoc': json.mail_content || '',
                        'sandbox': 'allow-same-origin'
                    });
                    $('body .ets_mp_mail_popup .popup_content_wrap .content_poup').append(createIframe);
                }
            },
            error: function(xhr, status, error)
            {
                $button.removeClass('loading');
            }
        });
    }
    return false;
});
$(document).on('click','.close_popup',function(){
    $('.ets_mp_mail_popup').removeClass('show');
});