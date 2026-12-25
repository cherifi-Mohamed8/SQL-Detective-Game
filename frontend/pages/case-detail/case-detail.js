import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";
import { element, plural, showBrief, SqlView } from "../../shared/sql-view.js";
import { SqlEngine } from "../../workers/sql-engine.js";

const $ = (id) => document.getElementById(id);
const slug = new URLSearchParams(location.search).get("case") ?? "";
const engine = new SqlEngine();
const view = new SqlView({ name: slug, run: (sql) => engine.run(sql), reset: () => engine.reset() });

let currentCase = null;
let user = null;

/* ---------- Brief, answer and hints ---------- */

function renderCase(data) {
  currentCase = data.case;
  showBrief(currentCase);
  $("facts").textContent =
    `Case ${currentCase.number}, ${currentCase.difficulty}, ${currentCase.points} points`;
  $("hints").replaceChildren(...data.hints.map((text) => element("li", text)));
}

function renderAttempt(attempt) {
  const { hintCount, points } = currentCase;
  $("answer-form").hidden = attempt.solved;
  $("closed").hidden = !attempt.solved;
  $("worth").textContent =
    attempt.worth === points
      ? `Worth ${points} points. A wrong answer costs 5%.`
      : `Now worth ${attempt.worth} of ${points} points. A wrong answer costs 5%.`;

  const left = hintCount - attempt.hintsUsed;
  $("hint-button").hidden = attempt.solved || left <= 0;
  $("hint-button").textContent = `Show a hint (${left} left, costs 10%)`;
  $("hints-section").hidden = attempt.hintsUsed === 0 && (attempt.solved || hintCount === 0);

  if (attempt.solved) {
    const penalties = [
      attempt.hintsUsed > 0 && plural(attempt.hintsUsed, "hint"),
      attempt.wrongCount > 0 && plural(attempt.wrongCount, "wrong answer"),
    ].filter(Boolean);
    $("closed-text").textContent =
      `You earned ${attempt.score} of ${points} points` +
      (penalties.length > 0 ? `, after ${penalties.join(" and ")}.` : ", with no hints and no wrong answers.");
    $("save-progress").hidden = user.role !== "guest";
  }
}

async function submitAnswer(event) {
  event.preventDefault();
  const button = $("answer-form").querySelector("button");
  const message = $("answer-message");
  message.textContent = "";
  button.disabled = true;
  try {
    const { correct, attempt } = await api.post("cases/answer.php", { slug, answer: $("answer").value });
    renderAttempt(attempt);
    if (correct) {
      $("stamp").classList.add("fresh");
      $("closed").focus();
      // The header shows the guest options once there is progress to lose.
      showAccount(user);
    } else {
      message.textContent = "That does not match the evidence. Look again.";
      $("answer").select();
    }
  } catch (error) {
    if (await reopened(error)) return;
    message.textContent = error.message;
  } finally {
    button.disabled = false;
  }
}

async function showHint() {
  const button = $("hint-button");
  $("hint-message").textContent = "";
  button.disabled = true;
  try {
    const { hint, attempt } = await api.post("cases/hint.php", {
      slug,
      expected: $("hints").children.length,
    });
    $("hints").append(element("li", hint));
    renderAttempt(attempt);
  } catch (error) {
    if (await reopened(error)) return;
    $("hint-message").textContent = error.message;
  } finally {
    button.disabled = false;
  }
}

/** Another tab changed this attempt: load its real state instead of an error. */
async function reopened(error) {
  if (!["already_solved", "hints_changed"].includes(error.code)) return false;
  try {
    await openCase();
    return true;
  } catch {
    return false;
  }
}

/* ---------- Start ---------- */

async function openCase() {
  const data = await api.post("cases/open.php", { slug });
  user = data.user;
  showAccount(user);
  renderCase(data);
  renderAttempt(data.attempt);
}

async function start() {
  $("page-error").hidden = true;
  $("loading").hidden = false;
  try {
    // Both at once: the file does not depend on the brief.
    const [bytes] = await Promise.all([
      api.bytes(`cases/file.php?slug=${encodeURIComponent(slug)}`),
      openCase(),
    ]);
    $("case-head").hidden = false;
    $("case").hidden = false;
    view.start(currentCase.starterQuery);
    try {
      view.showTables(await engine.open(bytes));
      view.setBusy(false);
    } catch (error) {
      $("tables-status").textContent = error.message;
    }
  } catch (error) {
    $("page-error-text").textContent = error.message;
    $("retry").hidden = error.status === 404;
    $("page-error").hidden = false;
    if (!user) showAccount(null);
  }
  $("loading").hidden = true;
}

$("answer-form").addEventListener("submit", submitAnswer);
$("hint-button").addEventListener("click", showHint);
$("retry").addEventListener("click", start);
$("register-link").href = pageUrl("register", { next: location.pathname + location.search });
start();
