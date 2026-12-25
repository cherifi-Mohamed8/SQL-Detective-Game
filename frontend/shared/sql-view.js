// The evidence side of a case: editor, tables, results and history. Used by
// case-detail (SQL runs in the browser) and match (SQL runs on the server).

import { colourSql } from "./sql-colors.js";
import { explainError, noteOnResult } from "./sql-help.js";
import { replaceText, SuggestBox } from "./sql-suggest.js";

const HISTORY_LIMIT = 30;
// Hard to reach on a phone keyboard, so they get buttons. | marks the cursor.
const KEYS = ["SELECT", "*", "FROM", "WHERE", "=", "'|'", ",", "AND", "OR", "JOIN", "ON", ".", "(|)", "LIKE", "%", "<", ">",
  "COUNT(|)", "GROUP BY", "ORDER BY", "DESC", "LIMIT", "NOT", "IN", "_", ";"];
const oneColumn = matchMedia("(max-width: 60rem)"); // the same width as in the pages' CSS
const touch = matchMedia("(pointer: coarse)");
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

/** What is true in a history case. The server sends it only when the case is over. */
export function showTruth(historyNote) {
  document.getElementById("truth").hidden = !historyNote;
  document.getElementById("truth-text").replaceChildren(...(historyNote ?? "").split(/\n{2,}/).map((text) => {
    const paragraph = element("p");
    for (const line of text.split("\n")) {
      // "Title of a source https://address" becomes a link.
      const [, title, address] = line.match(/^(.+) (https:\/\/\S+)$/) ?? [];
      const part = element(title ? "a" : "span", title ?? line);
      if (address) Object.assign(part, { href: address, target: "_blank", rel: "noopener" });
      paragraph.append(part);
    }
    return paragraph;
  }));
}

export class SqlView {
  #name;
  #run;
  #reset;
  #onRun;
  #suggest = new SuggestBox({ editor: $("sql"), colours: $("sql-colours"), list: $("suggestions"), keys: $("keys") });
  #tabs = [...document.querySelectorAll("[role=tab]")];

  /**
   * name: keeps this case's query and history apart from the others.
   * run(sql): resolves to { columns, rows, truncated }.
   * reset(): restores the data and resolves to the tables.
   * onRun({ sql, result }): called after each query; result is null after an error.
   */
  constructor({ name, run, reset, onRun = () => {} }) {
    this.#name = name;
    this.#run = run;
    this.#reset = reset;
    this.#onRun = onRun;
    this.#connect();
  }

  /** Show the last query, or the case's first one, and the history. */
  start(starterQuery) {
    this.setQuery(this.#recall("query") ?? starterQuery);
    this.#showHistory();
  }

  setBusy(busy) {
    $("run").disabled = busy;
    $("reset").disabled = busy;
    $("run").textContent = busy ? "Running…" : "Run query";
  }

  showTables(tables) {
    this.#suggest.tables = tables;
    $("tables-status").textContent = oneColumn.matches
      ? "Open a table to see its columns. Select a column to add it to your query."
      : "Select a column to add it to your query.";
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
    const box = element("details", undefined, "db-table panel");
    box.open = !oneColumn.matches; // on a phone, open tables would fill many screens
    const summary = element("summary");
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
      button.addEventListener("click", () => {
        this.#insert(column.name);
        if (!touch.matches) return $("sql").focus();
        // The editor may be off the screen, and focus would open the keyboard.
        button.classList.add("added");
        setTimeout(() => button.classList.remove("added"), 900);
      });
      const item = element("li");
      item.append(button);
      list.append(item);
    }
    summary.append(heading);
    box.append(summary, list);
    return box;
  }

