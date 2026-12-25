import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";
import { SqlEngine } from "../../workers/sql-engine.js";

const $ = (id) => document.getElementById(id);
const form = $("form");
const FIELDS = [
  "title", "chapter", "setting", "summary", "story", "question", "historyNote", "hints", "mode", "file",
  "difficulty", "answerType", "answers", "starterQuery", "solutionQuery",
];

let editing = null; // the case in the form, or null for a new one

function plural(count, word) {
  return `${count} ${word}${count === 1 ? "" : "s"}`;
}

function notify(message, problem = false) {
  $("notice").textContent = message;
  $("notice").classList.toggle("problem", problem);
  $("notice").hidden = message === "";
}

/* ---------- List ---------- */

function action(label, title, run) {
  const button = document.createElement("button");
  button.type = "button";
  button.textContent = label;
  button.setAttribute("aria-label", `${label}: ${title}`);
  button.addEventListener("click", async () => {
    button.disabled = true;
    notify("");
    try {
      await run();
    } catch (error) {
      notify(error.message, true);
    }
    button.disabled = false;
  });
  return button;
}

function changeStatus(item, status, message) {
  return async () => {
    await api.post("admin/case-status.php", { id: item.id, status });
    await loadList();
    notify(message);
  };
}

function actionsFor(item) {
  const { title, status } = item;
  const actions = [action("Edit", title, () => openForm(item.id))];
  if (status === "draft") {
    actions.push(
      item.verified
        ? action("Publish", title, changeStatus(item, "published", `"${title}" is published.`))
        : action("Test", title, async () => {
            const { case: full } = await api.get(`admin/cases.php?id=${item.id}`);
            const problem = await testSolution(full);
            await loadList();
            notify(problem ?? `The solution of "${title}" works. You can publish it.`, problem !== null);
          }),
    );
  }
  if (status === "published") actions.push(action("Unpublish", title, changeStatus(item, "draft", `"${title}" is a draft again.`)));
  if (status === "archived") actions.push(action("Restore", title, changeStatus(item, "draft", `"${title}" is a draft again.`)));
  if (item.opened > 0 && status !== "archived") {
    actions.push(action("Archive", title, changeStatus(item, "archived", `"${title}" is archived. Scores are kept.`)));
  }
  if (item.opened === 0) {
    actions.push(
      action("Delete", title, async () => {
        if (!confirm(`Delete "${title}" and its database file? This cannot be undone.`)) return;
        await api.post("admin/case-delete.php", { id: item.id });
        await loadList();
        notify(`"${title}" was deleted.`);
      }),
    );
  }
  return actions;
}

function listRow(item) {
  const row = document.createElement("tr");
  const name = row.insertCell();
  const title = document.createElement("span");
  title.className = "title";
  title.textContent = item.title;
  const details = document.createElement("span");
  details.className = "details";
  details.textContent = `${item.number}, ${item.difficulty}, ${item.mode === "versus" ? "multiplayer" : "single player"}`;
  name.append(title, details);

  const status = row.insertCell();
  status.className = `status ${item.status}`;
  status.textContent = { published: "Published", archived: "Archived", draft: item.verified ? "Draft, tested" : "Draft, not tested" }[item.status];

  for (const value of [item.opened, item.solved, item.averageHints ?? "-"]) {
    const cell = row.insertCell();
    cell.className = "number";
    cell.textContent = value;
  }
  const actions = document.createElement("div");
  actions.className = "actions";
  actions.append(...actionsFor(item));
  row.insertCell().append(actions);
  return row;
}

async function loadList() {
  const [{ user, chapters, cases }, stats] = await Promise.all([api.get("admin/cases.php"), api.get("admin/stats.php")]);
  showAccount(user);
  $("chapter").replaceChildren(new Option("None", ""), ...chapters.map(({ key, title }) => new Option(title, key)));
  $("rows").replaceChildren(...cases.map(listRow));
  $("empty").hidden = cases.length > 0;
  for (const key of ["players", "guests", "opened", "solved", "matches"]) $(key).textContent = stats[key].toLocaleString("en");
  $("figures").hidden = false;
  $("intro").hidden = true;
}

function showView(name) {
  $("list-view").hidden = name !== "list";
  $("form-view").hidden = name !== "form";
}

/* ---------- Form ---------- */

function showErrors(fields = {}) {
  for (const name of FIELDS) {
    const message = fields[name] ?? "";
    $(`${name}-error`).textContent = message;
    $(name).setAttribute("aria-invalid", String(message !== ""));
  }
  const first = FIELDS.find((name) => fields[name]);
  if (first) $(first).focus();
}

