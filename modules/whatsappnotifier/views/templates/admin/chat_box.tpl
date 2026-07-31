<div class="wa-chat-widget" id="wa-chat-widget"
     data-id-order="{$id_order|intval}"
     data-ajax-url="{$ajax_url|escape:'html':'UTF-8'}"
     data-token="{$admin_token|escape:'html':'UTF-8'}"
     data-customer-name="{$customer_name|escape:'html':'UTF-8'}"
     data-customer-phone="{$customer_phone|escape:'html':'UTF-8'}"
     data-poll-interval="5000">
    {* ── Header ── *}
    <div class="wa-chat-header">
        <div class="wa-chat-header-avatar">
            <i class="icon-user"></i>
        </div>
        <div class="wa-chat-header-info">
            <div class="wa-chat-header-name">{$customer_name|escape:'html':'UTF-8'}</div>
            <div class="wa-chat-header-phone">{$customer_phone|escape:'html':'UTF-8'}</div>
        </div>
        <div class="wa-chat-header-actions">
            {if $stats.unread > 0}
                <span class="wa-badge" id="wa-unread-badge">{$stats.unread|intval}</span>
            {/if}
            <span class="wa-chat-header-status" id="wa-connection-status" title="Auto-refresh active">
                <i class="icon-refresh"></i>
            </span>
        </div>
    </div>

    {* ── Messages Area ── *}
    <div class="wa-chat-body" id="wa-chat-body">
        {if $messages|@count == 0}
            <div class="wa-chat-empty" id="wa-chat-empty">
                <div class="wa-chat-empty-icon">
                    <i class="icon-comments"></i>
                </div>
                <p>No messages yet</p>
                <small>Send a WhatsApp message to start the conversation</small>
            </div>
        {else}
            {assign var="lastDate" value=""}
            {foreach from=$messages item=msg}
                {* Date separator *}
                {assign var="msgDate" value=$msg.date_add|date_format:'%Y-%m-%d'}
                {if $msgDate != $lastDate}
                    <div class="wa-date-separator">
                        <span>{$msg.date_add|date_format:'%d/%m/%Y'}</span>
                    </div>
                    {assign var="lastDate" value=$msgDate}
                {/if}

                <div class="wa-msg {if $msg.direction == 'outgoing'}wa-msg-out{else}wa-msg-in{/if}" data-id="{$msg.id_conversation|intval}">
                    <div class="wa-msg-bubble">
                        {* Sender label for outgoing *}
                        {if $msg.direction == 'outgoing' && $msg.sender_type == 'system'}
                            <div class="wa-msg-sender wa-sender-system">System</div>
                        {elseif $msg.direction == 'outgoing' && $msg.sender_type == 'admin'}
                            <div class="wa-msg-sender wa-sender-admin">
                                {if $msg.employee_firstname}
                                    {$msg.employee_firstname|escape:'html':'UTF-8'} {$msg.employee_lastname|escape:'html':'UTF-8'}
                                {else}
                                    Admin
                                {/if}
                            </div>
                        {/if}

                        <div class="wa-msg-text">{$msg.message_text|escape:'html':'UTF-8'|nl2br}</div>

                        <div class="wa-msg-footer">
                            <span class="wa-msg-time">{$msg.date_add|date_format:'%H:%M'}</span>
                            {if $msg.direction == 'outgoing'}
                                <span class="wa-msg-status wa-status-{$msg.status|escape:'html':'UTF-8'}">
                                    {if $msg.status == 'sent'}
                                        <i class="icon-check"></i>
                                    {elseif $msg.status == 'delivered'}
                                        <i class="icon-check"></i><i class="icon-check"></i>
                                    {elseif $msg.status == 'read'}
                                        <i class="icon-check wa-read"></i><i class="icon-check wa-read"></i>
                                    {elseif $msg.status == 'failed'}
                                        <i class="icon-warning-sign wa-failed"></i>
                                    {else}
                                        <i class="icon-time"></i>
                                    {/if}
                                </span>
                            {/if}
                        </div>
                    </div>
                </div>
            {/foreach}
        {/if}
    </div>

    {* ── Input Area ── *}
    <div class="wa-chat-footer">
        <div class="wa-chat-input-wrap">
            <textarea id="wa-input" class="wa-chat-input" rows="1" placeholder="Type a message..." maxlength="4096"></textarea>
        </div>
        <button id="wa-send-btn" class="wa-send-btn" title="Send message">
            <i class="icon-paper-plane"></i>
        </button>
    </div>

    {* ── Sending overlay ── *}
    <div class="wa-sending-overlay" id="wa-sending-overlay" style="display:none;">
        <i class="icon-refresh icon-spin"></i> Sending...
    </div>
</div>

<link rel="stylesheet" href="{$module_dir|escape:'html':'UTF-8'}views/css/chat.css">
<script src="{$module_dir|escape:'html':'UTF-8'}views/js/chat.js" defer></script>