  #insert(text) {
    const editor = $("sql");
    replaceText(editor, editor.selectionStart, editor.selectionEnd, text);
  }

  /** One of KEYS. Words get the spaces they need, and | becomes the cursor. */
  #insertKey(key) {
    const editor = $("sql");
    const isWord = /^[A-Z]/.test(key);
    const before = isWord && /[^\s(]$/.test(editor.value.slice(0, editor.selectionStart)) ? " " : "";
    const [left, right] = key.split("|");
    this.#insert(before + left + (right ?? (isWord ? " " : "")));
    if (right) editor.selectionStart = editor.selectionEnd -= right.length;
  }

  setQuery(sql) {
    $("sql").value = sql;
    this.#queryChanged();
  }

  #queryChanged() {
    const sql = $("sql").value;
    colourSql($("sql-colours"), `${sql}\n`); // the empty last line needs its height too
    this.#remember("query", sql);
  }

  /** Phones turn ' into ’ and -- into —, which SQL does not understand. */
  #straighten(event) {
    if (event.inputType === "insertFromPaste" || event.isComposing) return;
    const editor = $("sql");
    const plain = (text) => text.replace(/[‘’]/g, "'").replace(/[“”]/g, '"').replace(/—/g, "--");
    const fixed = plain(editor.value);
    if (fixed === editor.value) return;
    const cursor = plain(editor.value.slice(0, editor.selectionStart)).length;
    editor.value = fixed;
    editor.setSelectionRange(cursor, cursor);
  }

  #showRows(sql, { columns, rows, truncated }, elapsed) {
    $("result-status").textContent =
      columns.length === 0
        ? "Done. This query returned no rows."
        : `${truncated ? `First ${rows.length} rows` : plural(rows.length, "row")}, ${elapsed} ms`;
    const note = columns.length > 0 && noteOnResult(sql, rows.length);
    if (note) $("result-status").textContent += `. ${note}`;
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

  #showError(message, sql) {
    $("result-status").textContent = "The query did not run.";
    $("result-table").hidden = true;
    const explanation = explainError(message, sql, this.#suggest.tables);
    $("sql-error").replaceChildren(...(explanation ? [element("span", explanation, "explanation")] : []), message);
    $("sql-error").hidden = false;
  }

  #showHistory() {
    const history = this.#recall("history") ?? [];
    $("history-empty").hidden = history.length > 0;
    $("history").replaceChildren(
      ...history.map((sql) => {
        const button = element("button");
        colourSql(button, sql);
        button.type = "button";
        button.title = "Put this query back in the editor";
        button.addEventListener("click", () => {
          this.setQuery(sql);
          if (touch.matches) $("workspace").scrollIntoView();
          else $("sql").focus();
        });
        const item = element("li");
        item.append(button);
        return item;
      }),
    );
  }

  async #runQuery() {
    this.#suggest.close();
    const sql = $("sql").value.trim();
    if (sql === "" || $("run").disabled) return;
    this.setBusy(true);
    $("sql-error").hidden = true;
    const history = (this.#recall("history") ?? []).filter((item) => item !== sql);
    this.#remember("history", [sql, ...history].slice(0, HISTORY_LIMIT));
    this.#showHistory();

    const started = performance.now();
    let result = null;
    try {
      result = await this.#run(sql);
      this.#showRows(sql, result, Math.max(1, Math.round(performance.now() - started)));
    } catch (error) {
      this.#showError(error.message, sql);
    }
    this.#selectTab($("tab-results"));
    await this.#onRun({ sql, result });
    this.setBusy(false);
    if (oneColumn.matches) {
      $("sql").blur(); // closes the phone's keyboard, which covers the results
      // Show the query with its results, or only the results after a long query.
      const tabs = document.querySelector(".feedback:not([hidden])") ?? document.querySelector(".tabs");
      const above = tabs.getBoundingClientRect().top - $("workspace").getBoundingClientRect().top;
      (above < innerHeight * 0.5 ? $("workspace") : tabs).scrollIntoView();
    }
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
        if (button.parentElement.getBoundingClientRect().top <= 0) $("workspace").scrollIntoView();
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
    $("sql").addEventListener("input", (event) => {
      this.#straighten(event);
      this.#queryChanged();
      this.#suggest.update();
    });
    for (const key of KEYS) {
      const button = element("button", key.replace("|", key.startsWith("'") ? " " : ""));
      button.type = "button";
      button.addEventListener("pointerdown", (event) => event.preventDefault());
      button.addEventListener("mousedown", (event) => event.preventDefault()); // keeps the keyboard open
      button.addEventListener("click", () => this.#insertKey(key));
      $("keys").append(button);
    }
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
