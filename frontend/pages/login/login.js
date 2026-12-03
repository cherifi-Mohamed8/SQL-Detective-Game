// Login page: bureau investigator sign in.
// Mirrors SQL-Detective-Game's shell: the Admin Sandbox nav link is only shown
// when the server session says the current user is an admin.
import { api, API_BASE, isBackendOnline } from "../../shared/api.js";
import { isAdmin } from "../../shared/auth.js";

const form = document.getElementById("login-form");
const formError = document.getElementById("form-error");
const formNotice = document.getElementById("form-notice");
const emailError = document.getElementById("email-error");
const passwordError = document.getElementById("password-error");
const email = document.getElementById("email");
const password = document.getElementById("password");
const loginSubmit = document.getElementById("login-submit-label");

function setError(message) {
  formError.textContent = message;
}

function clearError() {
  formError.textContent = "";
  emailError.textContent = "";
  passwordError.textContent = "";
}

function setNotice(message) {
  formNotice.textContent = message;
}

function setSubmitLabel(text) {
  loginSubmit.textContent = text;
}

async function submitDemoLogin() {
  clearError();
  const address = email.value.trim();
  const pass = password.value.trim();

  if (!address) {
    emailError.textContent = "Enter an investigator email address.";
    email.focus();
    return false;
  }

  if (!pass) {
    passwordError.textContent = "Enter your security keyphrase.";
    password.focus();
    return false;
  }

  setNotice("Authorizing via bureau terminal…");
  setSubmitLabel("Authorizing…");
  form.disabled = true;

  try {
    await new Promise((resolve) => setTimeout(resolve, 500));
    setNotice("Sign in successful · welcome back to the terminal.");
    setSubmitLabel("Authorize & Enter Terminal");
    return true;
  } catch (error) {
    setError(error.message || "Sign in failed.");
    setSubmitLabel("Authorize & Enter Terminal");
    form.disabled = false;
    return false;
  }
}

async function submitServerLogin() {
  clearError();
  const address = email.value.trim();
  const pass = password.value.trim();

  if (!address) {
    emailError.textContent = "Enter an investigator email address.";
    email.focus();
    return false;
  }

  if (!pass) {
    passwordError.textContent = "Enter your security keyphrase.";
    password.focus();
    return false;
  }

  setNotice("Signing in through the bureau backend…");
  setSubmitLabel("Signing in…");
  form.disabled = true;

  try {
    const payload = { email: address, password: pass };
    await api.post("/api/login", payload);

    setNotice("Sign in successful · welcome back to the terminal.");
    setSubmitLabel("Authorize & Enter Terminal");
    return true;
  } catch (error) {
    setError(error.message || "Sign in failed.");
    setSubmitLabel("Authorize & Enter Terminal");
    form.disabled = false;
    return false;
  } finally {
    form.disabled = false;
  }
}

async function init() {
  try {
    const online = await isBackendOnline();
    if (online) {
      form.action = "server";
    } else {
      form.action = "demo";
    }
  } catch (error) {
    form.action = "demo";
  }

  // Gate the Admin Sandbox nav link.
  const adminLink = document.querySelector('nav a[href="../admin/admin.html"][data-admin-only]');
  if (adminLink) {
    const admin = await isAdmin();
    adminLink.hidden = !admin;
  }
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const result = form.action === "server" ? await submitServerLogin() : await submitDemoLogin();
  if (result) {
    const params = new URLSearchParams(window.location.search);
    const target = params.get("redirect") || "../home/home.html";
    window.location.href = target;
  }
});

init();
