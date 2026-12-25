import { api } from "../../shared/api.js";
import { loadAccount } from "../../shared/session.js";

const message = document.getElementById("message");

// The token stands after the #, so the browser never sends it with the page.
const token = location.hash.slice(1);
history.replaceState(null, "", location.pathname);

async function verify() {
  if (!token) {
    message.textContent = "Open this page with the link from your email.";
    return;
  }
  try {
    await api.post("auth/verify.php", { token });
    message.textContent = "Thank you. Your email address is confirmed.";
  } catch (error) {
    message.textContent = error.code === "link_expired"
      ? `${error.message} Your profile tells you if your address still has to be confirmed.`
      : error.message;
  }
  document.getElementById("continue").hidden = false;
}

loadAccount().catch(() => {});
verify();
