<script>
    {literal}
    function setcook() {
        var nazwa = 'cookie_cp';
        var wartosc = '1';
        var expire = new Date();
        expire.setMonth(expire.getMonth() + 12);
        document.cookie = nazwa + "=" + escape(wartosc) + ";path=/;" + ((expire == null) ? "" : ("; expires=" + expire.toGMTString()))
    }

    {/literal}
    {if Configuration::get('cp_cookie_close_anim')==1}
    {literal}
        function closeCpNotify() {
            $('#cookieNotice').fadeOut(1500);
            setcook();
        }
    {/literal}
    {/if}
    {literal}

    {/literal}
    {if Configuration::get('cp_cookie_close_anim')==0}
    {literal}
        function closeCpNotify() {
            {/literal}{if $vareu->cp_cookie_position==2}{literal}
            $('#cookieNotice').animate(
                    {bottom: '-200px'},
                    2500, function () {
                        $('#cookieNotice').hide();
                    });
            setcook();
            {/literal}{else}{literal}
            $('#cookieNotice').animate(
                    {top: '-200px'},
                    2500, function () {
                        $('#cookieNotice').hide();
                    });
            setcook();
            {/literal}{/if}{literal}
        }
    {/literal}
    {/if}
    {literal}
    {/literal}
</script>

<style>
    {literal}

    #cookieNotice p {
        margin: 0px;
        padding: 0px;
    } 
    button.closeFontAwesome {
       position: relative;
        text-transform: capitalize;
        padding: 5px 30px;
        display: inline-block;
        vertical-align: middle;
        margin-left: 10px;        
    }    
    button.closeButtonNormal {
        position: absolute;
        border: none;
        padding: 0;
        top: -27px;
        right: -27px;        
        transition: none;
        white-space: normal;
        background: transparent;
    }
    button.closeButtonNormal .material-icons.close {
        color: {/literal}#{$vareu->cp_cookie_close_bg}{literal};
    }
    button.closeButtonNormal .material-icons.close:hover,
    button.closeButtonNormal .material-icons.close:focus {
        color: {/literal}#{$vareu->cp_cookie_close_bg}{literal};
        opacity: 1;
    }

    span.cookie_text {
        display: inline-block;
        vertical-align: middle;
    }

    .cookie_text p a {
        text-decoration: underline;
        padding-left: 5px;
        color: #fff;
    }

    {/literal}
</style>
<div id="cookieNotice" 
    style="
        width: 100%; 
        height: auto; 
        position: fixed; 
        background-color: #{$vareu->cp_cookie_bg}e0;
        z-index: 99999; 
        font-size: 14px; 
        {if $vareu->cp_cookie_position==2}bottom:0px; {else} top:0px; {/if} 
        left: 0px; 
        font-weight:normal; 
        line-height: 24px; 
        text-align:center; 
        color:#222; 
        padding:{Configuration::get('cp_cookie_padding')}px; 
        opacity: {$vareu->cp_cookie_opacity}; 
        box-shadow: 0px 0px 10px 0px rgb( 0, 0, 0, 0.2 ); ">

    <div id="cookieNoticeContent" style="position:relative; margin:auto; width:100%; display:block; color:#fff;">            
            <span class="cookie_text">
                {$cp_cookie nofilter}
            </span>            
            <button class="btn closeFontAwesome" onclick="closeCpNotify()">{l s='Accept' mod='cp_cookie'}</button>
    </div>
</div>