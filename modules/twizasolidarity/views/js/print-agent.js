/**
 * TWIZA Solidarity — the local agent's half of the print port (T8).
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  THIS FILE IS THE WHOLE OF WHAT D-T1 PROMISED WOULD BE REVERSIBLE.     │
 * │                                                                        │
 * │  It claims `window.tsPrintPort` BEFORE `print-port.js` runs, so the    │
 * │  browser fallback stands down of its own accord. Not one line of the   │
 * │  terminal changes, and removing this file puts the print dialog back.  │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * ── IT TALKS TO 127.0.0.1 AND NOWHERE ELSE ──
 *
 * The agent runs on the counter's own machine. This is the only file in the
 * module allowed to make a request from the browser at all, and the address
 * is pinned to the loopback: a print port that could be pointed at a host on
 * the internet is a receipt leaving the shop.
 *
 * ── WHY THE AGENT IS GIVEN A URL AND NOT TEXT ──
 *
 * ESC/POS text mode prints left to right, one byte at a time. It does not
 * shape Arabic letters into their joining forms and does not reorder a
 * bidirectional line, so sending CP1256 produces isolated letters in the
 * wrong order — unreadable. Every receipt this shop prints carries Arabic.
 *
 * So the agent is handed the receipt's URL, renders it exactly as the
 * browser would, and sends the result as a RASTER (`GS v 0`). The shaping
 * problem is then the renderer's, which already solved it.
 *
 * See `docs/POS_PRINT_AGENT.md` for the protocol and a reference agent.
 *
 * ── NOTHING HERE WAS TESTED AGAINST A PRINTER ──
 *
 * There is no thermal printer and no cash drawer on this installation. What
 * is verified is the CONTRACT: this claims the port, it degrades to false
 * when no agent answers, and the terminal then falls back to its plain link.
 * The bytes on the wire are unverified until hardware exists.
 *
 * @license Proprietary
 */

(function () {
	'use strict';

	/* The loopback, and a port number that is not a well-known one. An agent
	   is a program the shop installs; it is not discovered and not guessed. */
	var AGENT = 'http://127.0.0.1:9109';

	/* A counter serves customers. An agent that has not answered in two
	   seconds is an agent the cashier should stop waiting for — the fallback
	   is one print dialog, which is slower than a thermal printer and much
	   faster than a queue. */
	var PATIENCE = 2000;

	function ask(path, body) {
		return new Promise(function (resolve) {
			var done = false;

			var finish = function (value) {
				if (done) {
					return;
				}

				done = true;
				resolve(value);
			};

			window.setTimeout(function () { finish(false); }, PATIENCE);

			try {
				window.fetch(AGENT + path, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify(body || {})
				}).then(function (response) {
					/* A 200 is the agent saying it TOOK the job. Anything else
					   — busy, no paper, no printer — is a false, because the
					   contract forbids answering true for work not done. */
					finish(response.ok === true);
				}).catch(function () {
					/* No agent listening is the ordinary case on a machine
					   that has none. It is not an error and not logged. */
					finish(false);
				});
			} catch (e) {
				finish(false);
			}
		});
	}

	window.tsPrintPort = {
		name: 'agent',

		/**
		 * @param {{url: string, id_order: number}} receipt
		 * @returns {Promise<boolean>}
		 */
		send: function (receipt) {
			if (!receipt || typeof receipt.url !== 'string' || receipt.url === '') {
				return Promise.resolve(false);
			}

			/* ABSOLUTE, because the agent is a different process on a
			   different port and a relative path would mean nothing to it. */
			var url = receipt.url.indexOf('http') === 0
				? receipt.url
				: (window.location.origin + receipt.url);

			return ask('/print', {
				url: url,
				id_order: parseInt(receipt.id_order || 0, 10)
			});
		},

		/**
		 * Open the cash drawer through the printer's kick-out port.
		 *
		 * @returns {Promise<boolean>}
		 */
		kick: function () {
			return ask('/kick', {});
		}
	};
}());
