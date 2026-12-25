# Design

A detective's desk: warm paper, manila folders, black ink, one muted red. The interface stays quiet so the case and
the player's query get the attention.

## Rules

- **Special Elite** (typewriter) is for headings and the "Case closed" stamp only.
  Everything else is **IBM Plex Sans**; SQL and data are **IBM Plex Mono**.
- One primary (filled) button per view. Other actions use `.quiet` or a link.
- **One object per page.** Each page shows one thing from a detective's desk that
  fits its purpose: dossiers for the cases, a badge for the leaderboard, an ID card
  for the profile. The drawings are in `assets/desk/`: black shapes, paper lines,
  manila, a touch of red. They are decoration (`alt=""`) and never sit behind text.
- **The bloody handprint belongs to the home page.** Nowhere else. Text goes on the
  evidence card, never on the print.
- Cases look like manila folders (`--folder`).
- **Night mode** swaps the colour tokens under `:root[data-theme="night"]`. Use the
  tokens and it works by itself. Drawings have a `-night.svg` twin in chalk colours.
- Structure comes from space and 1px lines. No gradients, glow or paper textures,
  and no icon font.
- Red marks actions and solved cases. Difficulty is written as a word, never
  shown by colour alone.
- Motion is limited to the stamp and is off under `prefers-reduced-motion`.
- Copy is short and plain: "Sign in", not "Authorize and enter terminal".
- Every page has a loading, an empty and an error state, and works from 360px.

## Theme block

Pages do not share a stylesheet, so each page's CSS file starts with an exact
copy of the block below. To change the theme:

1. Edit the block here.
2. Run `php tests/check-theme.php --write` to copy it into every page.
3. Run `php tests/check-theme.php` before pushing. It fails if a copy differs.

Page-specific styles go below the `theme:end` line of each file.

