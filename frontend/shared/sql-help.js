// Explains SQLite's short error messages in plain words. Returns null when
// there is nothing useful to add.

import { KEYWORDS, sqlTokens } from "./sql-colors.js";

const CLAUSES = ["SELECT", "FROM", "WHERE", "GROUP BY", "HAVING", "ORDER BY", "LIMIT"];
// Words worth recognizing when they are misspelt.
const COMMON = ["SELECT", "FROM", "WHERE", "GROUP", "ORDER", "HAVING", "LIMIT", "DISTINCT", "BETWEEN", "LIKE", "JOIN", "LEFT", "DESC",
  "COUNT", "ROUND", "LENGTH", "SUBSTR", "UPPER", "LOWER", "COALESCE"];

/** How many letters to add, drop, change or swap to turn a into b. */
function distance(a, b) {
  const row = (first) => [first, ...Array(b.length).fill(0)];
  let [before, last, now] = [row(0), row(0).map((_, i) => i), row(1)];
  for (let i = 1; i <= a.length; i++) {
    now = row(i);
    for (let j = 1; j <= b.length; j++) {
      const change = a[i - 1] === b[j - 1] ? 0 : 1;
      now[j] = Math.min(last[j] + 1, now[j - 1] + 1, last[j - 1] + change);
      if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) now[j] = Math.min(now[j], before[j - 2] + 1);
    }
    [before, last] = [last, now];
  }
  return last[b.length];
}

/** The name most like `typed`, if it is close enough to be a slip. */
function nearest(typed, names) {
  const word = typed.toLowerCase();
  const allowed = word.length < 4 ? 1 : 2;
  const [best] = [...new Set(names)]
    .map((name) => {
      const other = name.toLowerCase();
      const partOf = word.length >= 4 && (other.includes(word) || (other.length >= 4 && word.includes(other)));
      return { name, off: partOf ? 1 : distance(word, other) };
    })
    .filter(({ off }) => off <= allowed)
    .sort((a, b) => a.off - b.off);
  return best?.name ?? null;
}

/** Words and signs of the query with their depth in brackets; no comments. */
function parts(sql) {
  const list = [];
  let depth = 0;
  let shown = 0;
  const signs = (text) => {
    for (const sign of text.replace(/\s+/g, "")) {
      if (sign === ")") depth -= 1;
      list.push({ kind: "sign", text: sign, depth });
      if (sign === "(") depth += 1;
    }
  };
  for (const { kind, text, start, end } of sqlTokens(sql)) {
    signs(sql.slice(shown, start));
    if (kind !== "comment") list.push({ kind, text, depth });
    shown = end;
  }
  signs(sql.slice(shown));
  return list;
}

/** "WHERE has to come before ORDER BY", when the main query has them the other way round. */
function wrongOrder(words) {
  let latest = -1;
  for (const [index, { kind, text, depth }] of words.entries()) {
    if (kind !== "word" || depth !== 0) continue;
    const word = text.toUpperCase();
    if (["UNION", "EXCEPT", "INTERSECT"].includes(word)) latest = -1;
    const by = words[index + 1]?.text.toUpperCase() === "BY";
    const clause = CLAUSES.indexOf(by ? `${word} BY` : word);
    if (clause === -1) continue;
    if (clause < latest) return `${CLAUSES[clause]} has to come before ${CLAUSES[latest]}. The order is always: ${CLAUSES.join(", ")}.`;
    latest = clause;
  }
  return null;
}

