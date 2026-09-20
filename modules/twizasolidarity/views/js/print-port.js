/**
 * TWIZA Solidarity — the print port.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  ONE SEAM, SO THE HARDWARE DECISION STAYS REVERSIBLE.                  │
 * │                                                                        │
 * │  D-T1: build the interface first, buy the hardware later. The whole    │
 * │  of that decision rests on this file — the terminal hands a receipt to │
 * │  `window.tsPrintPort.send()` and never calls `window.print()` itself,  │
 * │  so T8's local ESC/POS agent replaces an IMPLEMENTATION rather than    │
 * │  rewriting a screen.                                                   │
 * │                                                                        │
 * │  Nothing here talks to a network. A browser cannot reach a printer's   │
 * │  kick-out port. This file claims no more than it can do: it opens      │
 * │  the receipt the shop already renders, and asks the browser to         │
 * │  print it.                                                             │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * THE CONTRACT — what T8 must keep:
 *
 *   window.tsPrintPort.name            a short word naming the carrier
 *   window.tsPrintPort.send(receipt)   returns a Promise of a boolean
 *   window.tsPrintPort.kick()          returns a Promise of a boolean
 *
 *   receipt = { url: string, id_order: number }
 *
 *   `send()` RESOLVES FALSE RATHER THAN THROWING when it cannot take the
 *   job. A caller that has to catch an exception to find out it must fall
 *   back will one day forget to, and the cashier gets no paper and no
 *   message. False is an answer; an exception is an accident.
 *
 *   It never resolves true for a job it did not take. The terminal shows
 *   « sent to the printer » on true, and a cashier told that, holding
 *   nothing, will not press the button again.
 *
 * @license Proprietary
 */

(function () {
	'use strict';

	/* An agent that got here first keeps the port. T8's script loads before
	   this one and claims it; this file is then a no-op rather than a
	   downgrade that silently replaces a real printer with a dialog. */
	if (window.tsPrintPort && typeof window.tsPrintPort.send === 'function') {
		return;
	}

	/* Roughly an 80 mm receipt at screen scale. The window is small on
	   purpose: it is not for reading, it is for the print dialog that opens
	   over it, and a full-width window hides the terminal behind it. */
	var WINDOW_FEATURES = 'width=420,height=640,menubar=no,toolbar=no,location=no';

	window.tsPrintPort = {
		name: 'browser',

		/**
		 * Hand one receipt to the browser's print dialog.
		 *
		 * @param {{url: string, id_order: number}} receipt
		 * @returns {Promise<boolean>} true only if a window actually opened
		 */
		/**
		 * Open the cash drawer. A BROWSER CANNOT.
		 *
		 * Not over USB, not over serial. The drawer opens from the
		 * printer's kick-out port, and reaching that port needs software
		 * running on the counter's own machine — which is T8's agent.
		 *
		 * FALSE, IMMEDIATELY, AND NOT A THROW. The caller reads false as
		 * « turn the key yourself », which is what the cashier must do.
		 * A promise that resolved true here would have somebody waiting
		 * for a drawer that was never going to move.
		 *
		 * @returns {Promise<boolean>} always false
		 */
		kick: function () {
			return Promise.resolve(false);
		},

		send: function (receipt) {
			return new Promise(function (resolve) {
				if (!receipt || typeof receipt.url !== 'string' || receipt.url === '') {
					resolve(false);

					return;
				}

				var url = receipt.url + (receipt.url.indexOf('?') === -1 ? '?' : '&') + 'pos_print=1';
				var opened = null;

				try {
					opened = window.open(url, 'ts-receipt', WINDOW_FEATURES);
				} catch (e) {
					opened = null;
				}

				/* A blocked popup is the ordinary case, not an error: the
				   cashier's browser is doing what it was told. Answering
				   false sends the caller to the plain link, which navigates
				   and prints without any script at all. */
				resolve(!!opened);
			});
		}
	};
}());