```css
/* theme:start - copied from docs/DESIGN.md, do not edit here */
@font-face {
  font-family: "Special Elite";
  src: url("../../assets/fonts/special-elite-400.woff2") format("woff2");
  font-display: swap;
}
@font-face {
  font-family: "IBM Plex Sans";
  src: url("../../assets/fonts/ibm-plex-sans-400.woff2") format("woff2");
  font-display: swap;
}
@font-face {
  font-family: "IBM Plex Sans";
  font-weight: 500;
  src: url("../../assets/fonts/ibm-plex-sans-500.woff2") format("woff2");
  font-display: swap;
}
@font-face {
  font-family: "IBM Plex Sans";
  font-weight: 600;
  src: url("../../assets/fonts/ibm-plex-sans-600.woff2") format("woff2");
  font-display: swap;
}
@font-face {
  font-family: "IBM Plex Mono";
  src: url("../../assets/fonts/ibm-plex-mono-400.woff2") format("woff2");
  font-display: swap;
}
@font-face {
  font-family: "IBM Plex Mono";
  font-weight: 500;
  src: url("../../assets/fonts/ibm-plex-mono-500.woff2") format("woff2");
  font-display: swap;
}

:root {
  color-scheme: light;
  --paper: #f7f3ea;
  --surface: #fffdf8;
  --shade: #efe8da;
  --ink: #2b2622;
  --muted: #6b6258;
  --line: #ddd4c4;
  --line-strong: #8f8475;
  --accent: #7a2e2e;
  --button: #7a2e2e;
  --button-hover: #5f2222;
  --on-button: #fffdf8;
  --folder: #f0e3c4;
  --folder-line: #cbb27a;
  --success: #3f5e4a;
  --display: "Special Elite", "Courier New", monospace;
  --body: "IBM Plex Sans", system-ui, sans-serif;
  --mono: "IBM Plex Mono", ui-monospace, monospace;
  --radius: 4px;
}

/* Night mode, switched by shared/theme.js. */
:root[data-theme="night"] {
  color-scheme: dark;
  --paper: #000000;
  --surface: #0b0a09;
  --shade: #1d1a17;
  --ink: #f3ecdf;
  --muted: #b8ac9b;
  --line: #2f2a25;
  --line-strong: #857a6b;
  --accent: #e39b90;
  --button: #a33f3c;
  --button-hover: #8a3330;
  --success: #93bf9f;
  --folder: #1f190f;
  --folder-line: #6d5a37;
}

*,
*::before,
*::after {
  box-sizing: border-box;
}

[hidden] {
  display: none !important;
}

body {
  margin: 0;
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--paper);
  color: var(--ink);
  font: 400 1rem/1.6 var(--body);
}

main {
  flex: 1;
  width: 100%;
  max-width: 72rem;
  margin: 0 auto;
  padding: 0 1.5rem 5rem;
}

h1,
h2,
h3 {
  margin: 0;
  font: 400 1.25rem/1.3 var(--display);
  text-wrap: balance;
}

h1 {
  font-size: clamp(1.75rem, 1.4rem + 1.6vw, 2.5rem);
  line-height: 1.2;
}

p {
  margin: 0;
}

a {
  color: var(--accent);
  text-underline-offset: 0.2em;
}

a:hover {
  color: var(--ink);
}

/* The title of a page, with an object from the detective's desk beside it. */
.page-top {
  position: relative;
  display: grid;
  align-content: center;
  justify-items: start;
  min-height: 21rem;
  padding: 2rem 24rem 2rem 0;
}

/* The drawing itself is set in each page's own styles. */
.prop {
  background: center / contain no-repeat;
}

.page-top .prop {
  position: absolute;
  top: 50%;
  right: 1rem;
  width: 21rem;
  height: 18rem;
  translate: 0 -50%;
}

:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
}

.muted {
  color: var(--muted);
}

.skip-link {
  position: absolute;
  left: 1rem;
  top: -4rem;
  padding: 0.5rem 1rem;
  background: var(--surface);
  z-index: 1;
}

.skip-link:focus {
  top: 1rem;
}

.site-header {
  border-bottom: 1px solid var(--line);
}

.site-header-inner {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 2rem;
  max-width: 72rem;
  min-height: 4rem;
  margin: 0 auto;
  padding: 0.5rem 1.5rem;
}

.brand {
  font: 400 1.25rem/1 var(--display);
  color: var(--ink);
  text-decoration: none;
}

.site-nav,
.account {
  display: flex;
  align-items: center;
  gap: 1.25rem;
  font-size: 0.9375rem;
}

.account {
  margin-left: auto;
  min-height: 2.75rem;
}

.site-nav a,
.account a,
.account button {
  padding: 0.5rem 0;
  border: 0;
  background: none;
  color: var(--muted);
  font: inherit;
  text-decoration: none;
  cursor: pointer;
}

.site-nav a,
.account button {
  white-space: nowrap;
}

.site-nav a:hover,
.account a:hover,
.account button:hover {
  color: var(--ink);
  text-decoration: underline;
}

.account .profile-link {
  display: inline-flex;
  align-items: baseline;
  gap: 0.5rem;
  color: var(--ink);
  font-weight: 500;
}

.profile-link .name {
  max-width: 14rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.profile-link .score {
  color: var(--muted);
  font-weight: 400;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.account .register-link {
  padding: 0.375rem 0.875rem;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  color: var(--ink);
}

.account .register-link:hover {
  background: var(--shade);
  text-decoration: none;
}

.theme-toggle {
  display: grid;
  place-items: center;
  width: 2.75rem;
  height: 2.75rem;
  margin: 0 -0.625rem 0 -1.25rem;
  padding: 0;
  border: 0;
  background: none;
  color: var(--muted);
  cursor: pointer;
}

.theme-toggle:hover {
  color: var(--ink);
}

.theme-toggle svg {
  width: 1.375rem;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.75;
  stroke-linecap: round;
  stroke-linejoin: round;
}

:root[data-theme="night"] .moon,
:root:not([data-theme="night"]) .sun {
  display: none;
}

.site-nav a[aria-current] {
  color: var(--ink);
  font-weight: 500;
  text-decoration: underline;
  text-decoration-color: var(--accent);
  text-decoration-thickness: 2px;
  text-underline-offset: 0.4em;
}

.site-footer {
  border-top: 1px solid var(--line);
}

.site-footer-inner {
  display: flex;
  flex-wrap: wrap;
  justify-content: space-between;
  gap: 0.5rem 2rem;
  max-width: 72rem;
  margin: 0 auto;
  padding: 2rem 1.5rem;
  color: var(--muted);
  font-size: 0.9375rem;
}

.site-footer .brand {
  font-size: 1.0625rem;
}

.button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 2.75rem;
  padding: 0.5rem 1.25rem;
  border: 1px solid var(--button);
  border-radius: var(--radius);
  background: var(--button);
  color: var(--on-button);
  font: 500 1rem/1.2 var(--body);
  text-decoration: none;
  cursor: pointer;
}

.button:hover {
  border-color: var(--button-hover);
  background: var(--button-hover);
  color: var(--on-button);
}

.button.quiet {
  border-color: var(--line-strong);
  background: transparent;
  color: var(--ink);
}

.button.quiet:hover {
  background: var(--shade);
  color: var(--ink);
}

.button:disabled {
  opacity: 0.55;
  cursor: default;
}

.field {
  display: grid;
  gap: 0.375rem;
}

.field label {
  font-weight: 500;
}

.input {
  width: 100%;
  min-height: 2.75rem;
  padding: 0.5rem 0.75rem;
  border: 1px solid var(--line-strong);
  border-radius: var(--radius);
  background: var(--surface);
  color: var(--ink);
  font: 400 1rem/1.5 var(--body);
}

.input[aria-invalid="true"] {
  border-color: var(--accent);
}

.field-error,
.error-text {
  color: var(--accent);
  font-size: 0.9375rem;
}

.field-error:empty,
.error-text:empty {
  display: none;
}

.panel {
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
}

.page-error {
  display: grid;
  justify-items: start;
  gap: 1rem;
  padding: 1.5rem;
}

@media (max-width: 40rem) {
  .site-footer-inner {
    padding: 1.5rem 1rem;
  }

  main {
    padding: 0 1rem 4rem;
  }

  .page-top {
    min-height: 10rem;
    padding: 1.5rem 8.5rem 1.5rem 0;
  }

  .page-top .prop {
    top: 1.5rem;
    right: 0;
    width: 7.5rem;
    height: 6.5rem;
    translate: none;
  }

  .site-header-inner {
    column-gap: 0.75rem;
    padding: 0.5rem 1rem;
  }

  /* Row 1: name, account and night mode. Row 2: navigation, admin and sign out. */
  .account {
    display: contents;
  }

  .account > * {
    order: 3;
  }

  .account .profile-link,
  .account .sign-in-link {
    order: 0;
    margin-left: auto;
  }

  .account .register-link {
    order: 0;
    padding: 0.25rem 0.625rem;
  }

  .profile-link .name {
    max-width: 5.5rem;
  }

  .theme-toggle {
    order: 1;
    margin-left: -0.75rem;
  }

  .site-header-inner::after {
    content: "";
    order: 2;
    width: 100%;
  }

  .site-nav {
    order: 3;
    margin-right: auto;
    gap: 1rem;
  }
}

/* Fingers need more room than a mouse pointer. */
@media (pointer: coarse) {
  .brand {
    padding: 0.75rem 0;
  }

  .site-nav a,
  .account a,
  .account button:not(.theme-toggle) {
    display: inline-flex;
    align-items: center;
    min-height: 2.75rem;
  }

  .account .register-link {
    min-height: 2.5rem;
  }
}
/* theme:end */
```