function explainSyntax(near, sql, tables) {
  const words = parts(sql);
  const order = wrongOrder(words);
  if (order) return order;

  const alone = words.find(({ kind, text }, index) => kind === "word" && /^(GROUP|ORDER)$/i.test(text) && !/^BY$/i.test(words[index + 1]?.text ?? ""));
  if (alone) return `Write ${alone.text.toUpperCase()} BY, with both words.`;

  const names = new Set(tables.flatMap((table) => [table.name, ...table.columns.map((column) => column.name)]).map((name) => name.toLowerCase()));
  const at = words.findIndex(({ text }) => text.toLowerCase() === near.toLowerCase());
  // The misspelt word is where SQLite stopped, or just before it.
  for (const part of [words[at], words[at - 1]]) {
    if (part?.kind !== "word" || KEYWORDS.has(part.text.toUpperCase()) || names.has(part.text.toLowerCase())) continue;
    const keyword = nearest(part.text, COMMON);
    if (keyword) return `Did you mean ${keyword} instead of ${part.text}?`;
  }
  const previous = words[at - 1];
  if (previous?.text === ",") return `There is a comma too many before ${near}.`;
  if (near.toUpperCase() === "WHERE") return "A query has only one WHERE. Join conditions with AND or OR.";
  if (words[at]?.kind === "string" || words[at]?.kind === "number") {
    return `Something is missing before ${near}, such as a comma or a sign like = or <.`;
  }
  if (words[at]?.kind === "word" && names.has(near.toLowerCase())) return `Something is missing before ${near}, perhaps a comma, AND, or FROM.`;
  return `The query is not written correctly near ${near}. Check that spot and the word just before it.`;
}

/** message: from SQLite. tables: as the SQL engine lists them. */
export function explainError(message, sql, tables = []) {
  const [, near] = message.match(/^near "([^]+)": syntax error/) ?? [];
  if (near) return explainSyntax(near, sql, tables);

  if (/^incomplete input/.test(message)) {
    return wrongOrder(parts(sql)) ?? "The query ends too early. Something is missing at the end, perhaps a closing bracket.";
  }
  const [, badText] = message.match(/^unrecognized token: "([^]+)"$/) ?? [];
  if (badText) {
    return /^['"]/.test(badText) ? "A text was opened with a quote but never closed." : `SQL does not know the sign ${badText}. Texts belong between 'single quotes'.`;
  }
  const [, column] = message.match(/^no such column: (.+?)(?: - should this be .*)?$/) ?? [];
  if (column) {
    const name = column.split(".").pop();
    const used = tables.filter((table) => new RegExp(`\\b${table.name}\\b`, "i").test(sql));
    const own = nearest(name, used.flatMap((table) => table.columns.map((item) => item.name)));
    if (own && own.toLowerCase() !== name.toLowerCase()) return `Did you mean ${own}?`;
    const home = tables.find((table) => table.columns.some((item) => item.name.toLowerCase() === name.toLowerCase()));
    if (column.includes(".") && home) return `Check the short name before the dot: ${column.split(".")[0]} has no column ${name}.`;
    if (home) return `${name} is a column of the table ${home.name}, which this query does not use.`;
    return `No table of this query has a column with this name. If ${name} is a text, write it in single quotes: '${name}'.`;
  }
  const [, table] = message.match(/^no such table: (.+)$/) ?? [];
  if (table) {
    const known = nearest(table, tables.map((item) => item.name));
    return known ? `Did you mean ${known}?` : `The tables of this case are: ${tables.map((item) => item.name).join(", ")}.`;
  }
  const [, unclear] = message.match(/^ambiguous column name: (.+)$/) ?? [];
  if (unclear) return `More than one table has a column ${unclear}. Say which one you mean by writing the table in front, such as ${tables[0]?.name ?? "table"}.${unclear}.`;
  if (/^misuse of aggregate/.test(message)) {
    return "WHERE looks at single rows, before they are counted or added up. Conditions on COUNT, SUM, AVG, MIN or MAX belong in HAVING, after GROUP BY.";
  }
  const [, called] = message.match(/^no such function: (.+)$/) ?? [];
  if (called) {
    const known = nearest(called, COMMON.slice(COMMON.indexOf("COUNT")).concat("SUM", "AVG", "MIN", "MAX"));
    return known ? `Did you mean ${known}?` : null;
  }
  if (/wrong number of arguments/.test(message)) return "Check what is between the brackets of this function: it has too many or too few parts.";
  return null;
}

/** A note about a query that ran, but probably does not do what was meant. */
export function noteOnResult(sql, rowCount) {
  const code = parts(sql).map(({ kind, text }) => (kind === "string" ? "''" : text.toUpperCase())).join(" ");
  if (rowCount === 0 && /(?:=|< >|! =) NULL\b/.test(code)) return "Nothing is ever equal to NULL. Write IS NULL or IS NOT NULL.";
  return null;
}
