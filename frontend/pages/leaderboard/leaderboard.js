import { api } from "../../shared/api.js";
import { showAccount } from "../../shared/session.js";

const $ = (id) => document.getElementById(id);
const rows = $("rows");

const MODES = {
  solo: {
    rule: "Ranked by score. Ties go to fewer wrong answers.",
    guest: "Guests are not ranked. Create an account to join with the score you have now.",
    empty: "Nobody has solved a case yet. The first place is free.",
    titles: ["Cases solved", "Score"],
    values: (entry) => [entry.solvedCount, entry.score],
  },
  versus: {
    rule: "Ranked by rating. Everyone starts at 1,000, and beating a stronger detective earns more.",
    guest: "Guests cannot play multiplayer. Create an account to join.",
    empty: "Nobody has finished a ranked match yet. The first place is free.",
    titles: ["Won", "Rating"],
    values: (entry) => [`${entry.wins} of ${entry.played}`, entry.rating],
  },
};

let data = null;
let mode = location.hash === "#multiplayer" ? "versus" : "solo";

function addRow(entry, isMe) {
  const row = rows.insertRow();
  row.classList.toggle("me", isMe);
  row.classList.toggle("first-places", entry.rank <= 3);
  row.insertCell().textContent = entry.rank;
  row.insertCell().textContent = isMe ? `${entry.username} (you)` : entry.username;
  for (const value of MODES[mode].values(entry)) {
    const cell = row.insertCell();
    cell.className = "number";
    cell.textContent = value.toLocaleString("en");
  }
}

function render() {
  for (const button of document.querySelectorAll(".modes button")) {
    button.setAttribute("aria-pressed", String(button.dataset.mode === mode));
  }
  if (!data) return;
  const { rule, guest, empty, titles } = MODES[mode];
  const { entries, me } = mode === "solo" ? data : data.versus;
  $("standing").textContent = data.user?.role === "guest" ? guest : rule;
  [$("count-title").textContent, $("value-title").textContent] = titles;

  rows.replaceChildren();
  for (const entry of entries) addRow(entry, entry.rank === me?.rank);
  // Below the top 50, the player's own row is added at the end.
  if (me && me.rank > entries.length) {
    const gap = rows.insertRow();
    gap.className = "gap";
    const cell = gap.insertCell();
    cell.colSpan = 4;
    cell.textContent = "…";
    addRow(me, true);
  }
  $("ranking").hidden = entries.length === 0;
  $("status").hidden = entries.length > 0;
  $("status").textContent = empty;
}

async function load() {
  $("retry").hidden = true;
  $("status").hidden = false;
  $("status").textContent = "Loading the leaderboard…";
  try {
    data = await api.get("leaderboard.php");
    showAccount(data.user);
    render();
  } catch (error) {
    showAccount(null);
    $("status").textContent = `The leaderboard could not be loaded. ${error.message}`;
    $("retry").hidden = false;
  }
}

for (const button of document.querySelectorAll(".modes button")) {
  button.addEventListener("click", () => {
    mode = button.dataset.mode;
    history.replaceState(null, "", mode === "versus" ? "#multiplayer" : location.pathname);
    render();
  });
}
$("retry").addEventListener("click", load);
render();
load();
