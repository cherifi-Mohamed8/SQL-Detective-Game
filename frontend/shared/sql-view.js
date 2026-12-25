// The evidence side of a case: editor, tables, results and history. Used by
// case-detail (SQL runs in the browser) and match (SQL runs on the server).

const HISTORY_LIMIT = 30;
const $ = (id) => document.getElementById(id);

export function plural(count, word) {
  return `${count} ${word}${count === 1 ? "" : "s"}`;
}

export function element(tag, text, className) {
  const node = document.createElement(tag);
  if (text !== undefined) node.textContent = text;
  if (className) node.className = className;
  return node;
}

/** Fill in the brief of a case. */
export function showBrief({ title, story, question, answerType }) {
  document.title = `${title} - SQL Detective`;
  $("title").textContent = title;
  $("story").replaceChildren(...story.split(/\n{2,}/).map((text) => element("p", text)));
  $("question").textContent = question;
  $("answer").inputMode = { integer: "numeric", decimal: "decimal" }[answerType] ?? "text";
  $("answer").placeholder = answerType === "date" ? "YYYY-MM-DD" : "";
}

export class SqlView {
  #name;
  #run;
  #reset;
  #tabs = [...document.querySelectorAll("[role=tab]")];

  /**
   * name: keeps this case's query and history apart from the others.
   * run(sql): resolves to { columns, rows, truncated }.
   * reset(): restores the data and resolves to the tables.
   */
  constructor({ name, run, reset }) {
    this.#name = name;
    this.#run = run;
    this.#reset = reset;
    this.#connect();
  }

  /** Show the last query, or the case's first one, and the history. */
  start(starterQuery) {
    $("sql").value = this.#recall("query") ?? starterQuery;
    this.#showHistory();
  }

  setBusy(busy) {
    $("run").disabled = busy;
    $("reset").disabled = busy;
    $("run").textContent = busy ? "Running…" : "Run query";
  }

  showTables(tables) {
    $("tables-status").textContent = "Select a column to add it to your query.";
    $("tables").replaceChildren(...tables.map((table) => this.#tableBox(table)));
  }

  // Browser storage can be blocked. The game works without it.
  #remember(key, value) {
    try {
      localStorage.setItem(`sqldg.${key}.${this.#name}`, JSON.stringify(value));
    } catch {
      // Nothing to do: the query simply is not remembered.
    }
  }

  #recall(key) {
    try {
      return JSON.parse(localStorage.getItem(`sqldg.${key}.${this.#name}`));
    } catch {
      return null;
    }
  }

  #selectTab(tab) {
    for (const item of this.#tabs) {
      const selected = item === tab;
      item.setAttribute("aria-selected", String(selected));
      item.tabIndex = selected ? 0 : -1;
      $(item.getAttribute("aria-controls")).hidden = !selected;
    }
  }

  #tableBox(table) {
    const box = element("div", undefined, "db-table panel");
    const heading = element("h3", table.name);
    heading.append(element("span", plural(table.rowCount, "row")));
    const list = element("ul");
    for (const column of table.columns) {
      const button = element("button", column.name);
      button.type = "button";
      const type = column.primaryKey
        ? `${column.type.toLowerCase()}, key`
        : column.references
          ? `→ ${column.references}`
          : column.type.toLowerCase();
      button.append(element("span", type));
      button.addEventListener("click", () => this.#insert(column.name));
      const item = element("li");
      item.append(button);
      list.append(item);
    }
    box.append(heading, list);
    return box;
  }

  #insert(text) {
    const editor = $("sql");
    editor.focus();
    editor.setRangeText(text, editor.selectionStart, editor.selectionEnd, "end");
    this.#remember("query", editor.value);
  }

  #showRows({ columns, rows, truncated }, elapsed) {
    $("result-status").textContent =
      columns.length === 0
        ? "Done. This query returned no rows."
        : `${truncated ? `First ${rows.length} rows` : plural(rows.length, "row")}, ${elapsed} ms`;
    $("result-table").hidden = columns.length === 0;
    if (columns.length === 0) return;

    const table = element("table");
    const head = table.createTHead().insertRow();
    for (const name of columns) {
      const cell = element("th", name);
      cell.scope = "col";
      head.append(cell);
    }
    const body = table.createTBody();
    for (const row of rows) {
      const line = body.insertRow();
      for (const value of row) {
        const cell = line.insertCell();
        cell.textContent = value ?? "NULL";
        if (value === null) cell.className = "null";
        else if (typeof value === "number") cell.className = "number";
      }
    }
    $("result-table").replaceChildren(table);
    $("result-table").scrollTo(0, 0);
  }

  #showError(message) {
    $("result-status").textContent = "The query did not run.";
    $("result-table").hidden = true;
    $("sql-error").textContent = message;
    $("sql-error").hidden = false;
  }

  #showHistory() {
    const history = this.#recall("history") ?? [];
    $("history-empty").hidden = history.length > 0;
    $("history").replaceChildren(
      ...history.map((sql) => {
        const button = element("button", sql);
        button.type = "button";
        button.title = "Put this query back in the editor";
        button.addEventListener("click", () => {
          $("sql").value = sql;
          this.#remember("query", sql);
          $("sql").focus();
        });
        const item = element("li");
        item.append(button);
        return item;
      }),
    );
  }

  async #runQuery() {
    const sql = $("sql").value.trim();
    if (sql === "" || $("run").disabled) return;
    this.setBusy(true);
    $("sql-error").hidden = true;
    const history = (this.#recall("history") ?? []).filter((item) => item !== sql);
    this.#remember("history", [sql, ...history].slice(0, HISTORY_LIMIT));
    this.#showHistory();

    const started = performance.now();
    try {
      this.#showRows(await this.#run(sql), Math.max(1, Math.round(performance.now() - started)));
    } catch (error) {
      this.#showError(error.message);
    }
    this.#selectTab($("tab-results"));
    this.setBusy(false);
  }

  async #resetData() {
    this.setBusy(true);
    try {
      this.showTables(await this.#reset());
      $("tables-status").textContent = "The case data is back to its original state.";
    } catch (error) {
      $("tables-status").textContent = error.message;
    }
    this.#selectTab($("tab-tables"));
    this.setBusy(false);
  }

  #connect() {
    for (const button of document.querySelectorAll(".view-switch button")) {
      button.addEventListener("click", () => {
        $("workspace").dataset.view = button.dataset.view;
        for (const other of button.parentElement.children) {
          other.setAttribute("aria-pressed", String(other === button));
        }
      });
    }
    for (const [index, tab] of this.#tabs.entries()) {
      tab.addEventListener("click", () => this.#selectTab(tab));
      tab.addEventListener("keydown", (event) => {
        const step = { ArrowRight: 1, ArrowLeft: -1 }[event.key];
        if (!step) return;
        const next = this.#tabs[(index + step + this.#tabs.length) % this.#tabs.length];
        this.#selectTab(next);
        next.focus();
      });
    }
    $("sql").addEventListener("input", () => this.#remember("query", $("sql").value));
    $("sql").addEventListener("keydown", (event) => {
      if ((event.ctrlKey || event.metaKey) && event.key === "Enter") {
        event.preventDefault();
        this.#runQuery();
      }
    });
    $("run").addEventListener("click", () => this.#runQuery());
    $("reset").addEventListener("click", () => this.#resetData());
  }
}
