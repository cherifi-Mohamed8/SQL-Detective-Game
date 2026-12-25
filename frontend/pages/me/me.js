import { api } from "../../shared/api.js";
import { matchRow, unlockText } from "../../shared/versus.js";
import { pageUrl, showAccount } from "../../shared/session.js";

const $ = (id) => document.getElementById(id);
const dates = new Intl.DateTimeFormat("en", { dateStyle: "medium" });

function plural(count, word) {
  return `${count} ${word}${count === 1 ? "" : "s"}`;
}

function caseRow(item) {
  const row = document.createElement("li");
  // An archived case stays on the record but can no longer be opened.
  const title = document.createElement(item.available ? "a" : "span");
  title.className = "title";
  title.textContent = item.title;
  if (item.available) title.href = pageUrl("case-detail", { case: item.slug });

  const details = document.createElement("span");
  details.className = "details";
  details.textContent = [
    item.solvedAt ? `Solved ${dates.format(new Date(item.solvedAt))}` : `Opened ${dates.format(new Date(item.startedAt))}`,
    plural(item.hintsUsed, "hint"),
    plural(item.wrongCount, "wrong answer"),
  ].join(", ");

  const points = document.createElement("span");
  points.className = "points";
  points.textContent = item.solvedAt ? `${item.score} of ${item.points}` : `Worth ${item.worth}`;
  row.append(title, details, points);
  return row;
}

function render({ user, unconfirmedEmail, versus, rank, publishedCount, cases }) {
  const guest = user.role === "guest";
  $("name").textContent = guest ? "Guest detective" : user.username;
  $("intro").hidden = true;
  $("save-progress").hidden = !guest;
  $("confirm-email").hidden = !unconfirmedEmail;
  $("confirm-text").textContent = `Confirm your email with the link we sent to ${unconfirmedEmail}.`;
  $("figures").hidden = false;
  $("score").textContent = user.score.toLocaleString("en");
  $("solved").textContent = `${user.solvedCount} of ${Math.max(publishedCount, user.solvedCount)}`;
  $("rank-figure").hidden = rank === null;
  $("rank").textContent = rank;

  $("versus").hidden = guest;
  $("versus-locked").hidden = versus.lock === null;
  $("versus-text").textContent = unlockText(versus);
  $("versus-progress").hidden = versus.lock !== "score";
  $("versus-progress").max = versus.scoreNeeded;
  $("versus-progress").value = versus.score;
  $("versus-figures").hidden = versus.lock !== null;
  $("rating").textContent = versus.rating.toLocaleString("en");
  $("versus-rank-figure").hidden = versus.rank === null;
  $("versus-rank").textContent = versus.rank;
  $("wins").textContent = `${versus.wins} of ${versus.played}`;
  $("matches").replaceChildren(...versus.matches.map(matchRow));
  $("matches").hidden = versus.matches.length === 0;

  const open = cases.filter((item) => !item.solvedAt);
  const solved = cases.filter((item) => item.solvedAt);
  $("open-cases").replaceChildren(...open.map(caseRow));
  $("solved-cases").replaceChildren(...solved.map(caseRow));
  $("open-section").hidden = open.length === 0;
  $("solved-section").hidden = solved.length === 0;
  $("no-cases").hidden = cases.length > 0;
  $("cases").hidden = false;
}

async function load() {
  $("retry").hidden = true;
  $("intro").textContent = "Loading your profile…";
  try {
    const data = await api.get("profile.php");
    showAccount(data.user);
    render(data);
  } catch (error) {
    showAccount(null);
    if (error.status === 401) {
      $("intro").textContent = "Sign in to see your score and your cases.";
      $("sign-in").href = pageUrl("login", { next: location.pathname });
      $("sign-in").hidden = false;
    } else {
      $("intro").textContent = `Your profile could not be loaded. ${error.message}`;
      $("retry").hidden = false;
    }
  }
}

$("send-again").addEventListener("click", async () => {
  $("send-again").disabled = true;
  try {
    await api.post("auth/verify-send.php");
    $("confirm-text").textContent = "Sent. Look in your inbox, and in the spam folder too.";
    $("send-again").hidden = true;
  } catch (error) {
    $("confirm-text").textContent = error.message;
    $("send-again").disabled = false;
  }
});
$("register-link").href = pageUrl("register", { next: location.pathname });
$("retry").addEventListener("click", load);
load();
