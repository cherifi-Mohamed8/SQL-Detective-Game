import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";
import { Lesson } from "../../shared/lesson.js";
import { colourSql } from "../../shared/sql-colors.js";
import { element, plural, showBrief, SqlView } from "../../shared/sql-view.js";
import { SqlEngine } from "../../workers/sql-engine.js";

const $ = (id) => document.getElementById(id);
const slug = new URLSearchParams(location.search).get("case") ?? "";
const engine = new SqlEngine();
const view = new SqlView({ name: slug, run: (sql) => engine.run(sql), reset: () => engine.reset(), onRun: checkStep });

let currentCase = null;
let user = null;
let lesson = null; // only in the tutorial

/* ---------- Brief, answer and hints ---------- */

function renderCase(data) {
  currentCase = data.case;
  showBrief(currentCase);
  $("setting").textContent = currentCase.setting;
  // Back to the list the player came from.
  if (currentCase.field && !currentCase.tutorial) $("back").href = $("all-cases").href = pageUrl("cases", { field: currentCase.field });
  const level = currentCase.tutorial ? "tutorial" : currentCase.difficulty;
  $("facts").textContent = `Case ${currentCase.number}, ${level}, ${currentCase.points} points`;
  $("hints").replaceChildren(...data.hints.map((text) => element("li", text)));
}

function renderAttempt(attempt) {
  const { hintCount, points, tutorial } = currentCase;
  $("answer-form").hidden = attempt.solved;
  $("closed").hidden = !attempt.solved;
  $("worth").textContent = tutorial
    ? `Worth ${points} points. Hints and wrong answers are free in the tutorial.`
    : attempt.worth === points
      ? `Worth ${points} points. A wrong answer costs 5%.`
      : `Now worth ${attempt.worth} of ${points} points. A wrong answer costs 5%.`;

  const left = hintCount - attempt.hintsUsed;
  $("hint-button").hidden = attempt.solved || left <= 0;
  $("hint-button").textContent = tutorial ? `Show a hint (${left} left, free)` : `Show a hint (${left} left, costs 10%)`;
  $("hints-section").hidden = attempt.hintsUsed === 0 && (attempt.solved || hintCount === 0);

  if (attempt.solved) {
    const penalties = !tutorial && [
      attempt.hintsUsed > 0 && plural(attempt.hintsUsed, "hint"),
      attempt.wrongCount > 0 && plural(attempt.wrongCount, "wrong answer"),
    ].filter(Boolean);
    $("closed-text").textContent = tutorial
      ? `You earned ${points} points.`
      : `You earned ${attempt.score} of ${points} points` +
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
    const { correct, attempt, ...closing } = await api.post("cases/answer.php", { slug, answer: $("answer").value });
    renderAttempt(attempt);
    if (correct) {
      renderClosing(closing);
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

/** What the server sends only after solving: the next case and the history. */
function renderClosing({ next, historyNote }) {
  $("next-case").hidden = !next;
  if (next) {
    $("next-case").textContent = `Next: ${next.title}`;
    $("next-case").href = pageUrl("case-detail", { case: next.slug });
  }
  $("truth").hidden = !historyNote;
  $("truth-text").replaceChildren(...(historyNote ?? "").split(/\n{2,}/).map((text) => {
    const paragraph = element("p");
    for (const line of text.split("\n")) {
      // "Title of a source https://address" becomes a link.
      const [, title, address] = line.match(/^(.+) (https:\/\/\S+)$/) ?? [];
      const part = element(title ? "a" : "span", title ?? line);
      if (address) Object.assign(part, { href: address, target: "_blank", rel: "noopener" });
      paragraph.append(part);
    }
    return paragraph;
  }));
}

/* ---------- Tutorial steps ---------- */

/** Text with `code` in it. */
function withCode(node, text) {
  node.replaceChildren(...text.split("`").map((part, index) => (index % 2 === 1 ? element("code", part) : part)));
  return node;
}

function renderStep() {
  const { step, current, count, done } = lesson;
  $("feedback").hidden = true;
  $("step-title").textContent = step ? step.title : "Close the case";
  $("step-text").replaceChildren(
    ...(step ? step.body : "You have every tool you need. This time, find the way yourself.")
      .split(/\n{2,}/)
      .map((text) => withCode(element("p"), text)),
  );
  $("step-example").hidden = !step;
  if (step) colourSql($("step-example"), step.example);
  withCode($("step-task"), step ? step.task : currentCase.question);
  $("to-answer").hidden = Boolean(step);
  $("step-list").replaceChildren(
    ...Array.from({ length: count + 1 }, (_, index) => {
      const button = element("button", index < count ? String(index + 1) : "Case");
      button.type = "button";
      button.disabled = index > done;
      button.classList.toggle("done", index < done);
      if (index === current) button.setAttribute("aria-current", "step");
      button.setAttribute("aria-label", index < count ? `Step ${index + 1} of ${count}${index < done ? ", done" : ""}` : "Close the case");
      button.addEventListener("click", () => showStep(index));
      const item = element("li");
      item.append(button);
      return item;
    }),
  );
}

function showStep(index) {
  lesson.goTo(index);
  renderStep();
  $("workspace").scrollIntoView({ block: "nearest" });
  if ($("lesson").getBoundingClientRect().top < 0) $("lesson").scrollIntoView();
  $("step-title").focus({ preventScroll: true });
}

function showFeedback(message, right) {
  $("feedback-text").textContent = message;
  $("feedback").classList.toggle("right", right);
  $("next-step").hidden = !right;
  $("next-step").textContent = lesson.current === lesson.count - 1 ? "Go to the case" : "Next step";
  $("show-me").hidden = right || !lesson.canShow;
  $("feedback").hidden = false;
}

/** After every query. On the final question there is nothing to check here. */
async function checkStep({ sql, result }) {
  if (!lesson?.step) return;
  if (!result) {
    lesson.failed();
    showFeedback("The query did not run. The message below says why.", false);
    return;
  }
  try {
    const { right, message, first } = await lesson.check(sql, result);
    if (first) {
      renderStep();
      api.post("cases/step.php", { slug, step: lesson.done }).catch(() => {}); // only the progress on other devices is lost
    }
    showFeedback(message, right);
  } catch {
    showFeedback("This step could not be checked. Reset the data and try again.", false);
  }
}

/* ---------- Start ---------- */

async function openCase() {
  const data = await api.post("cases/open.php", { slug });
  user = data.user;
  showAccount(user);
  renderCase(data);
  renderAttempt(data.attempt);
  renderClosing(data);
  if (data.steps.length > 0) {
    lesson ??= new Lesson({ steps: data.steps, done: data.stepsDone, run: (sql) => engine.run(sql) });
    $("evidence-switch").textContent = "Lesson";
    $("lesson").hidden = false;
    renderStep();
  }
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
$("next-step").addEventListener("click", () => showStep(lesson.current + 1));
$("show-me").addEventListener("click", () => {
  view.setQuery(lesson.step.solution);
  showFeedback("This is one way to do it. Read it, then run it.", false);
  $("show-me").hidden = true;
});
$("to-answer").addEventListener("click", () => {
  document.querySelector('[data-view="brief"]').click();
  $("answer").focus();
});
$("register-link").href = pageUrl("register", { next: location.pathname + location.search });
start();
