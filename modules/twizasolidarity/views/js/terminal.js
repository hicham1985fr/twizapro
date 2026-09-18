/**
 * TWIZA Solidarity — the counter terminal's tender pad.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  AN ENHANCEMENT, NEVER THE MECHANISM.                                  │
 * │                                                                        │
 * │  Every field this touches is a plain input inside a form that POSTs,   │
 * │  and the sale completes with this file absent, blocked, or broken. It  │
 * │  fills boxes faster and shows the change before the cashier presses    │
 * │  the button; it decides nothing.                                       │
 * │                                                                        │
 * │  THE CHANGE IT DISPLAYS IS NOT THE CHANGE THAT IS RECORDED. The server │
 * │  computes that with bcmath at scale 6 through `TillPolicy`; this is    │
 * │  JavaScript arithmetic on a float and is shown to a person, never sent │
 * │  anywhere. If the two ever disagree the server is right, and the       │
 * │  receipt and the drawer both come from the server.                     │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * @license Proprietary
 */

/* Named and exposed, because the pane it lives in is replaced on every tap:
   the live layer calls this again to re-arm the fresh DOM. It reads its
   whole state from the markup, so calling it twice is calling it once. */
window.tsTerminalPad = function () {
    'use strict';

    var pad = document.querySelector('.ts-term-pad');

    if (!pad) {
        return;
    }

    var fields = Array.prototype.slice.call(pad.querySelectorAll('[data-tender]'));
    var quick = pad.querySelector('[data-quick]');
    var readout = pad.querySelector('[data-change]');

    if (fields.length === 0) {
        return;
    }

    /* The quick amounts are hidden in the markup so that a browser with no
       script never shows buttons that would do nothing. */
    if (quick) {
        quick.hidden = false;
    }

    var due = parseFloat(pad.getAttribute('data-due') || '0');
    var active = fields[0];

    fields.forEach(function (field) {
        field.addEventListener('focus', function () {
            active = field;
        });
        field.addEventListener('input', render);
    });

    if (quick) {
        quick.addEventListener('click', function (event) {
            var button = event.target.closest('[data-amount]');

            if (!button) {
                return;
            }

            var amount = button.getAttribute('data-amount');

            if (amount === 'exact') {
                /* What is still owed after whatever is already in the OTHER
                   boxes — not the whole sale. A cashier who has already put
                   200 on a card wants « exact » to mean the remaining 300. */
                active.value = trim(Math.max(0, due - restOfTheBoxes(active)));
            } else {
                active.value = trim(parseFloat(active.value || '0') + parseFloat(amount));
            }

            active.focus();
            render();
        });
    }

    function restOfTheBoxes(except) {
        return fields.reduce(function (sum, field) {
            if (field === except) {
                return sum;
            }

            return sum + (parseFloat(field.value || '0') || 0);
        }, 0);
    }

    function trim(value) {
        /* Two decimals, and no trailing « .00 » on a whole number: a cashier
           reading « 200 » reads it faster than « 200.00 ». */
        return String(Math.round(value * 100) / 100);
    }

    function render() {
        if (!readout) {
            return;
        }

        var given = fields.reduce(function (sum, field) {
            return sum + (parseFloat(field.value || '0') || 0);
        }, 0);

        if (given <= 0) {
            readout.hidden = true;
            readout.textContent = '';

            return;
        }

        readout.hidden = false;

        var difference = Math.round((given - due) * 100) / 100;

        if (difference < 0) {
            readout.className = 'ts-term-change is-short';
            readout.textContent = readout.getAttribute('data-short') || ('−' + trim(-difference));

            return;
        }

        readout.className = 'ts-term-change is-ok';
        readout.textContent = (readout.getAttribute('data-give') || '') + ' ' + trim(difference);
    }

    render();
};

window.tsTerminalPad();

/**
 * The live basket.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  IT INTERCEPTS FORMS THAT ALREADY WORK.                                │
 * │                                                                        │
 * │  Every tile and every − / + is a real form posting to a real handler.  │
 * │  This catches the submit, sends the same fields to the same actions,   │
 * │  and swaps in the pane the SERVER rendered. Turn this off and the      │
 * │  terminal still sells — slower, with a page load between taps.         │
 * │                                                                        │
 * │  THE SALE IS NEVER INTERCEPTED. Completing one navigates, because a    │
 * │  cashier wants a clean screen and a change figure, not a pane that     │
 * │  quietly emptied itself.                                               │
 * └────────────────────────────────────────────────────────────────────────┘
 */
