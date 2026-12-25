import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";

const filters = document.getElementById("filters");
const status = document.getElementById("status");
const retry = document.getElementById("retry");
const list = document.getElementById("cases");
const template = document.getElementById("case-card");

let cases = [];

function card(item) {
  const node = template.content.cloneNode(true);
  node.querySelector("a").href = pageUrl("case-detail", { case: item.slug });
  node.querySelector(".case-difficulty").textContent = item.difficulty;
  node.querySelector(".case-number").textContent = item.number;
  node.querySelector(".case-title").textContent = item.title;
  node.querySelector(".case-summary").textContent = item.summary;
  node.querySelector(".case-facts").textContent = `${item.points} points, ${item.tableCount} tables`;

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
      (difficulty === "all" || item.difficulty === difficulty) &&
      !(filters.hideSolved.checked && item.progress === "solved") &&
      nameMatches(item.title, filters.caseName.value) &&
      numberMatches(item.number, filters.caseNumber.value),
  );
}

function render() {
  const visible = visibleCases();
  const searching = filters.caseName.value.trim() !== "" || filters.caseNumber.value.trim() !== "";
  list.replaceChildren(...visible.map(card));
  document.getElementById("open").disabled = visible.length !== 1;
  status.hidden = visible.length > 0 && !searching;
  if (cases.length === 0) status.textContent = "No cases have been published yet.";
  else if (visible.length === 0) status.textContent = "No case matches your search and filters.";
  else if (visible.length === 1) status.textContent = "1 case found.";
  else status.textContent = `${visible.length} cases found.`;
}

async function load() {
  retry.hidden = true;
  status.hidden = false;
  status.textContent = "Loading cases…";
  try {
    const data = await api.get("cases/list.php");
    showAccount(data.user);
    cases = data.cases;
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
