# StudyMate Design System

> **Status:** Milestone 4 (quizzes). **Last updated:** 2026-12-28
>
> One visual language for the website (Blade + Tailwind 4 + Alpine) and, later, the Android app
> (Jetpack Compose). The **tokens** below are the source of truth. The website implements them in
> `resources/css/app.css`; the app should copy the same values into its `Color.kt` / `Type.kt` / `Shape.kt`.

**Character:** calm, warm, quiet. Paper-like off-white, one terracotta accent, serif for titles, generous
spacing. Nothing shouts.

**Never:** emojis in the UI, gradients, neon or saturated colours, stock illustrations, heavy shadows on
cards, brand logos or assets copied from other products, Tailwind's default palette (`bg-blue-500`, ...),
raw hex values in views, or inline `style=""` for things a token covers.

---

## 1. Colour tokens

Every colour exists once per theme. Components use the **semantic name**, never the hex value, so a theme
switch changes everything at once.

| Token | Light | Dark | Use |
|---|---|---|---|
| `page` | `#FAF9F5` | `#262624` | Page background |
| `surface` | `#FFFFFF` | `#30302E` | Cards, inputs, sidebar, modals |
| `surface-muted` | `#F4F2EC` | `#393936` | Hover fills, neutral badges, table header, skeletons |
| `surface-sunken` | `#F0EEE6` | `#2B2B29` | Wells: preview text, code |
| `ink` | `#1F1E1D` | `#F2F0E8` | Main text |
| `ink-muted` | `#6B6A68` | `#ABA9A2` | Secondary text, labels, metadata |
| `ink-subtle` | `#8D8B86` | `#85837D` | **Non-text only**: placeholders, icons, disabled items, hover borders |
| `line` | `#E8E6DC` | `#3F3E3A` | Card borders, dividers |
| `line-strong` | `#D5D2C6` | `#55534E` | Input and secondary-button borders |
| `accent` | `#C96442` | `#D97757` | Focus ring, drag-over border, decorative marks (logo square, progress bar) |
| `accent-strong` | `#B4553A` | `#B4553A` | **Filled** primary buttons (white text) |
| `accent-strong-hover` | `#9C4730` | `#9C4730` | Primary button hover |
| `accent-soft` | `#F6E9E2` | `#432F28` | Active nav item, accent badge, selection |
| `accent-text` | `#A24B33` | `#E39074` | Accent-coloured **text** and links (also on `accent-soft`) |
| `success` / `success-soft` | `#2F6B3A` / `#E7F1E4` | `#9CCB9F` / `#2A3A2D` | "Ready" |
| `warning` / `warning-soft` | `#8A5A12` / `#FAF0DA` | `#E3B868` / `#3E3424` | Limits, truncation notices |
| `error` / `error-soft` | `#A3352A` / `#FBE8E4` | `#F0A39A` / `#45292A` | Failures, field errors |
| `info` / `info-soft` | `#2F5A85` / `#E6EEF6` | `#9EC1E6` / `#273544` | "Queued" / "Processing", tips |
| `danger` / `danger-hover` | `#A3352A` / `#8C2C22` | same | **Filled** destructive buttons (white text) |
| `overlay` | ink at 40 % | black at 55 % | Modal and drawer backdrop |

Semantic pairs are always used together: text in `success` on a `success-soft` background, and so on.

### Why there are two accents

`#C96442` is the brand terracotta, but white text on it is only **3.9 : 1**, below WCAG AA (4.5 : 1) for
button labels. Filled buttons therefore use `accent-strong` `#B4553A` (**4.9 : 1**). The lighter `accent`
stays for things that are not text: the focus ring (3.7 : 1 on the page, above the 3 : 1 required for
non-text), the logo mark and the upload progress bar. For accent-coloured **text**, use `accent-text`.

### Contrast (WCAG 2.2, measured)

