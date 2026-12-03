// Register page: new investigator application.
// Mirrors SQL-Detective-Game's shell: the Admin Sandbox nav link is only shown
// when the server session says the current user is an admin.
import { api, API_BASE, isBackendOnline } from "../../shared/api.js";
import { isAdmin } from "../../shared/auth.js";

const form = document.getElementById("register-form");
const formError = document.getElementById("form-error");
const formNotice = document.getElementById("form-notice");
const usernameError = document.getElementById("username-error");
const emailError = document.getElementById("email-error");
const passwordError = document.getElementById("password-error");
const passwordMeter = document.getElementById("password-meter");
const username = document.getElementById("username");
const email = document.getElementById("email");
const password = document.getElementById("password");
const registerSubmit = document.getElementById("register-submit-label");

function bytes(str) {
  return new Blob([str]).size;
}

function updatePasswordMeter() {
  const size = bytes(password.value);
  passwordMeter.textContent = `Keyphrase size: ${size}/72 bytes`;
  passwordMeter.dataset.size = String(size);
}

function setError(message) {
  formError.textContent = message;
}

function clearError() {
  formError.textContent = "";
  usernameError.textContent = "";
  emailError.textContent = "";
  passwordError.textContent = "";
}

function setNotice(message) {
  formNotice.textContent = message;
}

function setSubmitLabel(text) {
  registerSubmit.textContent = text;
}

async function submitDemoRegister() {
  clearError();
  const name = username.value.trim();
  const address = email.value.trim();
  const pass = password.value.trim();

  if (!name) {
    usernameError.textContent = "Choose an investigator codename.";
    username.focus();
    return false;
  }

  if (!address) {
    emailError.textContent = "Enter a bureau email address.";
    email.focus();
    return false;
  }

  if (!pass) {
    passwordError.textContent = "Set a security keyphrase.";
    password.focus();
    return false;
  }

  if (bytes(pass) < 8) {
    passwordError.textContent = "Keyphrase must be at least 8 bytes.";
    password.focus();
    return false;
  }

  setNotice("Submitting application to the bureau records…");
  setSubmitLabel("Submitting…");
  form.disabled = true;

  try {
    await new Promise((resolve) => setTimeout(resolve, 600));
    setNotice("Application accepted · welcome to the bureau.");
    setSubmitLabel("Submit Application");
    return true;
  } catch (error) {
    setError(error.message || "Application submission failed.");
    setSubmitLabel("Submit Application");
    form.disabled = false;
    return false;
  } finally {
    form.disabled = false;
  }
}

async function submitServerRegister() {
  clearError();
  const name = username.value.trim();
  const address = email.value.trim();
  const pass = password.value.trim();

  if (!name) {
    usernameError.textContent = "Choose an investigator codename.";
    username.focus();
    return false;
  }

  if (!address) {
    emailError.textContent = "Enter a bureau email address.";
    email.focus();
    return false;
  }

  if (!pass) {
    passwordError.textContent = "Set a security keyphrase.";
    password.focus();
    return false;
  }

  if (bytes(pass) < 8) {
    passwordError.textContent = "Keyphrase must be at least 8 bytes.";
    password.focus();
    return false;
  }

  setNotice("Submitting application through the bureau backend…");
  setSubmitLabel("Submitting…");
  form.disabled = true;

  try {
    const payload = { username: name, email: address, password: pass };
    await api.post("/api/register", payload);

    setNotice("Application accepted · welcome to the bureau.");
    setSubmitLabel("Submit Application");
    return true;
  } catch (error) {
    setError(error.message || "Application submission failed.");
    setSubmitLabel("Submit Application");
    form.disabled = false;
    return false;
  } finally {
    form.disabled = false;
  }
}

async function init() {
  try {
    const online = await isBackendOnline();
    form.action = online ? "server" : "demo";
  } catch (error) {
    form.action = "demo";
  }

  password.addEventListener("input", updatePasswordMeter);
  updatePasswordMeter();

  // Gate the Admin Sandbox nav link.
  const adminLink = document.querySelector('nav a[href="../admin/admin.html"][data-admin-only]');
  if (adminLink) {
    const admin = await isAdmin();
    adminLink.hidden = !admin;
  }
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const result = form.action === "server" ? await submitServerRegister() : await submitDemoRegister();
  if (result) {
    const params = new URLSearchParams(window.location.search);
    const target = params.get("redirect") || "../login/login.html";
    window.location.href = target;
  }
});

init();