async function openForm(id) {
  editing = id === null ? null : (await api.get(`admin/cases.php?id=${id}`)).case;
  form.reset();
  showErrors();
  $("form-error").textContent = "";
  if (editing) {
    for (const name of FIELDS) {
      if (name === "file") continue;
      const value = editing[name];
      $(name).value = Array.isArray(value) ? value.join("\n") : value;
    }
  }
  const locked = editing !== null && editing.status !== "draft";
  for (const input of form.querySelectorAll("[data-rule]")) input.disabled = locked;
  $("locked-note").hidden = !locked;
  $("save").textContent = locked ? "Save" : "Save and test";
  $("form-title").textContent = editing ? `Edit "${editing.title}"` : "New case";
  $("file-help").textContent = editing ? "Leave empty to keep the current file. 5 MB at most." : "5 MB at most.";
  showView("form");
  $("form-title").focus();
}

function lines(name) {
  return $(name).value.split("\n").map((line) => line.trim()).filter(Boolean);
}

/** Run the solution like a player would. Returns a problem, or null when it works. */
async function testSolution({ id, slug, solutionQuery }) {
  const engine = new SqlEngine();
  let result;
  try {
    await engine.open(await api.bytes(`cases/file.php?slug=${encodeURIComponent(slug)}`));
    result = await engine.run(solutionQuery);
  } catch (error) {
    return `The solution query failed: ${error.message}`;
  } finally {
    engine.close();
  }
  const { columns, rows } = result;
  if (rows.length !== 1 || columns.length !== 1 || rows[0][0] === null) {
    return `The solution query must return exactly one value. This one returned ${plural(rows.length, "row")} and ${plural(columns.length, "column")}.`;
  }
  const { verified } = await api.post("admin/case-verify.php", { id, value: String(rows[0][0]) });
  return verified ? null : `The solution query returned "${rows[0][0]}", which is not an accepted answer.`;
}

async function save(event) {
  event.preventDefault();
  const button = $("save");
  const label = button.textContent;
  button.disabled = true;
  button.textContent = "Saving…";
  $("form-error").textContent = "";
  showErrors();

  const definition = { hints: lines("hints"), answers: lines("answers") };
  for (const name of FIELDS) {
    if (!["file", "hints", "answers"].includes(name)) definition[name] = $(name).value;
  }
  if (editing) definition.id = editing.id;
  const body = new FormData();
  body.append("definition", JSON.stringify(definition));
  if ($("file").files.length > 0) body.append("file", $("file").files[0]);

  try {
    const { case: saved } = await api.upload("admin/case-save.php", body);
    // The case exists now: saving again must edit it, not create another one.
    editing = { ...saved };
    let message = "Saved.";
    if (saved.status === "draft") {
      button.textContent = "Testing…";
      const problem = saved.verified ? null : await testSolution({ ...saved, solutionQuery: definition.solutionQuery });
      if (problem !== null) {
        await openForm(saved.id);
        $("form-error").textContent = "The draft is saved, but it cannot be published yet.";
        showErrors({ solutionQuery: problem });
        return;
      }
      message = "Saved, and the solution works. You can publish the case now.";
    }
    await loadList();
    showView("list");
    notify(message);
  } catch (error) {
    $("form-error").textContent = error.message;
    showErrors(error.fields);
  } finally {
    button.disabled = false;
    if (["Saving…", "Testing…"].includes(button.textContent)) button.textContent = label;
  }
}

/* ---------- Start ---------- */

async function start() {
  $("retry").hidden = true;
  $("intro").textContent = "Loading…";
  try {
    await loadList();
    showView("list");
  } catch (error) {
    showAccount(null);
    if (error.status === 403) {
      $("intro").textContent = "This page is for administrators.";
      $("sign-in").href = pageUrl("login", { next: location.pathname });
      $("sign-in").hidden = false;
    } else {
      $("intro").textContent = `The cases could not be loaded. ${error.message}`;
      $("retry").hidden = false;
    }
  }
}

form.addEventListener("submit", save);
$("new-case").addEventListener("click", () => {
  notify("");
  openForm(null);
});
$("cancel").addEventListener("click", async () => {
  showView("list");
  try {
    await loadList();
  } catch (error) {
    notify(error.message, true);
  }
});
$("retry").addEventListener("click", start);
start();
