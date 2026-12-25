// Suggestions while typing SQL: a list at the cursor, or on touch screens
// buttons in the row under the editor, where the keyboard does not cover them.

import { KEYWORDS, sqlTokens } from "./sql-colors.js";

// The most useful first: that is the order in which they are suggested.
const PHRASES = ["SELECT", "FROM", "WHERE", "AND", "OR", "JOIN", "ON", "AS", "ORDER BY", "GROUP BY", "LIMIT", "LIKE", "IN",
  "NOT", "BETWEEN", "DISTINCT", "DESC", "ASC", "HAVING", "LEFT JOIN", "INNER JOIN", "IS NULL", "IS NOT NULL", "NOT IN",
  "NOT EXISTS", "EXISTS", "BY", "NULL", "CASE", "WHEN", "THEN", "ELSE", "END", "UNION", "UNION ALL", "EXCEPT", "INTERSECT",
  "WITH", "OFFSET", "USING", "OVER", "PARTITION BY", "INSERT INTO", "VALUES", "UPDATE", "SET", "DELETE FROM"];
const FUNCTIONS = ["COUNT", "SUM", "AVG", "MIN", "MAX", "ROUND", "LOWER", "UPPER", "LENGTH", "SUBSTR", "TRIM", "REPLACE",
  "INSTR", "COALESCE", "IFNULL", "DATE", "TIME", "DATETIME", "STRFTIME", "JULIANDAY", "GROUP_CONCAT", "ABS", "CAST"];
const NAME = "[\\p{L}_][\\p{L}\\p{N}_$]*";
const USED_TABLE = new RegExp(`(?:\\bfrom\\s|\\bjoin\\s|\\bupdate\\s|\\binto\\s|,)\\s*(${NAME})(?:\\s+(?:as\\s+)?(${NAME}))?`, "giu");
const QUALIFIER = new RegExp(`(${NAME})\\.$`, "u");
// After these, or after a sign such as = or (, a value comes next: a column.
const BEFORE_VALUE = new Set(`SELECT DISTINCT WHERE AND OR ON BY HAVING NOT WHEN THEN ELSE CASE BETWEEN LIKE IN SET USING`.split(" "));
const BEFORE_TABLE = new Set(["FROM", "JOIN", "INTO", "UPDATE"]);
const MOST = 8;

const quoted = (name) => (/^[a-z_]\w*$/i.test(name) && !KEYWORDS.has(name.toUpperCase()) ? name : `"${name.replaceAll('"', '""')}"`);
const tableItem = (table) => ({ label: table.name, insert: quoted(table.name), detail: "table" });
const columnItem = (column, detail) => ({ label: column.name, insert: quoted(column.name), detail });
const keywordItem = (text) => ({ label: text, insert: `${text} `, detail: "", keyword: true });
const functionItem = (name) => ({ label: name, insert: `${name}(|)`, detail: "function" });

/** Tables named in the query, by table name and by short name (alias). */
function usedTables(sql, tables) {
  const byName = new Map(tables.map((table) => [table.name.toLowerCase(), table]));
  const used = new Map();
  // Blank out texts and comments, so nothing inside them counts.
  let code = sql;
  for (const { kind, start, end } of sqlTokens(sql)) {
    if (kind === "string" || kind === "comment") code = code.slice(0, start) + " ".repeat(end - start) + code.slice(end);
  }
  for (const [, name, alias] of code.matchAll(USED_TABLE)) {
    const table = byName.get(name.toLowerCase());
    if (!table) continue;
    used.set(name.toLowerCase(), table);
    if (alias && !KEYWORDS.has(alias.toUpperCase())) used.set(alias.toLowerCase(), table);
  }
  return { byName, used };
}