| Pair | Light | Dark |
|---|---|---|
| `ink` on `page` | 15.8 | 13.3 |
| `ink-muted` on `surface` | 5.4 | 5.6 |
| White on `accent-strong` (primary button) | 4.9 | 4.9 |
| White on `danger` | 6.8 | 6.8 |
| `accent-text` on `page` | 5.5 | 6.1 |
| `accent-text` on `accent-soft` (badge, avatar, icon tiles) | 4.9 | 5.1 |
| `success` / `warning` / `error` / `info` on their `-soft` | 5.5 / 5.2 / 5.7 / 6.1 | 6.6 / 6.6 / 6.5 / 6.7 |
| `ink-subtle` on `surface` | 3.4 | 3.5 |

All text pairs pass AA. `ink-subtle` does **not** pass for text, so never use it for text that carries
meaning (only placeholders, icons and disabled items, which WCAG exempts or holds to 3 : 1).

---

## 2. Themes

- **Light** is the default. **Dark** is a warm charcoal, not pure black.
- The toggle (`<x-theme-toggle />`, in the top bar and on guest pages) stores the choice in
  `localStorage` key **`sm-theme`** (`light` | `dark`). With no stored choice, the OS setting
  (`prefers-color-scheme`) decides.
- An inline script in `<x-layout.base>` adds `class="dark"` to `<html>` **before first paint**, so there is
  no flash of the wrong theme. All tokens switch through CSS variables; views never need `dark:` variants.
- Android: map light/dark to `lightColorScheme` / `darkColorScheme` with the same values. Store the user's
  choice in DataStore; default to the system setting.

---

## 3. Typography

| Role | Font | Size / weight | Tailwind |
|---|---|---|---|
| Page title | Newsreader (serif) | 30 px (24 px mobile), 500 | `font-serif text-2xl sm:text-3xl font-medium` |
| Section / card title | Newsreader | 18–20 px, 500 | `font-serif text-lg font-medium` |
| Big numbers (stat cards) | Newsreader | 30 px, 500, tabular | `font-serif text-3xl tabular-nums` |
| Body | Inter | **15 px**, 400, line height 1.625 | default `body` |
| UI labels, buttons | Inter | 14 px, 500 | `text-sm font-medium` |
| Small / metadata | Inter | 12–13 px, 400–500 | `text-xs` / `text-[13px]` |

- Fonts are **self-hosted**: `laravel-vite-plugin`'s Bunny integration downloads Inter (400/500/600) and
  Newsreader (400/500) at build time into `public/build`, so no third-party font requests happen at runtime.
  The `@fonts` directive in the layout emits the `@font-face` rules and preloads Newsreader 500.
- Fallbacks: `Source Serif 4`, Georgia for the serif; system UI for the sans.
- Android: bundle the same two families as `res/font` resources (both are open source, SIL OFL).

---

## 4. Shape, borders, elevation, spacing

| Token | Value | Use |
|---|---|---|
| `radius-control` | **10 px** (`rounded-control`) | Buttons, inputs, nav items, small panels |
| `radius-card` | **14 px** (`rounded-card`) | Cards, modals, dropzone, table wrappers |
| Pills | full | Badges, the "Soon" label |
| Border | 1 px `line` (cards), 1 px `line-strong` (inputs, secondary buttons) | |
| `shadow-popover` | soft, two-layer | **Only** on popovers, dropdowns, modals and toasts. Cards have a border and no shadow. |

Spacing uses Tailwind's 4 px scale. Typical values: 16 px (`p-4`) inside small cards, 20–24 px (`p-5`,
`sm:p-6`) inside content cards, 24–32 px between sections, page gutter 16 px on mobile and 32 px on desktop.
Content width is capped at `max-w-6xl`; reading text at about 70 characters (`max-w-prose`).

---

## 5. Motion

- Durations **150–200 ms**, easing `ease-calm` = `cubic-bezier(0.2, 0.7, 0.3, 1)`.
- Only colour, opacity, small translate (drawer, toast) and width (sidebar collapse) animate. No bouncing,
  no scaling content, no parallax.
- Skeletons pulse gently (`animate-skeleton`, 1.6 s). The "processing" badge dot pulses only with
  `motion-safe:`.
