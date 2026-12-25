import { api } from "../../shared/api.js";
import { pageUrl, showAccount } from "../../shared/session.js";

const status = document.getElementById("cases-status");
const list = document.getElementById("cases");
const template = document.getElementById("case-row");

try {
  const { user, cases } = await api.get("cases/list.php");
  showAccount(user);

  // Unsolved cases first; the server already sorts them by order of play.
  const next = [...cases.filter((item) => item.progress !== "solved"), ...cases.filter((item) => item.progress === "solved")];
  for (const item of next.slice(0, 3)) {
    const row = template.content.cloneNode(true);
    row.querySelector("a").href = pageUrl("case-detail", { case: item.slug });
    row.querySelector(".case-title").textContent = item.title;
    row.querySelector(".case-summary").textContent = item.summary;
    row.querySelector(".case-difficulty").textContent = item.chapter === "tutorial" ? "tutorial" : item.difficulty;
    list.append(row);
  }
  status.textContent = "No cases have been published yet.";
  status.hidden = cases.length > 0;
} catch (error) {
  showAccount(null);
  status.textContent = `The cases could not be loaded. ${error.message}`;
}
