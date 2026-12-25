// Google Apps Script that sends the game's emails from its own Gmail account.
// Setup: docs/DEPLOY.md, step 5. It only knows these three texts and only
// accepts links to our own site, so even a stolen secret cannot send spam.
// Script properties needed: SECRET and SITE_URL.

const TEMPLATES = {
  welcome: {
    subject: "Welcome to SQL Detective",
    text: "Your account is ready. Your solved cases and your score now follow you to any device.",
    button: "Open the case files",
  },
  confirm: {
    subject: "Welcome to SQL Detective: confirm your email",
    text: "Your account is ready. Confirm your email address, so you can recover your account and play multiplayer. The link works for 7 days.",
    button: "Confirm my email",
  },
  reset: {
    subject: "Reset your SQL Detective password",
    text: "Someone asked for a new password for your account. The link works for one hour. If it was not you, ignore this email: nothing has changed.",
    button: "Choose a new password",
  },
};

function doPost(event) {
  const settings = PropertiesService.getScriptProperties();
  const { secret, to, template, username, link } = JSON.parse(event.postData.contents);
  const mail = TEMPLATES[template];
  const allowed =
    settings.getProperty("SECRET") && secret === settings.getProperty("SECRET") &&
    mail && /^[A-Za-z0-9_-]{3,24}$/.test(username) &&
    link.startsWith(settings.getProperty("SITE_URL") + "/frontend/") && /^[^\s"'<>]+$/.test(link);
  if (!allowed) return answer({ ok: false });

  MailApp.sendEmail({
    to,
    name: "SQL Detective",
    subject: mail.subject,
    body: `Hello ${username},\n\n${mail.text}\n\n${mail.button}: ${link}\n\nSQL Detective`,
    htmlBody:
      `<div style="max-width:32rem;margin:0 auto;padding:32px;background:#f7f3ea;color:#191614;font:16px/1.6 Arial,sans-serif">` +
      `<p style="font:22px 'Courier New',monospace;margin:0 0 24px">SQL Detective</p>` +
      `<p>Hello ${username},</p><p>${mail.text}</p>` +
      `<p style="margin:28px 0"><a href="${link}" style="padding:12px 20px;background:#7a2e2e;color:#fff;text-decoration:none;border-radius:4px">${mail.button}</a></p>` +
      `</div>`,
  });
  return answer({ ok: true });
}

function answer(data) {
  return ContentService.createTextOutput(JSON.stringify(data)).setMimeType(ContentService.MimeType.JSON);
}