- One exception: the flashcard flip (300 ms Y-rotation, §7 "Flashcard deck").
- `prefers-reduced-motion: reduce` turns every transition and animation off globally (in `app.css`).
  Android: check `Settings.Global.ANIMATOR_DURATION_SCALE` / use `LocalReducedMotion` patterns.

---

## 6. Icons

- **Lucide** icons (ISC licence), inlined as SVG through `<x-icon name="file-text" class="size-4" />`.
  The markup lives in `resources/icons/lucide.php`; add an icon by copying its SVG body from the
  `lucide-static` package into that map.
- Stroke 1.75, `currentColor`, default size 20 px (`size-5`); 16 px (`size-4`) inside buttons and badges.
- Decorative icons are `aria-hidden`. An icon-only button always has an `sr-only` label.
- `<x-icon>` is the **only** place that prints unescaped HTML (`{!! !!}`), and only from that static,
  trusted file, never from user input.
- Android: use the same Lucide icons (there are Compose ports, or import the SVGs as vector drawables).

---

## 7. Components (Blade)

Always build pages from these components. If something new is needed, add a component (with the same
tokens) rather than styling a one-off element in a page.

### Layouts

| Component | Use |
|---|---|
| `<x-layout.base>` | HTML shell: fonts, Vite assets, theme script, skip link, toasts. Used by the others. |
| `<x-layout.app title="...">` | Signed-in pages: sidebar + top bar + main. |
| `<x-layout.guest title heading subheading>` | Login, register: centred card. |
| `<x-layout.error code title message>` | Error pages (403, 404, 413, 419, 429, 500, 503). |

### Sidebar and top bar (`layout.app`)

- **Desktop (≥ 1024 px):** sticky sidebar on the `page` background with a `line` border, 256 px,
  collapsible to 76 px (icons only, labels become tooltips via `title`). The state is remembered in
  `localStorage` key **`sm-sidebar`**.
- **Sidebar header** (one logo only, never two):
  - Expanded: `<x-logo>` on the left; on the right a ghost square button `#sidebar-collapse` with the
    `panel-left-close` icon, `aria-label="Collapse sidebar"`, `aria-expanded="true"` and an
    `<x-tooltip>` "Collapse sidebar".
  - Collapsed: only the logo mark, as the button `#sidebar-expand` (`aria-label="Expand sidebar"`,
    `aria-expanded="false"`, tooltip "Expand sidebar" on the right). On hover/focus the mark swaps to the
    `panel-left-open` icon so the action is visible. Focus moves to the other toggle after a click.
  - Mobile drawer: logo + close (X) button; the collapse controls are desktop-only.
- **Mobile:** the sidebar becomes a 288 px drawer opened from the menu button in the top bar, with a backdrop.
  Closes on Esc, backdrop click or navigation; focus is trapped while open.
- Items: Dashboard, Materials, Study Lab, Quizzes, Progress, Revision, Profile (live). Items not built yet are
  `<x-nav-item soon>`: greyed, not focusable as links, with a "Soon" pill. Admins also see an Admin section.
- The active item uses an `accent-soft` background, `ink` label, `accent-text` icon and `aria-current="page"`.
- Top bar: menu button (mobile), page title, theme toggle, account menu (name, email, Profile, sign out).
- **Names:** always print `$user->displayName()` (proper case), `firstName()` for greetings ("Hi, Vyom")
  and `initials()` for avatars. Never CSS `uppercase` on names. Stored names are normalised by
  `App\Support\PersonName` (all-caps or all-lowercase input → Title Case; mixed case such as "McDonald" kept).

### Buttons: `<x-button>`

| Variant | Look | Use |
|---|---|---|
| `primary` (default) | `accent-strong` fill, white text | The one main action on a screen |
| `secondary` | `surface` with `line-strong` border | Other actions |
| `ghost` | No fill until hover | Toolbars, icon buttons, "Cancel" |
| `danger` | `danger` fill, white text | Confirm a destructive action (inside a modal) |
| `danger-ghost` | `error` text, `error-soft` on hover | Start a destructive action ("Delete") |

