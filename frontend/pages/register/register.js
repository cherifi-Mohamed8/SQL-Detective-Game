import { api } from "../../shared/api.js";
import { loadAccount, nextPage } from "../../shared/session.js";

const form = document.getElementById("form");
const button = form.querySelector("button");
const formError = document.getElementById("form-error");
const withGoogle = new URLSearchParams(location.search).has("google");
const inputs = withGoogle ? [form.username] : [form.username, form.email, form.password];

const loginParams = new URLSearchParams(location.search);
loginParams.delete("google");
document.getElementById("login-link").search = loginParams;

function showFieldErrors(fields) {
  for (const input of inputs) {
    const message = fields[input.name] ?? "";
    document.getElementById(`${input.name}-error`).textContent = message;
    input.setAttribute("aria-invalid", String(message !== ""));
  }
  inputs.find((input) => fields[input.name])?.focus();
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  formError.textContent = "";
  showFieldErrors({});
  button.disabled = true;
  button.textContent = "Creating account…";

  // The server holds the only copy of the rules and answers with field errors.
  try {
    const fields = Object.fromEntries(inputs.map((input) => [input.name, input.value]));
    await api.post(withGoogle ? "auth/google-finish.php" : "auth/register.php", fields);
    location.replace(nextPage("cases"));
  } catch (error) {
    formError.textContent = error.message;
    showFieldErrors(error.fields);
    button.disabled = false;
    button.textContent = "Create account";
  }
});

/** Coming back from Google: only the username is still missing. */
async function continueWithGoogle() {
  document.querySelector("h1").textContent = "Choose a username";
  document.getElementById("google").hidden = true;
  for (const id of ["email-field", "password-field"]) document.getElementById(id).hidden = true;
  const { email, suggestion } = await api.get("auth/google-finish.php");
  const note = document.getElementById("google-note");
  note.textContent = `Signed in to Google as ${email}.`;
  note.hidden = false;
  form.username.value = suggestion;
  form.username.focus();
}

try {
  const user = await loadAccount();
  if (user && user.role !== "guest") location.replace(nextPage("cases"));
  document.getElementById("guest-note").hidden = user?.role !== "guest";
  if (withGoogle) await continueWithGoogle();
} catch (error) {
  formError.textContent = error.message;
}