/** Behind a comma in "FROM people p, ": another table comes next. */
function inTableList(before) {
  const list = before.match(/\bfrom\s([^()'"]*),\s*$/i)?.[1];
  return list !== undefined && !list.split(/[\s,]+/).some((word) => word.toUpperCase() !== "AS" && KEYWORDS.has(word.toUpperCase()));
}

/** What could come at `cursor`: { start, items }. `asked`: also with nothing typed. */
export function suggestions(sql, cursor, tables, asked = false) {
  const none = { start: cursor, items: [] };
  if (/^[\p{L}\p{N}_$]/u.test(sql.slice(cursor))) return none; // in the middle of a word

  const tokens = sqlTokens(sql.slice(0, cursor));
  const last = tokens.at(-1);
  const touching = last?.end === cursor;
  if (touching && last.kind !== "word") {
    // Still inside a text, a comment or a number, or right behind one.
    return none;
  }
  const word = touching ? last.text : "";
  const start = cursor - word.length;
  const before = sql.slice(0, start);
  const { byName, used } = usedTables(sql, tables);

  let items;
  const qualifier = before.match(QUALIFIER)?.[1].toLowerCase();
  const previous = tokens.at(touching ? -2 : -1);
  const previousWord = previous && before.slice(previous.end).trim() === "" ? previous.text.toUpperCase() : "";
  if (before.endsWith(".")) {
    const table = used.get(qualifier) ?? byName.get(qualifier);
    items = table?.columns.map((column) => columnItem(column, column.type.toLowerCase())) ?? [];
  } else if (BEFORE_TABLE.has(previousWord) || inTableList(before)) {
    items = tables.map(tableItem);
  } else if (/^(?:ORDER|GROUP|PARTITION)$/.test(previousWord)) {
    items = [keywordItem("BY")];
  } else {
    if (word === "" && !asked) return none;
    const columns = new Map();
    for (const table of used.size > 0 ? new Set(used.values()) : tables) {
      for (const column of table.columns) {
        const known = columns.get(column.name);
        columns.set(column.name, columnItem(column, known ? "several tables" : table.name));
      }
    }
    const names = [...columns.values(), ...FUNCTIONS.map(functionItem), ...tables.map(tableItem)];
    const phrases = PHRASES.map(keywordItem);
    const valueNext = BEFORE_VALUE.has(previousWord) || /[,(=<>+\-*/|]\s*$/.test(before);
    items = valueNext ? [...names, ...phrases] : [...phrases, ...names];
  }

  // Beginnings first, then names that contain the word: "id" finds person_id.
  const typed = word.toLowerCase();
  const begins = items.filter(({ label }) => label.toLowerCase().startsWith(typed));
  const contains = typed.length < 2 ? [] : items.filter((item) => !item.keyword && item.label.toLowerCase().indexOf(typed) > 0);
  return { start, items: [...begins, ...contains].filter(({ label }) => label.toLowerCase() !== typed).slice(0, MOST) };
}

/** Replace a part of the query. Undo works when the editor has the focus. */
export function replaceText(editor, start, end, text) {
  editor.setSelectionRange(start, end);
  // Old, but the only way that keeps the browser's undo steps.
  if (document.activeElement === editor && document.execCommand("insertText", false, text)) return;
  editor.setRangeText(text, start, end, "end");
  editor.dispatchEvent(new Event("input"));
}

export class SuggestBox {
  tables = [];
  #editor;
  #colours;
  #list;
  #keys;
  #touch = matchMedia("(pointer: coarse)");
  #start = 0;
  #items = [];
  #selected = 0;
  #moved = false; // Enter only accepts what was chosen with the arrow keys
  #accepting = false;

  /** colours: the coloured copy of the text, used to find the cursor's place. */
  constructor({ editor, colours, list, keys }) {
    this.#editor = editor;
    this.#colours = colours;
    this.#list = list;
    this.#keys = keys;
    editor.addEventListener("keydown", (event) => this.#key(event));
    editor.addEventListener("blur", () => this.close());
    editor.addEventListener("click", () => this.close());
    colours.parentElement.addEventListener("scroll", () => this.close());
  }

  /** Call this after the text changed and was coloured. */
  update(asked = false) {
    if (this.#accepting) return;
    const { selectionStart, selectionEnd, value } = this.#editor;
    if (selectionStart !== selectionEnd || document.activeElement !== this.#editor) return this.close();
    const { start, items } = suggestions(value, selectionStart, this.tables, asked);
    this.#start = start;
    this.#items = items;
    this.#selected = 0;
    this.#moved = false;
    this.#show();
  }

  close() {
    this.#items = [];
    this.#show();
  }

  #show() {
    const open = this.#items.length > 0;
    for (const old of this.#keys.querySelectorAll(".suggested")) old.remove();
    this.#list.hidden = !open || this.#touch.matches;
    this.#editor.removeAttribute("aria-activedescendant");
    if (!open) return;

    const nodes = this.#items.map((item, index) => {
      const node = document.createElement(this.#touch.matches ? "button" : "li");
      node.textContent = item.label;
      // Pressing must not take the focus, which would close the phone's keyboard.
      node.addEventListener("pointerdown", (event) => event.preventDefault());
      node.addEventListener("mousedown", (event) => event.preventDefault());
      node.addEventListener("click", () => this.#accept(index));
      return node;
    });
    if (this.#touch.matches) {
      for (const node of nodes) {
        node.type = "button";
        node.className = "suggested";
      }
      this.#keys.prepend(...nodes);
      this.#keys.scrollLeft = 0;
      return;
    }
    for (const [index, node] of nodes.entries()) {
      node.id = `suggestion-${index}`;
      node.setAttribute("role", "option");
      const detail = document.createElement("span");
      detail.textContent = this.#items[index].detail;
      node.append(detail);
    }
    this.#list.replaceChildren(...nodes);
    this.#select(0);
    this.#place();
  }

  #select(index) {
    this.#selected = (index + this.#items.length) % this.#items.length;
    for (const [position, node] of [...this.#list.children].entries()) {
      node.setAttribute("aria-selected", String(position === this.#selected));
    }
    this.#editor.setAttribute("aria-activedescendant", `suggestion-${this.#selected}`);
  }

  /** Under the word being typed, or above it at the bottom of the window. */
  #place() {
    const mark = document.createElement("span");
    mark.textContent = "\u200b";
    const walker = document.createTreeWalker(this.#colours, NodeFilter.SHOW_TEXT);
    let left = this.#start;
    let node = walker.nextNode();
    while (node && left > node.length) {
      left -= node.length;
      node = walker.nextNode();
    }
    const range = document.createRange();
    range.setStart(node, left);
    range.insertNode(mark);
    const word = mark.getBoundingClientRect();
    mark.remove();
    this.#colours.normalize();

    const area = this.#list.offsetParent.getBoundingClientRect();
    const { offsetWidth: width, offsetHeight: height } = this.#list;
    const above = word.bottom + height + 8 > innerHeight && word.top - height > 8;
    this.#list.style.left = `${Math.max(0, Math.min(word.left - area.left - 13, area.width - width))}px`;
    this.#list.style.top = `${(above ? word.top - height - 4 : word.bottom + 4) - area.top}px`;
  }

  #accept(index) {
    const { insert, keyword } = this.#items[index];
    const { value, selectionStart } = this.#editor;
    const rest = value.slice(selectionStart);
    // Do not repeat a bracket or a space that is already there.
    let [text, after] = insert.split("|");
    if (after && rest.startsWith("(")) [text, after] = [text.slice(0, -1)];
    if (keyword && rest.startsWith(" ")) text = text.trimEnd();
    this.#accepting = true;
    replaceText(this.#editor, this.#start, selectionStart, text + (after ?? ""));
    this.#accepting = false;
    if (after) this.#editor.selectionStart = this.#editor.selectionEnd -= after.length;
    if (keyword) this.update(); // after FROM, go on with the tables
    else this.close();
  }

  #key(event) {
    if (event.key === " " && event.ctrlKey) {
      event.preventDefault();
      this.update(true);
      return;
    }
    if (this.#items.length === 0 || event.ctrlKey || event.metaKey || event.altKey) return;
    const step = { ArrowDown: 1, ArrowUp: -1 }[event.key];
    if (step && !this.#touch.matches) {
      this.#select(this.#selected + step);
      this.#moved = true;
    } else if ((event.key === "Tab" && !event.shiftKey) || (event.key === "Enter" && this.#moved)) {
      this.#accept(this.#selected);
    } else if (event.key === "Escape") {
      this.close();
    } else {
      if (/^(Arrow|Home|End|Page)/.test(event.key)) this.close();
      return;
    }
    event.preventDefault();
  }
}
