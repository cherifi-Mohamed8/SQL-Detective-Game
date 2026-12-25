// Small pieces shared by the multiplayer lobby, the match and the profile.

const dates = new Intl.DateTimeFormat("en", { dateStyle: "medium" });

/** Milliseconds as "4:07". */
export function clock(milliseconds) {
  const seconds = Math.max(0, Math.floor(milliseconds / 1000));
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, "0")}`;
}

/** Why multiplayer is closed for this player, or "" when it is open. */
export function unlockText({ lock, score, scoreNeeded }) {
  return {
    guest: "Create an account to play multiplayer.",
    score: `Unlocks at ${scoreNeeded.toLocaleString("en")} single-player points. You have ${score.toLocaleString("en")}. The tutorial alone gives 1,000.`,
    email: "Confirm your email address to play multiplayer. The link is in your welcome email.",
  }[lock] ?? "";
}

/** One finished match as a list row. */
export function matchRow(match) {
  const row = document.createElement("li");
  const title = document.createElement("a");
  title.className = "title";
  title.href = new URL(`../pages/match/match.html?id=${match.id}`, import.meta.url).href;
  const result = { won: "Won against", lost: "Lost to", draw: "Draw with" }[match.outcome];
  title.textContent = `${result} ${match.opponent ?? "a deleted player"}`;

  const details = document.createElement("span");
  details.className = "details";
  details.textContent = [match.title, clock(match.duration), dates.format(new Date(match.finishedAt))].join(", ");

  const points = document.createElement("span");
  points.className = "points";
  points.textContent = match.ratingChange === null ? "Not rated" : `${match.ratingChange >= 0 ? "+" : "−"}${Math.abs(match.ratingChange)}`;
  row.append(title, details, points);
  return row;
}
