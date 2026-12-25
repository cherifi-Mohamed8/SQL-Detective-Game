import { api } from "../../shared/api.js";
import { loadAccount, nextPage } from "../../shared/session.js";

const form = document.getElementById("form");
const button = form.querySelector("button");
const formError = document.getElementById("form-error");

// Google sends errors back in the address.
const params = new URLSearchParams(location.search);
const googleErrors = {
  cancelled: "Google sign-in was cancelled.",
  use_password: "An account with this email already exists. Sign in with your password.",
  too_many_requests: "Too many attempts. Please wait a few minutes and try again.",
};
if (params.has("error")) {
  formError.textContent = googleErrors[params.get("error")] ?? "Google sign-in did not work. Please try again.";
  params.delete("error");
  history.replaceState(null, "", `?${params}`);
}
document.getElementById("register-link").search = params;

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  formError.textContent = "";

  const empty = [form.email, form.password].find((input) => input.value.trim() === "");
  if (empty) {
    formError.textContent = "Enter your email and password.";
    empty.focus();
    return;
  }

  button.disabled = true;
  button.textContent = "Signing in…";
  try {
    await api.post("auth/login.php", { email: form.email.value, password: form.password.value });
    location.replace(nextPage("cases"));
  } catch (error) {
    formError.textContent = error.message;
    button.disabled = false;
    button.textContent = "Sign in";
  }
});

try {
  const user = await loadAccount();
  if (user && user.role !== "guest") location.replace(nextPage("cases"));
  document.getElementById("guest-note").hidden = user?.role !== "guest";
} catch (error) {
  formError.textContent = error.message;
}
