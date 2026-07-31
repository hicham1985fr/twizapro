console.log('[WA-Chat] Script loaded');

(function waitForReady() {
    console.log('[WA-Chat] waitForReady: jQuery=' + (typeof jQuery !== 'undefined') + ', widget=' + !!document.getElementById('wa-chat-widget'));

    // Wait for both jQuery and the widget DOM element
    if (typeof jQuery === 'undefined' || !document.getElementById('wa-chat-widget')) {
        setTimeout(waitForReady, 200);
        return;
    }

    console.log('[WA-Chat] jQuery and widget found, initializing...');

    jQuery(function ($) {
        var $widget = $('#wa-chat-widget');
        if (!$widget.length) { console.log('[WA-Chat] ERROR: widget not found via jQuery'); return; }

        var cfg = {
            idOrder:       $widget.attr('data-id-order'),
            ajaxUrl:       $widget.attr('data-ajax-url'),
            token:         $widget.attr('data-token'),
            customerName:  $widget.attr('data-customer-name'),
            customerPhone: $widget.attr('data-customer-phone'),
            pollInterval:  parseInt($widget.attr('data-poll-interval')) || 5000
        };

        console.log('[WA-Chat] Config:', JSON.stringify(cfg));
        if (!cfg.idOrder || !cfg.ajaxUrl) { console.log('[WA-Chat] ERROR: missing config'); return; }
        console.log('[WA-Chat] Binding events...');
    var $body        = $('#wa-chat-body');
    var $input       = $('#wa-input');
    var $sendBtn     = $('#wa-send-btn');
    var $overlay     = $('#wa-sending-overlay');
    var $badge       = $('#wa-unread-badge');
    var $statusIcon  = $('#wa-connection-status');
    var lastMsgId    = 0;
    var pollTimer    = null;
    var isFirstLoad  = true;

    // ── Init ──
    initLastMsgId();
    scrollToBottom(false);
    startPolling();
    autoResizeInput();

    // ── Send button ──
    $sendBtn.on('click', function () {
        sendMessage();
    });

    // ── Enter to send, Shift+Enter for newline ──
    $input.on('keydown', function (e) {
        if (e.which === 13 && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });

    // ── Auto-resize textarea ──
    function autoResizeInput() {
        $input.on('input', function () {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 100) + 'px';
        });
    }

    // ── Send message ──
    function sendMessage() {
        var text = $.trim($input.val());
        if (!text) return;

        $sendBtn.prop('disabled', true);
        $overlay.show();

        // Optimistic: add message to UI immediately
        var tempMsg = createMsgHtml({
            direction: 'outgoing',
            sender_type: 'admin',
            message_text: text,
            date_add: nowFormatted(),
            status: 'pending'
        }, true);
        $body.find('.wa-chat-empty').remove();
        $body.append(tempMsg);
        scrollToBottom(true);

        $input.val('').trigger('input');

        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: {
                action: 'sendMessage',
                id_order: cfg.idOrder,
                message: text,
                token: cfg.token
            },
            dataType: 'json',
            success: function (res) {
                if (res.success) {
                    // Replace pending with sent status
                    tempMsg.find('.wa-msg-status').html('<i class="icon-check"></i>');
                    tempMsg.removeClass('wa-msg-pending');
                } else {
                    tempMsg.find('.wa-msg-bubble').addClass('wa-bubble-failed');
                    tempMsg.find('.wa-msg-status').html('<i class="icon-warning-sign wa-failed"></i>');
                    showError(res.error || 'Failed to send');
                }
            },
            error: function () {
                tempMsg.find('.wa-msg-bubble').addClass('wa-bubble-failed');
                tempMsg.find('.wa-msg-status').html('<i class="icon-warning-sign wa-failed"></i>');
                showError('Network error');
            },
            complete: function () {
                $sendBtn.prop('disabled', false);
                $overlay.hide();
                // Refresh to get server state
                loadMessages();
            }
        });
    }

    // ── Load messages via AJAX ──
    function loadMessages() {
        $statusIcon.addClass('wa-polling');

        $.ajax({
            url: cfg.ajaxUrl,
            data: {
                action: 'getMessages',
                id_order: cfg.idOrder,
                token: cfg.token
            },
            dataType: 'json',
            success: function (res) {
                if (res.success && res.messages) {
                    renderMessages(res.messages);
                }
            },
            error: function () {
                // Silent fail on poll
            },
            complete: function () {
                $statusIcon.removeClass('wa-polling');
            }
        });
    }

    // ── Render all messages ──
    function renderMessages(messages) {
        var wasAtBottom = isScrolledToBottom();
        var hadNewIncoming = false;

        $body.empty();

        if (!messages || messages.length === 0) {
            $body.html(
                '<div class="wa-chat-empty" id="wa-chat-empty">' +
                    '<div class="wa-chat-empty-icon"><i class="icon-comments"></i></div>' +
                    '<p>No messages yet</p>' +
                    '<small>Send a WhatsApp message to start the conversation</small>' +
                '</div>'
            );
            lastMsgId = 0;
            return;
        }

        var lastDate = '';
        var newLastMsgId = 0;

        $.each(messages, function (i, msg) {
            var msgId = parseInt(msg.id_conversation) || 0;
            if (msgId > newLastMsgId) newLastMsgId = msgId;

            // Date separator
            var msgDate = msg.date_add.substring(0, 10);
            if (msgDate !== lastDate) {
                $body.append(
                    '<div class="wa-date-separator"><span>' + formatDate(msg.date_add) + '</span></div>'
                );
                lastDate = msgDate;
            }

            var isNew = !isFirstLoad && msgId > lastMsgId;
            if (isNew && msg.direction === 'incoming') hadNewIncoming = true;

            $body.append(createMsgHtml(msg, isNew));
        });

        // Update badge
        if (hadNewIncoming) {
            var currentBadge = parseInt($badge.text()) || 0;
            $badge.text(currentBadge + 1).show();
        }

        if (isFirstLoad || wasAtBottom) {
            scrollToBottom(isFirstLoad ? false : true);
        }

        lastMsgId = newLastMsgId;
        isFirstLoad = false;
    }

    // ── Create a single message HTML ──
    function createMsgHtml(msg, isNew) {
        var dirClass = msg.direction === 'outgoing' ? 'wa-msg-out' : 'wa-msg-in';
        var animClass = isNew ? ' wa-msg-new' : '';
        var failedClass = msg.status === 'failed' ? ' wa-bubble-failed' : '';

        var $msg = $('<div class="wa-msg ' + dirClass + animClass + '"></div>');
        var $bubble = $('<div class="wa-msg-bubble' + failedClass + '"></div>');

        // Sender label
        if (msg.direction === 'outgoing') {
            if (msg.sender_type === 'system') {
                $bubble.append('<div class="wa-msg-sender wa-sender-system">System</div>');
            } else if (msg.sender_type === 'admin') {
                var name = 'Admin';
                if (msg.employee_firstname) {
                    name = escapeHtml(msg.employee_firstname + ' ' + (msg.employee_lastname || ''));
                }
                $bubble.append('<div class="wa-msg-sender wa-sender-admin">' + name + '</div>');
            }
        }

        // Text
        var escapedText = escapeHtml(msg.message_text).replace(/\n/g, '<br>');
        $bubble.append('<div class="wa-msg-text">' + escapedText + '</div>');

        // Footer
        var time = formatTime(msg.date_add);
        var statusHtml = '';
        if (msg.direction === 'outgoing') {
            statusHtml = getStatusIcon(msg.status);
        }
        $bubble.append(
            '<div class="wa-msg-footer">' +
                '<span class="wa-msg-time">' + time + '</span>' +
                '<span class="wa-msg-status">' + statusHtml + '</span>' +
            '</div>'
        );

        $msg.append($bubble);
        return $msg;
    }

    // ── Status icons ──
    function getStatusIcon(status) {
        switch (status) {
            case 'sent':
                return '<i class="icon-check"></i>';
            case 'delivered':
                return '<i class="icon-check"></i><i class="icon-check"></i>';
            case 'read':
                return '<i class="icon-check wa-read"></i><i class="icon-check wa-read"></i>';
            case 'failed':
                return '<i class="icon-warning-sign wa-failed"></i>';
            default:
                return '<i class="icon-time"></i>';
        }
    }

    // ── Helpers ──
    function scrollToBottom(smooth) {
        if (!$body[0]) return;
        if (smooth) {
            $body.animate({ scrollTop: $body[0].scrollHeight }, 300);
        } else {
            $body.scrollTop($body[0].scrollHeight);
        }
    }

    function isScrolledToBottom() {
        if (!$body[0]) return true;
        return ($body[0].scrollHeight - $body.scrollTop() - $body.outerHeight()) < 60;
    }

    function initLastMsgId() {
        var $msgs = $body.find('.wa-msg[data-id]');
        $msgs.each(function () {
            var id = parseInt($(this).attr('data-id')) || 0;
            if (id > lastMsgId) lastMsgId = id;
        });
    }

    function startPolling() {
        if (pollTimer) clearInterval(pollTimer);
        pollTimer = setInterval(loadMessages, cfg.pollInterval);
    }

    function formatTime(dateStr) {
        if (!dateStr) return '';
        var d = new Date(dateStr.replace(' ', 'T'));
        if (isNaN(d)) return '';
        return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    }

    function formatDate(dateStr) {
        if (!dateStr) return '';
        var d = new Date(dateStr.replace(' ', 'T'));
        if (isNaN(d)) return '';

        var today = new Date();
        var yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);

        if (sameDay(d, today)) return 'Today';
        if (sameDay(d, yesterday)) return 'Yesterday';

        return ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear();
    }

    function sameDay(a, b) {
        return a.getDate() === b.getDate() &&
               a.getMonth() === b.getMonth() &&
               a.getFullYear() === b.getFullYear();
    }

    function nowFormatted() {
        var d = new Date();
        return d.getFullYear() + '-' +
               ('0' + (d.getMonth() + 1)).slice(-2) + '-' +
               ('0' + d.getDate()).slice(-2) + ' ' +
               ('0' + d.getHours()).slice(-2) + ':' +
               ('0' + d.getMinutes()).slice(-2) + ':' +
               ('0' + d.getSeconds()).slice(-2);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return str
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function showError(msg) {
        // Brief inline error
        var $err = $('<div class="wa-sending-overlay" style="background:rgba(244,67,54,0.85);">' + escapeHtml(msg) + '</div>');
        $('#wa-chat-widget').append($err);
        setTimeout(function () { $err.fadeOut(300, function () { $err.remove(); }); }, 3000);
    }

    }); // end jQuery(function)
})(); // end waitForReady
