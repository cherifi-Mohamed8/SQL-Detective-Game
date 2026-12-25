import { api } from "../../shared/api.js";
import { loadAccount, pageUrl } from "../../shared/session.js";

const $ = (id) => document.getElementById(id);

// The token stands after the #, so the browser never sends it with the page.
const token = location.hash.slice(1);
history.replaceState(null, "", location.pathname);

function showRequest(text) {
  $("heading").textContent = "Forgot your password?";
  $("message").textContent = text;
  $("message").hidden = false;
  $("request").hidden = false;
  $("change").hidden = true;
}

/** Run a form's request with its button disabled, and show errors next to its field. */
function onSubmit(form, input, send) {
  const button = form.querySelector("button");
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    $(`${input.name}-error`).textContent = "";
    input.setAttribute("aria-invalid", "false");
    button.disabled = true;
    try {
      await send(input.value);
    } catch (error) {
      if (error.code === "link_expired") {
        showRequest(`${error.message} Enter your email to get a new one.`);
      } else {
        $(`${input.name}-error`).textContent = error.fields[input.name] ?? error.message;
        input.setAttribute("aria-invalid", "true");
        input.focus();
      }
    }
    button.disabled = false;
  });
}

onSubmit($("request"), $("email"), async (email) => {
  await api.post("auth/reset-request.php", { email });
  $("request").hidden = true;
  $("message").textContent = `If ${email.trim()} has an account, a link is on its way. It works for one hour. Look in the spam folder too.`;
});

onSubmit($("change"), $("password"), async (password) => {
  await api.post("auth/reset.php", { token, password });
  location.replace(pageUrl("cases"));
});

if (token) {
  $("heading").textContent = "Choose a new password";
  $("message").hidden = true;
  $("request").hidden = true;
  $("change").hidden = false;
}
loadAccount().catch(() => {});
