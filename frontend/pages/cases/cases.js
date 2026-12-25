import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";

const filters = document.getElementById("filters");
const status = document.getElementById("status");
const retry = document.getElementById("retry");
const list = document.getElementById("cases");
const template = document.getElementById("case-card");
const chapterTemplate = document.getElementById("chapter");
const fieldTemplate = document.getElementById("field");
const tutorial = document.getElementById("tutorial");
const fieldList = document.getElementById("fields");
// cases.html shows the fields; cases.html?field=crime shows the cases of one.
const chosen = new URLSearchParams(location.search).get("field");

let cases = [];
let fields = [];
let chapters = [];
/** Lists the player opened or closed by hand, so coming back shows the same page: {key: open}. */
const choices = recallChoices();

function recallChoices() {
  try {
    return JSON.parse(sessionStorage.getItem("sqldg.lists")) ?? {};
  } catch {
    return {};
  }
}

function rememberChoice(key, open) {
  choices[key] = open;
  try {
    sessionStorage.setItem("sqldg.lists", JSON.stringify(choices));
  } catch {
    // Storage is blocked: the page works without it.
  }
}

function levelOf(item) {
  return item.chapter === "tutorial" ? "tutorial" : item.difficulty;
}

function card(item) {
  const node = template.content.cloneNode(true);
  node.querySelector("a").href = pageUrl("case-detail", { case: item.slug });
  node.querySelector(".case-difficulty").textContent = levelOf(item);
  node.querySelector(".case-number").textContent = item.number;
  node.querySelector(".case-title").textContent = item.title;
  node.querySelector(".case-setting").textContent = item.setting;
  node.querySelector(".case-summary").textContent = item.summary;
  node.querySelector(".case-facts").textContent = `${item.points} points, ${item.tableCount} ${item.tableCount === 1 ? "table" : "tables"}`;

  const progress = node.querySelector(".case-progress");
  if (item.progress === "solved") {
    progress.textContent = `Solved, ${item.score}`;
    progress.classList.add("solved");
  } else if (item.progress === "open") {
    progress.textContent = "In progress";
  }
  return node;
}

/** Lower case and without accents, so "marlowe" and "Marlowé" are equal. */
function plain(text) {
  return text.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase();
}

/** Every typed word must be in the title, in any order. */
function nameMatches(title, typed) {
  const words = plain(typed).split(/\s+/).filter(Boolean);
  return words.every((word) => plain(title).includes(word));
}

/** "3", "03", "003" and "No. 3" find case 003; "00" finds 001 to 009. */
function numberMatches(number, typed) {
  if (typed.trim() === "") return true;
  const digits = typed.replace(/\D/g, "");
  return digits !== "" && (Number(number) === Number(digits) || number.startsWith(digits));
}

function visibleCases() {
  const difficulty = filters.difficulty.value;
  return cases.filter(
    (item) =>
      (chosen === null || item.field === chosen) &&
      (difficulty === "all" || levelOf(item) === difficulty) &&
      !(filters.hideSolved.checked && item.progress === "solved") &&
      nameMatches(item.title, filters.caseName.value) &&
      numberMatches(item.number, filters.caseNumber.value),
  );
}

/** Points of the tutorial are worth showing: together they open multiplayer. */
function progressText(key, all) {
  const solved = all.filter((item) => item.progress === "solved");
  const text = `${solved.length} of ${all.length} solved`;
  if (key !== "tutorial") return text;
  const sum = (items, field) => items.reduce((total, item) => total + item[field], 0).toLocaleString("en");
  return `${text}, ${sum(solved, "score")} of ${sum(all, "points")} points`;
}

function fieldTile(field) {
  const node = fieldTemplate.content.cloneNode(true);
  const tile = node.querySelector("a");
  tile.href = pageUrl("cases", { field: field.key });
  tile.dataset.chapter = field.key;
  node.querySelector("h2").textContent = field.title;
  node.querySelector(".field-about").textContent = field.about;
  node.querySelector(".chapter-progress").textContent = progressText(field.key, cases.filter((item) => item.field === field.key));
  return node;
}

/** A list of cases that opens and closes. It starts open or closed, until the player clicks on it. */
function box({ key, title, about }, items, all, open, name = key) {
  const node = chapterTemplate.content.cloneNode(true);
  const details = node.querySelector("details");
  details.dataset.chapter = key;
  details.open = choices[name] ?? open;
  // The click comes before the list opens or closes.
  node.querySelector("summary").addEventListener("click", () => rememberChoice(name, !details.open));
  node.querySelector("h2").textContent = title;
  node.querySelector(".chapter-about").textContent = about;
  node.querySelector(".chapter-progress").textContent = progressText(key, all);
  node.querySelector("ul").replaceChildren(...items.map(card));
  return node;
}