(function () {
    'use strict';

    var terminal = document.querySelector('.ts-terminal');

    if (!terminal || typeof window.fetch !== 'function') {
        return;
    }

    var endpoint = terminal.getAttribute('data-endpoint');
    var point = terminal.getAttribute('data-point');

    if (!endpoint || !point) {
        return;
    }

    /* Which submit button maps to which action. A form whose button is not
       named here is left alone and posts normally — which is how the sale
       keeps navigating without this file knowing anything about it. */
    var actions = {
        submitTsTermAdd: 'add',
        submitTsTermQuantity: 'quantity',
        submitTsTermRemove: 'remove',
        submitTsTermClear: 'clear'
    };

    var busy = false;

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!form || !terminal.contains(form)) {
            return;
        }

        var button = form.querySelector('[type="submit"][name]');
        var action = button ? actions[button.getAttribute('name')] : null;

        if (!action) {
            return;
        }

        event.preventDefault();

        /* One at a time. Two taps racing would answer out of order, and the
           basket the cashier ends up looking at would be the older one. */
        if (busy) {
            return;
        }

        busy = true;
        terminal.classList.add('is-working');

        var body = new FormData(form);
        body.append('do', action);
        body.append('ajax', '1');
        body.append('action', 'tsTermBasket');

        window.fetch(endpoint, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            if (answer && typeof answer.basket === 'string') {
                swap(answer.basket);
            }

            /* A refusal is SHOWN. A tap that does nothing and says nothing is
               how a cashier learns to distrust the screen. */
            if (answer && answer.ok === false && answer.error) {
                shout(answer.error);
            }
        }).catch(function () {
            /* The network is gone, or the answer was not JSON. Falling back to
               a real submit is better than a screen that stopped responding:
               the form still works, so let it. */
            form.submit();
        }).then(function () {
            busy = false;
            terminal.classList.remove('is-working');
        });
    });

    function swap(html) {
        var pane = terminal.querySelector('.ts-term-basket');

        if (!pane) {
            return;
        }

        var holder = document.createElement('div');
        holder.innerHTML = html;

        var fresh = holder.querySelector('.ts-term-basket');

        if (!fresh) {
            return;
        }

        pane.replaceWith(fresh);

        /* The pad is inside the pane that was just replaced, so its listeners
           went with it. Re-arming is one call because the pad sets itself up
           from the DOM it finds. */
        if (typeof window.tsTerminalPad === 'function') {
            window.tsTerminalPad();
        }
    }

    function shout(message) {
        var box = terminal.querySelector('[data-shout]');

        if (!box) {
            return;
        }

        box.textContent = message;
        box.hidden = false;

        window.clearTimeout(box._timer);
        box._timer = window.setTimeout(function () {
            box.hidden = true;
        }, 6000);
    }
}());

/**
 * ── T5: THE RECEIPT GOES THROUGH THE PORT, NOT THROUGH THE ADDRESS BAR ──
 *
 * The sold card has always carried a plain link to the receipt. It works, and
 * it is the reason this layer can exist at all: everything below is an
 * INTERCEPT. With this file blocked, with `print-port.js` missing, with a
 * popup blocker in the way — the link navigates and the cashier prints the
 * page, exactly as before.
 *
 * What the intercept buys is that the terminal does not go anywhere. A
 * cashier who prints a receipt is mid-shift with a customer in front of them,
 * and sending them to the back-office counter to press Ctrl+P means finding
 * their way back.
 *
 * `tsPrintPort` is asked, never bypassed. That is the whole of D-T1 being
 * reversible: when T8's agent claims the port, this code does not change.
 */
(function () {
	'use strict';

	var terminal = document.querySelector('.ts-terminal');

	if (!terminal) {
		return;
	}

	terminal.addEventListener('click', function (event) {
		var link = event.target.closest('[data-print-receipt]');

		if (!link) {
			return;
		}

		/* No port, no interception. The default action is a working receipt. */
		if (!window.tsPrintPort || typeof window.tsPrintPort.send !== 'function') {
			return;
		}

		event.preventDefault();

		var busy = link.getAttribute('data-busy') === '1';

		if (busy) {
			return;
		}

		link.setAttribute('data-busy', '1');

		window.tsPrintPort.send({
			url: link.getAttribute('href') || '',
			id_order: parseInt(link.getAttribute('data-order') || '0', 10)
		}).then(function (taken) {
			link.removeAttribute('data-busy');

			/* FALSE MEANS IT DID NOT TAKE THE JOB, so the cashier gets the
			   thing that always works rather than a message about why not. */
			if (!taken) {
				window.location.href = link.getAttribute('href');
			}
		}).catch(function () {
			link.removeAttribute('data-busy');
			window.location.href = link.getAttribute('href');
		});
	});
}());
