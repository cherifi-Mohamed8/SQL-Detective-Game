import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";
import { clock, matchRow, unlockText } from "../../shared/versus.js";

const POLL_MS = 2000;
const $ = (id) => document.getElementById(id);
const code = new URLSearchParams(location.search).get("join");

let matchId = null; // the match we wait for
let waitingSince = 0;

/** Show one of the blocks under the title, with its text. */
function show(block, text = "") {
  for (const element of document.querySelectorAll(".block")) element.hidden = element.id !== block;
  $("status").textContent = text;
  $("retry").hidden = true;
}

function renderRecord({ rating, rank, wins, played }, matches) {
  $("record").hidden = false;
  $("rating").textContent = rating.toLocaleString("en");
  $("rank-figure").hidden = rank === null;
  $("rank").textContent = rank;
  $("wins").textContent = `${wins} of ${played}`;
  $("matches").replaceChildren(...matches.map(matchRow));
  $("matches").hidden = matches.length === 0;
}

async function load() {
  show("none", "Loading…");
  try {
    const { user, versus, matches } = await api.get("versus/lobby.php");
    showAccount(user);
    if (!user || versus.lock === "guest") {
      show("sign-in", code ? "A friend challenges you. Sign in to accept." : "Sign in to play against other detectives.");
      return;
    }
    if (versus.lock) {
      show("locked", unlockText(versus));
      $("progress").hidden = versus.lock !== "score";
      $("progress").max = versus.scoreNeeded;
      $("progress").value = versus.score;
      return;
    }
    renderRecord(versus, matches);
    if (versus.activeMatchId !== null) {
      wait(versus.activeMatchId);
    } else {
      showReady();
    }
  } catch (error) {
    showAccount(null);
    show("none", `The lobby could not be loaded. ${error.message}`);
    $("retry").hidden = false;
  }
}

function showReady() {
  matchId = null;
  show(code ? "invited" : "ready", code ? "A friend challenges you to a match." : "");
}

/* ---------- Waiting ---------- */

function wait(id) {
  matchId = id;
  waitingSince = performance.now();
  poll();
}

async function poll() {
  const id = matchId;
  if (id === null) return;
  try {
    const { match } = await api.post("versus/state.php", { match: id });
    if (matchId !== id) return; // cancelled meanwhile
    if (match.status === "waiting") {
      showWaiting(match);
    } else if (match.status === "playing" && match.startsIn > 0) {
      location.href = pageUrl("match", { id: match.id });
      return;
    } else if (match.status === "playing") {
      $("resume").href = pageUrl("match", { id: match.id });
      show("running", "Your match is running.");
      return;
    } else {
      showReady();
      return;
    }
    $("error").textContent = "";
  } catch (error) {
    $("error").textContent = error.message;
  }
  setTimeout(poll, POLL_MS);
}

function showWaiting(match) {
  const friend = match.kind === "friend";
  show(
    "waiting",
    friend
      ? "Waiting for your friend. Keep this page open; the link works for 30 minutes."
      : `Looking for an opponent… ${clock(performance.now() - waitingSince)}`,
  );
  $("invite").hidden = !friend;
  if (friend) $("link").value = new URL(`?join=${match.code}`, location.href).href;
}

/** Run a button's request; show its error under the buttons. */
function onClick(id, action) {
  $(id).addEventListener("click", async () => {
    $("error").textContent = "";
    $(id).disabled = true;
    try {
      await action();
    } catch (error) {
      $("error").textContent = error.message;
      if (error.code === "already_in_match") load();
      if (error.code === "invite_closed") {
        history.replaceState(null, "", location.pathname);
        show("ready");
      }
    }
    $(id).disabled = false;
  });
}

onClick("find", async () => wait((await api.post("versus/queue.php")).matchId));
onClick("challenge", async () => wait((await api.post("versus/challenge.php")).matchId));
onClick("accept", async () => {
  const { matchId: id } = await api.post("versus/join.php", { code });
  location.href = pageUrl("match", { id });
});
onClick("cancel", async () => {
  await api.post("versus/leave.php", { match: matchId });
  showReady();
});
onClick("copy", async () => {
  $("link").select();
  await navigator.clipboard?.writeText($("link").value).catch(() => {});
  $("copy").textContent = "Copied";
  setTimeout(() => ($("copy").textContent = "Copy"), 2000);
});

$("sign-in-link").href = pageUrl("login", { next: location.pathname + location.search });
$("register-link").href = pageUrl("register", { next: location.pathname + location.search });
$("retry").addEventListener("click", load);
load();