Sizes `sm` 36 px, `md` 40 px, `lg` 48 px. On touch screens (`pointer: coarse`) `sm` and `md` grow to
**44 px**. Props: `href` (renders a link), `type`, `icon`, `icon-right`, `square` (icon-only), `disabled`.

### Cards: `<x-card>`, `<x-stat-card>`

- Card: `surface`, 1 px `line` border, `rounded-card`, padding 20/24 px (`:padding="false"` for tables).
- Stat card `<x-stat-card label value hint icon>`: every card has the same structure: `ink-muted` label +
  icon, the value in the **serif** font (`text-4xl`, tabular numbers), and a **required** one-line `hint`
  pinned to the bottom (truncated, full text in `title`). Cards are `h-full`, so a grid row has equal
  heights. Hints describe the number ("3 ready to study", "Correct answers in all quizzes", "Taken so far",
  "Due today or overdue"). Numbers always come from real queries; a feature that does not exist yet shows
  `0`, never invented data. A value that cannot be computed yet (accuracy without a quiz) shows `–`.

### Badges: `<x-badge tone="...">`

Tones `neutral`, `accent`, `success`, `warning`, `error`, `info`. Optional `dot`, or `pulse` for work in
progress. Material status mapping: Queued / Processing → `info` (pulsing), Ready → `success`,
Failed → `error`.

### Form fields: `<x-input>`, `<x-textarea>`, `<x-select>`

- Always a visible `<label>` (select may use `hide-label`, which keeps it for screen readers), optional
  hint, and the server error from `$errors` underneath in `error` colour, linked with `aria-describedby`
  and `aria-invalid`.
- Height 44 px, `line-strong` border; focus = `accent` border + 3 px `accent/20` ring.
- `client-error` binds an Alpine expression for errors detected in the browser before submit.
- Inputs use 15 px text, so iOS does not zoom on focus.

### Tables

Desktop: a card with `:padding="false"`, header row on `surface-muted`, `line` dividers, row hover
`surface-muted`. **Below 768 px every table becomes a list of stacked cards** (same data, label/value
pairs), because horizontal scrolling tables are unusable on phones.

### Empty states: `<x-empty-state icon title>`

Centred icon in a soft circle, serif title, one sentence, and at most one primary action. Distinguish
"nothing yet" from "no results for these filters" (offer "Clear filters").

### Skeletons: `<x-skeleton class="h-4 w-2/3" />`

`surface-muted` blocks that pulse. Use them where content will appear shortly (e.g. the text preview while
a material is processing), `aria-hidden`, with a visually hidden "Loading" text nearby.

### Toasts: `<x-toasts />` (already in the base layout)

Bottom-right on desktop, bottom-centre on mobile; `surface` + `shadow-popover`; auto-dismiss after 5 s;
`aria-live="polite"`. Server side: `->with('toast', ['type' => 'success', 'message' => '...'])` (types
`success`, `error`, `info`); `session('status')` also shows as success. Client side: `window.toast('Saved.')`.

### Modals: `<x-modal name title description>`

Centred dialog (bottom sheet on mobile), `overlay` backdrop, `shadow-popover`. Focus is trapped and
returned, Esc and backdrop close it, page scroll is locked. Open with
`$dispatch('open-modal', 'name')`, close with `$dispatch('close-modal', 'name')`. Destructive confirmations
name the item and say what will be lost.

### Callouts: `<x-callout tone icon title>`

Inline notice in a page (not a toast): processing in progress, extraction failed, text truncated,
upload limit reached.

### Pagination

`resources/views/pagination/default.blade.php` (set as the default view): Previous / page numbers / Next,
40 px targets that grow to 44 px on touch screens, `aria-current="page"`, "Showing 1–12 of 40". Below
640 px only Previous / Next are shown.

### Other

`<x-page-header title description eyebrow back>` (page title row with an actions slot), `<x-logo>`
(logo mark + "StudyMate"), `<x-logo-mark>` (the accent square with the book icon alone, `aria-hidden`),
`<x-theme-toggle>`, `<x-nav-item>`.

