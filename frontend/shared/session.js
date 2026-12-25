// The account area of the header, and moving between pages after signing in.

import { api } from "./api.js";

const PAGES = new URL("../pages/", import.meta.url);
const GAME = new URL("../../", import.meta.url); // online, pages have short addresses outside PAGES

export function pageUrl(name, params = {}) {
  const url = new URL(`${name}/${name}.html`, PAGES);
  for (const [key, value] of Object.entries(params)) url.searchParams.set(key, value);
  return url.href;
}

function link(text, href, className = "") {
  const a = document.createElement("a");
  a.textContent = text;
  a.href = href;
  a.className = className;
  return a;
}

function profileLink(user) {
  const a = link("", pageUrl("me"), "profile-link");
  a.title = "Your profile";
  const name = document.createElement("span");
  name.className = "name";
  name.textContent = user.username;
  const score = document.createElement("span");
  score.className = "score";
  score.textContent = `${user.score.toLocaleString("en")} pts`;
  a.append(name, " ", score);
  return a;
}

function signOutButton() {
  const button = document.createElement("button");
  button.type = "button";
  button.textContent = "Sign out";
  button.addEventListener("click", async () => {
    button.disabled = true;
    try {
      await api.post("auth/logout.php");
      location.href = pageUrl("home");
    } catch {
      button.disabled = false;
      button.textContent = "Sign out failed, retry";
    }
  });
  return button;
}

let shown; // what the header shows now, to redraw it only when it changes

/**
 * Signed in: username and score, linked to the profile. Otherwise, guests
 * included: sign in and register. Pages that already received the user call
 * this directly.
 */
export function showAccount(user) {
  const state = JSON.stringify(user && [user.role, user.username, user.score]);
  if (state === shown) return;
  shown = state;

  const area = document.getElementById("account");
  if (!user || user.role === "guest") {
    // Coming from a sign-in page, keep its destination instead of returning to it.
    const next = new URLSearchParams(location.search).get("next") ?? location.pathname + location.search;
    const here = /\/(login|register|verify|reset)(\.html)?$/.test(location.pathname) && next.startsWith(location.pathname) ? {} : { next };
    area.replaceChildren(
      link("Sign in", pageUrl("login", here), "sign-in-link"),
      link("Register", pageUrl("register", here), "register-link"),
    );
    return;
  }
  const items = [profileLink(user), signOutButton()];
  if (user.role === "admin") items.splice(1, 0, link("Admin", pageUrl("admin")));
  area.replaceChildren(...items);
}

export async function loadAccount() {
  const { user, google } = await api.get("auth/session.php");
  showAccount(user);
  showGoogleButton(google);
  return user;
}

/** On the sign-in pages: "Continue with Google", when the server is set up for it. */
function showGoogleButton(available) {
  const button = document.getElementById("google-button");
  if (!button) return;
  const url = new URL("../../backend/api/auth/google-start.php", import.meta.url);
  url.searchParams.set("next", new URLSearchParams(location.search).get("next") ?? "");
  button.href = url.href;
  document.getElementById("google").hidden = !available;
}

// Signing in or out in another tab, or going back to a stored page, must not
// leave an old name in the header. If the check fails, the header stays as it is.
function recheck() {
  if (shown !== undefined) loadAccount().catch(() => {});
}
document.addEventListener("visibilitychange", () => {
  if (document.visibilityState === "visible") recheck();
});
addEventListener("pageshow", (event) => {
  if (event.persisted) recheck();
});

/** Where to go after signing in. Only this site's own pages are accepted. */
export function nextPage(fallback) {
  const next = new URLSearchParams(location.search).get("next");
  if (next) {
    try {
      const url = new URL(next, location.href);
      const inGame = url.origin === GAME.origin && url.pathname.startsWith(GAME.pathname);
      if (inGame && !url.pathname.includes("/backend/")) return url.href;
    } catch {
      // Not a valid address: use the fallback.
    }
  }
  return pageUrl(fallback);
}
