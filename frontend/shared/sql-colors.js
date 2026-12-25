// Colours SQL text the way a code editor does. The colours are in the CSS of
// the pages that use it: --sql-keyword, --sql-function and so on.

export const KEYWORDS = new Set(
  `ABORT ALL ALTER AND AS ASC BEGIN BETWEEN BY CASE CAST CHECK COLLATE COMMIT CREATE CROSS CURRENT_DATE
   CURRENT_TIME CURRENT_TIMESTAMP DEFAULT DELETE DESC DISTINCT DROP ELSE END ESCAPE EXCEPT EXISTS EXPLAIN
   FILTER FIRST FOLLOWING FOREIGN FROM FULL GLOB GROUP HAVING IF IN INDEX INNER INSERT INTERSECT INTO IS
   ISNULL JOIN KEY LAST LEFT LIKE LIMIT MATCH NATURAL NOT NOTNULL NULL NULLS OFFSET ON OR ORDER OUTER OVER
   PARTITION PRECEDING PRIMARY RANGE RECURSIVE REFERENCES REGEXP REPLACE RIGHT ROLLBACK ROW ROWS SELECT SET
   TABLE THEN TRIGGER UNBOUNDED UNION UNIQUE UPDATE USING VALUES VIEW WHEN WHERE WINDOW WITH`.split(/\s+/),
);

// In this order: comment, text, "name", number, word. An unfinished comment or
// text runs to the end, as it does for the database.
const TOKEN =
  /(--.*|\/\*[^]*?(?:\*\/|$))|('(?:[^']|'')*(?:'|$))|("(?:[^"]|"")*(?:"|$)|`[^`]*(?:`|$)|\[[^\]]*(?:\]|$))|(\b(?:0x[\da-f]+|\d+(?:\.\d+)?(?:e[+-]?\d+)?)\b)|([\p{L}_][\p{L}\p{N}_$]*)/giu;

function wordKind(word, rest) {
  const called = /^\s*\(/.test(rest);
  if (called && word.toUpperCase() === "REPLACE") return "function";
  if (KEYWORDS.has(word.toUpperCase())) return "keyword";
  return called ? "function" : null;
}

/** The parts of `sql` that mean something: { kind, text, start, end }. */
export function sqlTokens(sql) {
  return Array.from(sql.matchAll(TOKEN), (match) => {
    const [text, comment, string, name, number] = match;
    const kind = comment ? "comment" : string ? "string" : name ? "name" : number ? "number" : "word";
    return { kind, text, start: match.index, end: match.index + text.length };
  });
}

/** Show `sql` inside `node`, in colour. Only text is added, never HTML. */
export function colourSql(node, sql) {
  const parts = [];
  let shown = 0;
  for (const { kind, text, start, end } of sqlTokens(sql)) {
    const colour = kind === "word" ? wordKind(text, sql.slice(end, end + 20)) : kind;
    if (!colour || colour === "name") continue;
    const span = document.createElement("span");
    span.className = `sql-${colour}`;
    span.textContent = text;
    parts.push(sql.slice(shown, start), span);
    shown = end;
  }
  node.replaceChildren(...parts, sql.slice(shown));
}
