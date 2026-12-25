// Night mode. A classic script in the <head>, so the page never flashes in the
// wrong colours: the theme is set before the first paint.
{
  const KEY = "sql-detective-theme";
  const root = document.documentElement;

  const saved = () => {
    try {
      return localStorage.getItem(KEY);
    } catch {
      return null; // storage is blocked: the choice lasts for this page only
    }
  };

  // Phones colour the bar around the page with this.
  const bar = document.createElement("meta");
  bar.name = "theme-color";
  document.head.append(bar);

  const apply = (night) => {
    root.dataset.theme = night ? "night" : "day";
    bar.content = night ? "#000000" : "#f7f3ea"; // --paper
    document.getElementById("theme-toggle")?.setAttribute("aria-pressed", String(night));
  };

  apply(saved() === "night");

  document.addEventListener("DOMContentLoaded", () => {
    apply(root.dataset.theme === "night");
    document.getElementById("theme-toggle").addEventListener("click", () => {
      const night = root.dataset.theme !== "night";
      apply(night);
      try {
        localStorage.setItem(KEY, night ? "night" : "day");
      } catch {
        // Storage is blocked, see above.
      }
    });
  });

  // Follow a change made in another tab, or before going back to this page.
  addEventListener("storage", (event) => {
    if (event.key === KEY) apply(event.newValue === "night");
  });
  addEventListener("pageshow", (event) => {
    if (event.persisted) apply(saved() === "night");
  });
}
