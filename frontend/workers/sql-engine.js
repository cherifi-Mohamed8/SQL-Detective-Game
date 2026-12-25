// Page side of the SQL worker. A query that runs too long is stopped by ending
// the worker; a fresh one then opens the original database again.

const QUERY_LIMIT_MS = 3000;
const START_LIMIT_MS = 20000;

export class SqlEngine {
  #worker = null;
  #bytes = null;
  #pending = null;
  #lastId = 0;

  /** Load a database file. Returns its tables. */
  open(bytes) {
    this.#bytes = bytes;
    return this.reset();
  }

  /** Go back to the original data, undoing any change the player made. */
  reset() {
    this.#stop("The query was cancelled.");
    this.#worker = new Worker(new URL("./sql.worker.js", import.meta.url));
    this.#worker.onmessage = ({ data }) => this.#settle(data);
    this.#worker.onerror = () => this.#stop("The SQL engine could not start. Reload the page.");
    return this.#send({ type: "open", bytes: this.#bytes }, START_LIMIT_MS, "The SQL engine took too long to start. Reload the page.");
  }

  /** Run SQL. Rejects on SQL errors, and when the time limit is reached. */
  async run(sql) {
    if (!this.#worker) await this.reset();
    return this.#send(
      { type: "run", sql },
      QUERY_LIMIT_MS,
      "Stopped after 3 seconds. The query was too slow or never ends; check your joins. The case data was restored.",
    );
  }

  close() {
    this.#stop("The engine was closed.");
  }

  #send(message, limit, timeoutMessage) {
    if (this.#pending) return Promise.reject(new Error("Another query is still running."));
    const id = ++this.#lastId;
    return new Promise((resolve, reject) => {
      const timer = setTimeout(() => this.#stop(timeoutMessage), limit);
      this.#pending = { id, resolve, reject, timer };
      this.#worker.postMessage({ id, ...message });
    });
  }

  #settle({ id, result, error }) {
    const pending = this.#pending;
    if (pending?.id !== id) return;
    clearTimeout(pending.timer);
    this.#pending = null;
    if (error === undefined) pending.resolve(result);
    else pending.reject(new Error(error));
  }

  #stop(reason) {
    this.#worker?.terminate();
    this.#worker = null;
    const pending = this.#pending;
    this.#pending = null;
    if (pending) {
      clearTimeout(pending.timer);
      pending.reject(new Error(reason));
    }
  }
}
