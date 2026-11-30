// Leaderboard page: bureau agent standings.
// Only admin sessions can see the Admin Sandbox nav link.
import { isAdmin } from "../../shared/auth.js";
import { isBackendOnline, API_BASE } from "../../shared/api.js";
import { demoLeaderboard } from "../../shared/demo-data.js";

const leaderboardEl = document.getElementById("leaderboard");
const podiumEl = document.getElementById("podium");
const lastUpdated = document.getElementById("last-updated");
const statCount = document.getElementById("stat-count");
const statTop = document.getElementById("stat-top");
const modeNote = document.getElementById("mode-note");

function escapeHtml(value) {
  const div = document.createElement("div");
  div.textContent = String(value ?? "");
  return div.innerHTML;
}

function renderPodium(boards) {
  if (!boards.length) {
    podiumEl.innerHTML = `<p class="empty">No agents on the leaderboard yet.</p>`;
    return;
  }

  const top = boards.slice(0, 3);
  const medals = ["gold", "silver", "bronze"];
  podiumEl.innerHTML = top
    .map((agent, idx) => {
      const rank = idx + 1;
      const medal = medals[idx];
      return `
        <div class="podium-item podium-item--${medal}">
          <span class="podium-rank">${rank}</span>
          <div class="podium-avatar">
            <span class="material-symbols-outlined icon-24">${medal === "gold" ? "emoji_events" : medal === "silver" ? "star" : "auto_awesome"}</span>
          </div>
          <div class="podium-identity">
            <span class="podium-name">${escapeHtml(agent.name)}</span>
            <span class="podium-title">${escapeHtml(agent.title)}</span>
          </div>
          <div class="podium-score">
            <span class="podium-points">${agent.score.toLocaleString()}</span>
            <span class="podium-points-label">PTS</span>
          </div>
        </div>
      `;
    })
    .join("");
}

function renderLeaderboard(boards) {
  if (!boards.length) {
    leaderboardEl.innerHTML = `<p class="table-empty">No agents ranked yet.</p>`;
    lastUpdated.textContent = "Last Verified: —";
    return;
  }

  const rows = boards.map((agent, idx) => {
    const rank = idx + 1;
    const rankClass = rank === 1 ? "is-active" : rank === 2 ? "" : rank === 3 ? "is-solved" : "";
    return `
      <div class="leaderboard-row">
        <span class="cell-rank ${rankClass}">${rank}</span>
        <span class="cell-avatar">
          <span class="material-symbols-outlined icon-18">${rank === 1 ? "emoji_events" : rank === 2 ? "star" : rank === 3 ? "auto_awesome" : "person"}</span>
        </span>
        <span class="cell-name">${escapeHtml(agent.name)}</span>
        <span class="cell-title">${escapeHtml(agent.title)}</span>
        <span class="cell-score">${agent.score.toLocaleString()}</span>
        <span class="cell-cases">${agent.cases} cases</span>
        <span class="cell-hints">${agent.hints} hints</span>
        <span class="cell-clearance">${escapeHtml(agent.clearance)}</span>
      </div>
    `;
  });

  leaderboardEl.innerHTML = rows.join("");
  lastUpdated.textContent = `Last Verified: ${new Date().toLocaleTimeString()}`;
}

function updateHero(boards) {
  statCount.textContent = String(boards.length);
  statTop.textContent = boards.length ? `${boards[0].score.toLocaleString()} PTS` : "—";
}

async function initConnection() {
  try {
    const online = await isBackendOnline();
    modeNote.dataset.mode = online ? "online" : "demo";
    modeNote.textContent = online ? "Live backend data · bureau standings" : "Demo data · bureau standings";
    return online;
  } catch (error) {
    modeNote.dataset.mode = "demo";
    modeNote.textContent = "Demo data · bureau standings";
    return false;
  }
}

async function init() {
  const online = await initConnection();

  let boards = demoLeaderboard;
  if (online) {
    try {
      const response = await fetch(new URL("api/leaderboard", API_BASE));
      if (response.ok) {
        const data = await response.json();
        boards = data.leaders ?? boards;
      }
    } catch (error) {
      // fall back to demo data.
    }
  }

  renderPodium(boards);
  renderLeaderboard(boards);
  updateHero(boards);

  // Gate the Admin Sandbox nav link.
  const adminLink = document.querySelector('nav a[href="../admin/admin.html"][data-admin-only]');
  if (adminLink) {
    const admin = await isAdmin();
    adminLink.hidden = !admin;
  }
}

init();
