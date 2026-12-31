/*
 * This file is part of the Austral Form Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

/**
 * Part of the validity of a challenge during which its solution is sent: the rest is for the time of the request.
 *
 * @type {number}
 */
const VALIDITY_RATIO = 0.9;

/**
 * Proof of work of a protected form: <austral-antispam> (templates/form/antispam.html.twig), inside the <form>.
 *
 * The challenge is asked and solved in a worker when the visitor starts to use the form (display "invisible") or ticks
 * the checkbox (display "checkbox"). A form sent before the end waits for the solution, then is sent again by
 * requestSubmit(): its other listeners (AJAX...) see a normal submit. A solution is used once: when the form stays in
 * the page after it was sent, the next submit asks for another one.
 *
 * The attribute data-state is "idle", "running", "verified" or "error". The texts are in the page: the script shows the
 * one of the moment, [data-antispam-message="running|verified|error|required"], and hides the others.
 */
export default class AustralAntispam extends HTMLElement {

  /**
   * Called for each form added to the page, also when it is replaced in AJAX.
   *
   * @return {void}
   */
  connectedCallback() {
    this.form = this.closest("form");
    this.controller = new AbortController();
    this.running = null;
    this.waiting = false;
    this.refused = false;
    this.expiresAt = 0;
    // The HTML can come from a page that was already used (copy of the DOM)
    this.setState("idle");
    if (!this.form) {
      return;
    }

    const options = {signal: this.controller.signal};
    // Capture: before the listeners that send the form in AJAX
    this.form.addEventListener("submit", (event) => this.onSubmit(event), {capture: true, ...options});
    // The data of the form are read to be sent, by the browser or by a script: the solution is used
    this.form.addEventListener("formdata", () => {
      this.expiresAt = 0;
    }, options);
    if (this.dataset.display === "checkbox") {
      // Capture: before the scripts of the theme, which read the state of the box
      this.addEventListener("change", (event) => {
        if (event.target !== this.checkbox) {
          return;
        }
        if (this.isLocked()) {
          // Once ticked, the box stays ticked; after an error, it can be ticked again
          this.checkbox.checked = true;
        }
        else if (this.checkbox.checked && !this.isReady()) {
          this.run();
        }
      }, {capture: true, ...options});
    }
    else {
      const start = () => {
        if (this.dataset.state === "idle") {
          this.run();
        }
      };
      this.form.addEventListener("focusin", start, options);
      this.form.addEventListener("pointerdown", start, options);
      if (this.form.contains(document.activeElement)) {
        start();
      }
    }
  }

  /**
   * Stops the request and the worker, and removes the listeners.
   *
   * @return {void}
   */
  disconnectedCallback() {
    this.controller.abort();
    this.setState("idle");
  }

  /**
   * @return {HTMLInputElement|null}
   */
  get checkbox() {
    return this.querySelector("[data-antispam-checkbox]");
  }

  /**
   * Whether the form can be sent: with a solution that is still valid, or without solution when the server refused the
   * token of the page (too old). It then refuses the form too, and gives a new token with the values typed.
   *
   * @return {boolean}
   */
  isReady() {
    return this.refused || Date.now() < this.expiresAt;
  }

  /**
   * Whether the checkbox cannot be unticked: its proof of work runs or is done.
   *
   * @return {boolean}
   */
  isLocked() {
    return ["running", "verified"].includes(this.dataset.state);
  }

  /**
   * Holds the form until its solution is found.
   *
   * @param {SubmitEvent} event
   * @return {Promise<void>}
   */
  async onSubmit(event) {
    const unchecked = !this.refused && this.checkbox !== null && !this.checkbox.checked;
    if (this.isReady() && !unchecked) {
      return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
    if (this.waiting) {
      return;
    }
    if (unchecked) {
      this.showMessage("required");
      this.checkbox.focus();
      return;
    }

    const submitter = event.submitter;
    const signal = this.controller.signal;
    this.waiting = true;
    this.showMessage("running");
    await this.run();
    if (signal.aborted) {
      return;
    }
    this.waiting = false;
    if (this.isReady()) {
      this.form.requestSubmit(submitter?.form === this.form && !submitter.disabled ? submitter : null);
    }
  }

  /**
   * Gets a solution, only once at a time.
   *
   * @return {Promise<void>} Resolved also after a failure: see isReady().
   */
  run() {
    if (!this.running) {
      const running = this.solve(this.controller.signal).finally(() => {
        if (this.running === running) {
          this.running = null;
        }
      });
      this.running = running;
    }

    return this.running;
  }

  /**
   * Asks for a challenge, solves it and writes the solution in the form.
   *
   * @param {AbortSignal} signal
   * @return {Promise<void>}
   */
  async solve(signal) {
    this.setState("running");
    try {
      const url = new URL(this.dataset.challengeUrl, document.baseURI);
      url.searchParams.set("token", this.dataset.token);
      const response = await fetch(url, {headers: {Accept: "application/json"}, cache: "no-store", signal});
      if (response.status === 400) {
        this.refused = true;
      }
      if (!response.ok) {
        throw new Error(`Antispam challenge: ${response.status}`);
      }
      const challenge = await response.json();
      const expiresAt = Date.now() + challenge.expires_in * VALIDITY_RATIO * 1000;
      const number = await this.work(challenge, signal);
      if (Date.now() >= expiresAt) {
        throw new Error("Antispam challenge: expired before its solution");
      }
      this.querySelector("[data-antispam-solution]").value = `${challenge.challenge}.${number}`;
      this.expiresAt = expiresAt;
      this.setState("verified");
    } catch (error) {
      if (!signal.aborted) {
        this.setState("error");
      }
    }
  }

  /**
   * Finds the number of the challenge in a worker: the page stays usable.
   *
   * @param {{salt: string, hash: string}} challenge
   * @param {AbortSignal} signal
   * @return {Promise<number>}
   */
  work(challenge, signal) {
    let worker = null;

    return new Promise((resolve, reject) => {
      signal.throwIfAborted();
      signal.addEventListener("abort", () => reject(signal.reason), {once: true});
      worker = new Worker(new URL("./worker.js", import.meta.url));
      worker.addEventListener("message", (event) => event.data === null ? reject(new Error("Antispam challenge: no solution")) : resolve(event.data));
      worker.addEventListener("error", () => reject(new Error("Antispam challenge: the worker cannot run")));
      worker.postMessage({salt: challenge.salt, hash: challenge.hash});
    }).finally(() => worker?.terminate());
  }

  /**
   * The display "invisible" says nothing until the visitor waits for it.
   *
   * @param {string} state
   * @return {void}
   */
  setState(state) {
    this.dataset.state = state;
    this.checkbox?.setAttribute("aria-readonly", String(this.isLocked()));
    this.showMessage(this.checkbox || this.waiting ? state : null);
  }

  /**
   * Shows one message and hides the others: none with null, or with a name without message ("idle").
   *
   * @param {string|null} name
   * @return {void}
   */
  showMessage(name) {
    this.querySelectorAll("[data-antispam-message]").forEach((message) => {
      message.hidden = message.dataset.antispamMessage !== name;
    });
  }

}
