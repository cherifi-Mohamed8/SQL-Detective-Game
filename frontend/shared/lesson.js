// The guided steps of a tutorial case. A step is done when the player's query
// returns the same rows as the step's own query. Any correct way is accepted.

import { sqlTokens } from "./sql-colors.js";

const TRIES_BEFORE_HELP = 2;

function plain(value) {
  return typeof value === "number" ? String(Math.round(value * 1e6) / 1e6) : JSON.stringify(value);
}

function sameList(a, b) {
  return a.length === b.length && a.every((item, index) => item === b[index]);
}

/** The words of the query in capitals, without texts and comments. */
function wordsOf(sql) {
  return sqlTokens(sql)
    .filter(({ kind }) => kind === "word")
    .map(({ text }) => text.toUpperCase())
    .join(" ");
}

function listed(names) {
  return names.length < 2 ? names.join("") : `${names.slice(0, -1).join(", ")} and ${names.at(-1)}`;
}

/** Compare the player's result with the expected one. Returns { right, message }. */
export function judge(step, sql, actual, expected) {
  const wrong = (message) => ({ right: false, message });
  if (actual.columns.length === 0) return wrong("The query ran, but it shows nothing. Start with SELECT.");

  const wanted = expected.columns.map((name) => name.toLowerCase());
  const got = actual.columns.map((name) => name.toLowerCase());
  const missing = expected.columns.filter((name) => !got.includes(name.toLowerCase()));
  if (got.length !== wanted.length) {
    if (missing.length > 0 && got.length < wanted.length) return wrong(`A column is missing. The task needs ${listed(expected.columns)}.`);
    return wrong(`Show only ${wanted.length === 1 ? "this column" : "these columns"}: ${listed(expected.columns)}.`);
  }
  if (actual.rows.length !== expected.rows.length) {
    const count = (rows) => `${rows.length} ${rows.length === 1 ? "row" : "rows"}`;
    return wrong(`Your query returns ${count(actual.rows)}. The right one returns ${count(expected.rows)}. Check the conditions.`);
  }
  // The same columns in another order are fine.
  const places = missing.length === 0 && new Set(wanted).size === wanted.length ? wanted.map((name) => got.indexOf(name)) : wanted.map((_, index) => index);
  const lines = actual.rows.map((row) => places.map((place) => plain(row[place])).join());
  const expectedLines = expected.rows.map((row) => row.map(plain).join());
  if (!sameList([...lines].sort(), [...expectedLines].sort())) {
    if (missing.length > 0) return wrong(`The number of rows fits, but the columns do not. The task needs ${listed(expected.columns)}.`);
    return wrong("The number of rows fits, but some values are different. Read the task once more.");
  }
  if (step.ordered && !sameList(lines, expectedLines)) return wrong("These are the right rows, but in another order. Check your ORDER BY.");

  const words = wordsOf(sql);
  const unused = step.needs.filter((word) => !new RegExp(`\\b${word}\\b`).test(words));
  if (unused.length > 0) return wrong(`The result is right. This step is about ${listed(step.needs)}, so solve it with ${listed(unused)}.`);
  return { right: true, message: "Right." };
}

export class Lesson {
  #steps;
  #done;
  #run;
  #expected = new Map();
  #tries = 0;
  /** Index of the step on the page. steps.length is the final question. */
  current;

  /** done: how many steps are finished. run(sql): runs a query on the case. */
  constructor({ steps, done, run }) {
    this.#steps = steps;
    this.#done = done;
    this.#run = run;
    this.current = done;
  }

  get count() {
    return this.#steps.length;
  }

  get done() {
    return this.#done;
  }

  get step() {
    return this.#steps[this.current] ?? null;
  }

  get canShow() {
    return this.#tries >= TRIES_BEFORE_HELP;
  }

  goTo(index) {
    this.current = index;
    this.#tries = 0;
  }

  failed() {
    this.#tries += 1;
  }

  /** Judge a query that ran without an error. Returns { right, message, first }. */
  async check(sql, result) {
    const { step, current } = this;
    if (!this.#expected.has(current)) this.#expected.set(current, await this.#run(step.solution));
    const verdict = judge(step, sql, result, this.#expected.get(current));
    const first = verdict.right && current === this.#done;
    if (first) this.#done += 1;
    if (!verdict.right) this.failed();
    return { ...verdict, first };
  }
}
