import { api } from "../../shared/api.js";
import { loadAccount, pageUrl } from "../../shared/session.js";
import { plural, showBrief, showTruth, SqlView } from "../../shared/sql-view.js";
import { colourSql } from "../../shared/sql-colors.js";
import { clock } from "../../shared/versus.js";

const POLL_MS = 2000;
const $ = (id) => document.getElementById(id);
const id = Number(new URLSearchParams(location.search).get("id"));

const view = new SqlView({
  name: `match-${id}`,
  run: async (sql) => (await api.post("versus/query.php", { match: id, sql })).result,
  reset: async () => (await api.post("versus/query.php", { match: id, reset: true })).tables,
});

// The server's clock counts. These are its moments, on this page's clock.
let startsAt = 0;
let endsAt = 0;
let answerAt = 0;
let caseShown = false;
let finished = false;
let submitting = false;

function render(match) {
  const now = performance.now();
  startsAt = now + match.startsIn;
  endsAt = now + match.endsIn;
  answerAt = now + match.me.lockedFor;

  $("players").hidden = false;
  $("me-name").textContent = `${match.me.username} (you)`;
  $("me-state").textContent = plural(match.me.wrongCount, "wrong answer");
  $("opponent-name").textContent = match.opponent?.username ?? "A deleted player";
  $("opponent-state").textContent =
    plural(match.opponent?.wrongCount ?? 0, "wrong answer") +
    (match.status === "playing" && !match.opponent?.online ? ", connection lost" : "");

  if (match.case && !caseShown) showCase(match);
  if (match.status === "finished") showResult(match);
  tick();
}

async function showCase(match) {
  caseShown = true;
  showBrief(match.case);
  $("setting").textContent = match.case.setting;
  if (match.status === "finished") return;
  $("case").hidden = false;
  view.start(match.case.starterQuery);
  try {
    view.showTables((await api.post("versus/query.php", { match: id, reset: true })).tables);
  } catch (error) {
    $("tables-status").textContent = `${error.message} Use "Reset data" to try again.`;
  }
  view.setBusy(false);
}

function showResult(match) {
  if (finished) return;
  finished = true;
  const { outcome, reason, duration, ratingBefore, ratingAfter, solution, historyNote } = match.result;
  const opponent = match.opponent?.username ?? "your opponent";
  $("case").hidden = true;
  $("status").textContent = "This match is over.";
  $("stamp").textContent = { won: "Case closed", lost: "Case lost", draw: "Case unsolved" }[outcome];
  $("result-text").textContent = {
    solved: outcome === "won" ? `You solved it first, in ${clock(duration)}.` : `${opponent} solved it first, in ${clock(duration)}.`,
    left: outcome === "won" ? `${opponent} left the match, so you win.` : `You left the match, so ${opponent} wins.`,
    time: "Time ran out before anyone solved it. It is a draw.",
  }[reason];
  $("rating-text").textContent =
    ratingAfter === null ? "This match does not change your rating." : `Your rating went from ${ratingBefore} to ${ratingAfter}.`;
  colourSql($("solution"), solution);
  showTruth(historyNote);
  $("result").hidden = false;
  $("result").focus();
}

/** Four times a second: the countdown, the clock and the wait after a wrong answer. */
function tick() {
  const now = performance.now();
  $("clock").hidden = finished;
  if (finished || startsAt === 0) return;
  if (now < startsAt) {
    $("status").textContent = "The case opens in";
    $("clock").textContent = Math.ceil((startsAt - now) / 1000);
    return;
  }
  $("status").textContent = `First correct answer wins. ${clock(endsAt - now)} left.`;
  $("clock").textContent = clock(now - startsAt);

  const wait = Math.ceil((answerAt - now) / 1000);
  $("submit").disabled = submitting || wait > 0;
  $("submit").textContent = wait > 0 ? `Wait ${wait} s` : "Submit";
}

async function poll() {
  let delay = POLL_MS;
  try {
    const { match } = await api.post("versus/state.php", { match: id, case: !caseShown });
    if (match.status === "waiting" || match.status === "cancelled") {
      location.replace(pageUrl("versus"));
      return;
    }
    render(match);
    $("connection").hidden = true;
    // Ask again exactly when the countdown ends, so both see the case at once.
    if (match.startsIn > 0) delay = Math.min(POLL_MS, match.startsIn + 50);
  } catch (error) {
    if (error.status === 401 || error.status === 404) {
      $("status").textContent = error.message;
      return;
    }
    $("connection").hidden = false;
  }
  if (!finished) setTimeout(poll, delay);
}

$("answer-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  if ($("submit").disabled) return;
  $("answer-message").textContent = "";
  submitting = true;
  tick();
  try {
    const { correct, match } = await api.post("versus/answer.php", { match: id, answer: $("answer").value });
    if (!correct) {
      $("answer-message").textContent = "That does not match the evidence. Look again.";
      $("answer").select();
    }
    render(match);
  } catch (error) {
    // When the match is already over, the next poll shows its result.
    $("answer-message").textContent = error.message;
  }
  submitting = false;
  tick();
});

$("leave").addEventListener("click", async () => {
  if (!confirm("Give up? Your opponent wins the match.")) return;
  try {
    await api.post("versus/leave.php", { match: id });
    poll();
  } catch (error) {
    $("answer-message").textContent = error.message;
  }
});

setInterval(tick, 250);
loadAccount().catch(() => {});
poll();