### Tooltips: `<x-tooltip text side>`

Wraps one control (`side` = `bottom`, `bottom-end` or `right`). Shows a small `surface` label with
`shadow-popover` on hover (after 300 ms) and on keyboard focus; hidden on touch screens. The label is
`aria-hidden`: the wrapped control must carry its own `aria-label`. Use it for icon-only buttons.

### Tabs: `<x-tabs label active :tabs>`

Link tabs: each tab has its own URL (`?tab=summary`), so it works without JavaScript and survives a
reload. The active tab has `aria-current="page"`, an `accent` underline and an `accent-text` icon; an
optional `count` shows as a small muted pill. Below `md` the row scrolls sideways (no scrollbar) and starts
with the active tab in view. Android: a `ScrollableTabRow` with the same labels.

### AI Study Lab components

- **`<x-ai-generate-button :disabled>`**: the filled primary button for "Generate summary" / "Generate
  flashcards". Inside a form with `x-data="{ busy: false }"` and `@submit="busy = true"`, it disables itself
  and shows a spinner + "Generating..." while the request runs.
- **`<x-ai-disclaimer type :id label>`**: footer line on every AI result: sparkles icon + "AI can make
  mistakes. Check important facts against your material." (`text-xs text-ink-muted`) and a quiet
  "Report an issue" link button (flag icon) that opens the report modal for that summary, flashcard or
  topic. Never louder than this: no warning colours.
- **States of an AI result** (`materials/partials/ai-*.blade.php`), in this order:
  1. *Material not ready*: muted empty state "Not available for this material yet".
  2. *Never generated*: `x-empty-state` with what will be generated, the generate button (and a count
     `x-select` for flashcards, 5–30) and a one-line quota hint: "Uses 1 AI request · 37 of 40 left today".
  3. *Generating*: skeleton lines in a card with "Generating summary..." (`aria-live="polite"`); the page
     polls the status and reloads when it changes.
  4. *Failed*: `x-callout tone="danger"` with the friendly message and **Try again**. If an older result
     exists it stays visible under a "Regenerating didn't work" callout.
  5. *Ready*: the content, a header line "Generated 5 minutes ago · model", a **Regenerate** secondary
     button (confirm modal, because it replaces the old result and uses quota), and the disclaimer.
  6. *Partial input*: an `info` callout "Only part of this material was used ... first X of Y characters".
- **Summary**: paragraphs in the serif body size, then topic badges (`accent` tone). **Key points**: a
  checklist with accent ticks. **Key terms**: a definition list (`dt` medium ink, `dd` muted).

### Flashcard deck (study mode)

One card at a time inside a card: header (title, "8 cards · generated ... · model", Shuffle, Regenerate),
a progress line "3 / 8" with a thin `accent` bar, the card (18 rem tall, 20 rem from `sm`, `surface` front with a
"Question" label and topic badge, `surface-muted` back with an `accent` border and an "Answer" label),
then Previous / Flip / Next and a keyboard hint (`kbd`). A collapsible "Show all N cards" list follows.

- **Keyboard**: Space flips (when a button or link has focus, Space activates that control instead; Enter
  on the focused card flips it too), ← / → previous / next. Ignored
  while typing in a field or when a modal is open.
- **Pointer**: click or tap the card to flip. The separate Flip button is hidden on phones (tap the card).
- **Screen readers**: the card is a `button` whose `aria-label` says which side is shown; the hidden side
  is `aria-hidden`. A polite `aria-live` region reads "Card 3 of 8. Question: ..." on navigation and
  "Answer: ..." on flip. Shuffle is a toggle with `aria-pressed`.
- Shuffle uses Fisher-Yates and restarts at card 1; pressing it again restores the original order.
- **Motion exception**: the flip is a 300 ms Y-rotation (`perspective-distant`, `transform-3d`,
  `backface-hidden`). It is the only rotation in the product, and with reduced motion it becomes an instant
  swap. Android: `graphicsLayer { rotationY }` with the same 300 ms and `cameraDistance`.

