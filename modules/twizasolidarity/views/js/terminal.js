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

(function () {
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
}());
