// Runs SQLite (sql.js) away from the page, so a slow query never freezes it.
// Messages in:  { id, type: "open", bytes } | { id, type: "run", sql }
// Messages out: { id, result } | { id, error }

importScripts("../vendor/sql-wasm.js");

const ROW_LIMIT = 500;
const CELL_LIMIT = 2000;

const engine = initSqlJs({ locateFile: (file) => `../vendor/${file}` });
let db = null;

function quote(name) {
  return `"${name.replaceAll('"', '""')}"`;
}

function rowsOf(sql) {
  return db.exec(sql)[0]?.values ?? [];
}

function readTables() {
  const names = rowsOf(
    "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite\\_%' ESCAPE '\\' ORDER BY rowid",
  );
  return names.map(([name]) => {
    const references = new Map(
      rowsOf(`PRAGMA foreign_key_list(${quote(name)})`).map((row) => [row[3], `${row[2]}.${row[4] ?? "id"}`]),
    );
    return {
      name,
      rowCount: rowsOf(`SELECT COUNT(*) FROM ${quote(name)}`)[0][0],
      columns: rowsOf(`PRAGMA table_info(${quote(name)})`).map((row) => ({
        name: row[1],
        type: row[2],
        primaryKey: row[5] > 0,
        references: references.get(row[1]) ?? null,
      })),
    };
  });
}

function displayValue(value) {
  if (value instanceof Uint8Array) return `[${value.length} bytes]`;
  if (typeof value === "string" && value.length > CELL_LIMIT) return `${value.slice(0, CELL_LIMIT)}…`;
  return value;
}

/** Runs every statement and returns the rows of the last one that has any columns. */
function run(sql) {
  let result = { columns: [], rows: [], truncated: false };
  for (const statement of db.iterateStatements(sql)) {
    const columns = statement.getColumnNames();
    const rows = [];
    let truncated = false;
    while (statement.step()) {
      if (rows.length === ROW_LIMIT) {
        truncated = true;
        break;
      }
      rows.push(statement.get().map(displayValue));
    }
    if (columns.length > 0) result = { columns, rows, truncated };
  }
  return result;
}

self.onmessage = async ({ data }) => {
  try {
    const SQL = await engine;
    let result;
    if (data.type === "open") {
      db?.close();
      db = new SQL.Database(data.bytes);
      result = readTables();
    } else {
      result = run(data.sql);
    }
    postMessage({ id: data.id, result });
  } catch (error) {
    postMessage({ id: data.id, error: error.message ?? String(error) });
  }
};