### Quiz components

- **`<x-progress-bar :value>`**: thin `accent` bar on `surface-muted` for a percentage. It is `aria-hidden`:
  always print the value as text next to it ("3 of 5 · 60%").
- **`<x-ai-report-button type :id label>`**: the "Report an issue" link alone (one per question on the result
  page). `<x-report-ai-modal />` is the matching dialog; put it once on every page that uses the button or
  `<x-ai-disclaimer report-type>`. Without `report-type` the disclaimer shows only the note.
- **Quiz setup** (material page, Quiz tab): card with three `x-select` (questions, difficulty, topic),
  `x-ai-generate-button` and the quota hint; below it the list of quizzes made from the material. A failed quiz
  stays in the list with its reason, **Try again** and **Remove**.
- **Taking a quiz** (`quizPlayer` in `app.js`), content width `max-w-2xl`, three screens:
  1. *Instructions*: facts as a definition list, short rules, **Start quiz** (`lg`), last attempts.
  2. *Question*: "4 / 15" + progress line, serif question, four option rows (number in a circle; selected =
     `accent` border, `accent-soft` fill and filled number). Previous / Next; Next reads **Skip** while the
     question has no answer. "Clear answer" removes a choice. Optional countdown at the top right
     (`error` colour in the last minute).
  3. *Review*: every question with "Answered" / "Not answered" (`success` / `warning` badge); select one to go
     back. **Submit quiz** opens a confirmation modal that names the number of unanswered questions.
  - Keyboard: 1–4 choose, Enter confirms (only with an answer), ← / → move. Options are native radio buttons.
    Focus moves to the heading of each new screen. Leaving with answers asks for confirmation.
  - A failed submission keeps the answers on the page and can be sent again.
- **Result page**: score in the serif at `text-6xl`, percentage, time; topic breakdown as bars with text; review
  cards with filters All / Incorrect / Skipped (`aria-pressed`). Correct option = `success` pair + "Correct
  answer", wrong choice = `error` pair + "Your answer": always icon and text, never colour alone.
- Correct answers must never be printed on a page before the attempt is submitted, not even hidden.

### Study Lab page (`/study-lab`)

Four stat cards (Summaries, Flashcard sets, Flashcards, AI requests left) and two lists, one row per
material with a generated summary or flashcard set, linking back to the matching tab of the material.
Empty state "Nothing generated yet" with a link to Materials.

### CSS pitfall: `hidden` vs `inline-flex`

In the built CSS `.inline-flex` comes **after** `.hidden`, so adding `hidden` (or `lg:hidden`) to a
component whose root is `inline-flex` (`x-button`, `x-logo`, `x-badge`, `x-tooltip`) does **not** hide
it. Put responsive display classes on a plain wrapper `<div>` instead.

---

## 8. Accessibility checklist

- Every input has a label; errors are announced (`aria-invalid`, `aria-describedby`).
- One visible focus style for every focusable element: 2 px `accent` outline, 2 px offset.
- Keyboard: everything reachable with Tab; menus, drawer and modals close with Esc; a "Skip to content"
  link is the first focusable element.
- Touch targets at least 44 × 44 px on touch devices.
- Text contrast at least AA (see §1); never colour alone. Status badges always have a text label.
- Headings in order (one `h1` per page); landmarks `header`, `nav`, `main`.
- Reduced motion respected (§5).

---

## 9. Rules for contributors (and AI agents)

1. **Use the components and tokens.** No raw hex, no Tailwind default palette colours, no inline styles
   for anything a token covers, no one-off button or card markup.
2. New UI need → new or extended component in `resources/views/components`, documented here.
3. New token → add it to both themes in `app.css`, to `@theme inline`, and to the table in §1, with its
   contrast checked.
4. Output in Blade is always escaped (`{{ }}`). The only `{!! !!}` is `<x-icon>` (§6).
5. Check every screen at 375 px wide and in dark mode before calling it done.
