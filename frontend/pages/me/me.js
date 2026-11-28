// Profile page: investigator dossier and cleared case files.
// Only admin sessions can see the Admin Sandbox nav link.
import { api, API_BASE, DemoModeError, isBackendOnline } from "../../shared/api.js";
import { demoProfile } from "../../shared/demo-data.js";
import { isAdmin } from "../../shared/auth.js";

const screen = document.getElementById("screen");
const profileError = document.getElementById("profile-error");
const username = document.getElementById("username");
const clearance = document.getElementById("clearance");
const statScore = document.getElementById("stat-score");
const statSolved = document.getElementById("stat-solved");
const statProgress = document.getElementById("stat-progress");
const statId = document.getElementById("stat-id");
const solvedBody = document.getElementById("solved-body");
const progressBody = document.getElementById("progress-body");
const solvedCount = document.getElementById("solved-count");
const progressCount = document.getElementById("progress-count");
const modeNote = document.getElementById("mode-note");

function setError(message) {
  profileError.textContent = message;
}

function clearError() {
  profileError.textContent = "";
}

async function initConnection() {
  try {
    const online = await isBackendOnline();
    modeNote.dataset.mode = online ? "online" : "demo";
    modeNote.textContent = online ? "Live backend data · investigator dossier" : "Demo data · investigator dossier";
    return online;
  } catch (error) {
    modeNote.dataset.mode = "demo";
    modeNote.textContent = "Demo data · investigator dossier";
    return false;
  }
}

function escapeHtml(value) {
  const div = document.createElement("div");
  div.textContent = String(value ?? "");
  return div.innerHTML;
}

function renderSolved(rows) {
  if (!rows.length) {
    solvedBody.innerHTML = `<tr><td colspan="4" class="table-empty">No cleared case files yet.</td></tr>`;
    solvedCount.textContent = "0";
    return;
  }

  solvedBody.innerHTML = rows
    .map(
      (row) => `
      <tr>
        <td><strong>${escapeHtml(row.title)}</strong></td>
        <td>${escapeHtml(row.difficulty?.toUpperCase() || "—")}</td>
        <td style="text-align: right;">${row.score?.toLocaleString() ?? "—"}</td>
        <td>
          <a class="btn btn-outline btn-small" href="../case-detail/case-detail.html?id=${encodeURIComponent(row.id)}">
            <span class="material-symbols-outlined icon-14">open_in_new</span>
            Review
          </a>
        </td>
      </tr>
    `
    )
    .join("");

  solvedCount.textContent = String(rows.length);
}

function renderProgress(rows) {
  if (!rows.length) {
    progressBody.innerHTML = `<tr><td colspan="4" class="table-empty">No active investigations.</td></tr>`;
    progressCount.textContent = "0";
    return;
  }

  progressBody.innerHTML = rows
    .map(
      (row) => `
      <tr>
        <td><strong>${escapeHtml(row.title)}</strong></td>
        <td>${escapeHtml(row.difficulty?.toUpperCase() || "—")}</td>
        <td>${row.solved ? "Solved & Verified" : "Under Investigation"}</td>
        <td>
          <a class="btn btn-outline btn-small" href="../case-detail/case-detail.html?id=${encodeURIComponent(row.id)}">
            <span class="material-symbols-outlined icon-14">open_in_new</span>
            Review
          </a>
        </td>
      </tr>
    `
    )
    .join("");

  progressCount.textContent = String(rows.length);
}

async function loadProfileFromServer() {
  clearError();
  try {
    const me = await api.get("/api/me");
    if (!me || typeof me.id !== "string") {
      setError("Session user not found.");
      return null;
    }

    username.textContent = me.username ?? "Unknown Agent";
    clearance.textContent = `CLEARANCE: ${me.role === "admin" ? "ADMIN" : "FIELD INSPECTOR"}`;
    statId.textContent = me.id;

    const profile = await api.get("/api/profile").catch(() => null);
    if (profile) {
      statScore.textContent = (profile.score ?? 0).toLocaleString();
      const solved = profile.solved ?? [];
      const progress = profile.cases ?? [];
      renderSolved(solved);
      renderProgress(progress);
      statSolved.textContent = String(solved.length);
      statProgress.textContent = String(progress.length - solved.length);
    } else {
      statScore.textContent = "0";
      solvedBody.innerHTML = `<tr><td colspan="4" class="table-empty">No cleared case files yet.</td></tr>`;
      progressBody.innerHTML = `<tr><td colspan="4" class="table-empty">No active investigations.</td></tr>`;
      solvedCount.textContent = "0";
      progressCount.textContent = "0";
      statSolved.textContent = "0";
      statProgress.textContent = "0";
    }

    return me;
  } catch (error) {
    setError(error.message || "Failed to load profile.");
    return null;
  }
}

async function init() {
  const online = await initConnection();

  let profile = demoProfile;
  let me = null;

  if (online) {
    try {
      me = await loadProfileFromServer();
      if (me) {
        username.textContent = me.username ?? "Unknown Agent";
        clearance.textContent = `CLEARANCE: ${me.role === "admin" ? "ADMIN" : "FIELD INSPECTOR"}`;
        statId.textContent = me.id;
      }
    } catch (error) {
      // fall back to demo data.
    }
  }

  if (!me) {
    profile = demoProfile;
    username.textContent = profile.username;
    clearance.textContent = `CLEARANCE: ${profile.role === "admin" ? "ADMIN" : "FIELD INSPECTOR"}`;
    statId.textContent = profile.id;
    statScore.textContent = (profile.score ?? 0).toLocaleString();
    renderSolved(profile.solved ?? []);
    renderProgress(profile.cases ?? []);
    statSolved.textContent = String((profile.solved ?? []).length);
    statProgress.textContent = String(((profile.cases ?? []) .filter((c) => !c.solved) .length));
  }

  // Gate the Admin Sandbox nav link.
  const adminLink = document.querySelector('nav a[href="../admin/admin.html"][data-admin-only]');
  if (adminLink) {
    const admin = await isAdmin();
    adminLink.hidden = !admin;
  }
}

init();