/** The tutorial stands above the fields: open while there is something to learn, closed once it is solved. */
function tutorialBox(visible) {
  const inside = (item) => item.field === "tutorial";
  const items = visible.filter(inside);
  if (items.length === 0) return [];
  const all = cases.filter(inside);
  const finished = all.every((item) => item.progress === "solved");
  const field = fields.find(({ key }) => key === "tutorial");
  return [box(field, items, all, !finished, finished ? "tutorial-solved" : "tutorial")];
}

/** The cases of one field: a plain list, or chapters where the field has them. */
function fieldCases(visible, filtering) {
  const mine = chapters.filter((chapter) => chapter.field === chosen);
  if (mine.length < 2) {
    const grid = document.createElement("ul");
    grid.className = "case-grid";
    grid.replaceChildren(...visible.map(card));
    return [grid];
  }
  // Start with the chapter the player is working on: the first one that is not finished.
  const current = cases.find((item) => item.field === chosen && item.progress !== "solved")?.chapter ?? mine[0].key;
  return mine
    .filter((chapter) => visible.some((item) => item.chapter === chapter.key))
    .map((chapter) => {
      const inside = (item) => item.chapter === chapter.key;
      const [open, name] = filtering ? [true, `found-${chapter.key}`] : [chapter.key === current, chapter.key];
      return box(chapter, visible.filter(inside), cases.filter(inside), open, name);
    });
}

function render() {
  const visible = visibleCases();
  const searching = filters.caseName.value.trim() !== "" || filters.caseNumber.value.trim() !== "";
  const filtering = searching || filters.difficulty.value !== "all";
  const tiles = chosen === null && !filtering;
  fieldList.hidden = !tiles;
  tutorial.replaceChildren(...(tiles ? tutorialBox(visible) : []));
  if (tiles) {
    const withCases = (field) => field.key !== "tutorial" && visible.some((item) => item.field === field.key);
    fieldList.replaceChildren(...fields.filter(withCases).map(fieldTile));
    list.replaceChildren();
  } else if (chosen !== null) {
    list.replaceChildren(...fieldCases(visible, filtering));
  } else {
    list.replaceChildren(
      ...fields
        .filter((field) => visible.some((item) => item.field === field.key))
        .map((field) => {
          const inside = (item) => item.field === field.key;
          return box(field, visible.filter(inside), cases.filter(inside), true, `found-${field.key}`);
        }),
    );
  }
  document.getElementById("open").disabled = visible.length !== 1;
  status.hidden = visible.length > 0 && !filtering;
  if (cases.length === 0) status.textContent = "No cases have been published yet.";
  else if (visible.length === 0) status.textContent = "No case matches your search and filters.";
  else if (visible.length === 1) status.textContent = "1 case found.";
  else status.textContent = `${visible.length} cases found.`;
}

/** The heading of a field's own page. */
function showField() {
  const field = fields.find((item) => item.key === chosen);
  document.getElementById("back").hidden = false;
  document.getElementById("title").textContent = field?.title ?? "Unknown field";
  document.getElementById("about").textContent = field?.about ?? "This field does not exist.";
  document.getElementById("about").hidden = false;
  document.title = `${field?.title ?? "Single player"} - SQL Detective`;
}

async function load() {
  retry.hidden = true;
  status.hidden = false;
  status.textContent = "Loading cases…";
  try {
    const data = await api.get("cases/list.php");
    showAccount(data.user);
    // Cases an administrator adds without a chapter get a place of their own at the end.
    const other = { key: "other", field: "other", title: "More cases", about: "Not sorted into a field yet" };
    fields = [...data.fields, other];
    chapters = [...data.chapters, other];
    const fieldOf = Object.fromEntries(chapters.map(({ key, field }) => [key, field]));
    cases = data.cases.map((item) => {
      const chapter = item.chapter in fieldOf ? item.chapter : "other";
      return { ...item, chapter, field: fieldOf[chapter] };
    });
    if (chosen !== null) showField();
    render();
  } catch (error) {
    showAccount(null);
    status.textContent = `The cases could not be loaded. ${error.message}`;
    retry.hidden = false;
  }
}

filters.addEventListener("input", render);
// Enter or the button opens the case directly. The button is off, and with it
// Enter, unless exactly one case is left.
filters.addEventListener("submit", (event) => {
  event.preventDefault();
  const visible = visibleCases();
  if (visible.length === 1) location.href = pageUrl("case-detail", { case: visible[0].slug });
});
retry.addEventListener("click", load);
// Coming back with the browser's Back button should show fresh progress.
window.addEventListener("pageshow", (event) => event.persisted && load());
load();
