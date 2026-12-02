// Home page: bureau terminal landing.
// Mirrors SQL-Detective-Game's shell: the "Admin Sandbox" module is only
// shown when the server session says the current user is an admin.
import { isAdmin } from "../../shared/auth.js";
import { isBackendOnline } from "../../shared/api.js";
import { demoCases } from "../../shared/demo-data.js";

const connectionStatus = document.getElementById("connection-status");

function setConnectionText(mode, text) {
  connectionStatus.dataset.mode = mode;
  connectionStatus.textContent = text;
}

async function initConnection() {
  try {
    const online = await isBackendOnline();
    if (online) {
      setConnectionText("online", "Live backend data · wrong answers only");
    } else {
      setConnectionText("demo", "Demo data · backend offline");
    }
  } catch (error) {
    setConnectionText("demo", "Demo data · backend offline");
  }
}

async function init() {
  await initConnection();
  const admin = await isAdmin();

  document.documentElement.dataset.admin = admin ? "1" : "0";

  const adminCard = document.querySelector("#admin-module-card");
  if (adminCard) {
    if (!admin) {
      const openBtn = adminCard.querySelector(".case-open-btn");
      if (openBtn) openBtn.remove();
      const snippet = adminCard.querySelector(".case-snippet");
      if (snippet) snippet.textContent = "Restricted module — available to bureau admins only.";
      const chip = adminCard.querySelector(".case-points-chip");
      if (chip) chip.textContent = "RESTRICTED";
    }
  }

  const adminNavLink = document.querySelector('nav a[href="../admin/admin.html"][data-admin-only]');
  if (adminNavLink) {
    adminNavLink.hidden = !admin;
  }
}

init();
initConnection();
