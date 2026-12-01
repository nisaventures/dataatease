# Liquid Glass design system

An original, framework-free design system inspired by the Apple macOS visual language. Files: `public/assets/dae/glass.css`, `glass.js`, `theme.js`. Live style guide: **`/ops/design-system`** (staff sign-in required).

## Brand parity with dataatease.com

The platform uses the same visual identity as the public website, so moving from the marketing site to the Client Portal feels like one product:

| Element | Value |
|---|---|
| Brand gradient | `#FF5757 → #D4418E → #9B27B0` (135°), with a soft magenta glow |
| Typeface | Inter (self-hosted in `public/assets/dae/fonts`, SIL Open Font License) |
| Default appearance | **Dark** (`#080808`), with a Light mode (`#F7F6F4`); same knob toggle and the same `dae-theme` saved preference as the website |
| Background | Soft three-point colour mesh (magenta, violet, coral) |
| Logo | Padlock with fingerprint and keyhole; wordmark "DATA @ EASE" with a gradient @ (`<x-brand>`). The sign-in pages use the animated hero logo (`<x-logo-animated>`) |
| Cards | Translucent glass (`rgba(255,255,255,.055)`), 18px radius, fine border, magenta border and 3px lift on hover |
| Buttons | Primary: gradient with glow. Secondary: translucent glass with border |
| Form fields | Small uppercase labels, translucent inputs, magenta focus ring |
| Eyebrow labels | 12px uppercase magenta section labels (`.eyebrow`) |

## Principles (Apple Human Interface Guidelines)

- **Clarity.** Text is always legible. Where the website uses very dim greys (`#4A5468` on black, about 2.6:1), the platform uses brighter equivalents so every text colour meets **WCAG 2.1 AA** (4.5:1 or better): body text 13.9:1, secondary text 8.4:1, tertiary text 5.2:1 in dark mode.
- **Deference.** Glass and blur are used for chrome (navigation, menus, dialogs, cards). Tables, applicant data, findings and reports sit on **solid** surfaces.
- **Depth.** Layered translucency, soft shadows and the brand mesh give hierarchy without clutter.
- **Consistency.** Status colours always mean the same thing: Requested = red, Ongoing = amber, Completed = green, Invited = grey, record found = red flag. They are never used for decoration.
- **Accessibility.** Visible focus rings, skip link, labelled controls, keyboard-operable menus and dialogs, 44px+ touch targets on phones, `prefers-reduced-motion` stops all animation (including the animated logo).
- **No inline code.** A strict Content Security Policy blocks inline scripts and styles, so behaviour comes from `data-*` hooks in `glass.js` and styles from classes.

## Shells

| Layout component | Used by | Character |
|---|---|---|
| `x-layouts.ops` | Operations Console | Collapsible glass sidebar, sticky glass top bar, dense content |
| `x-layouts.portal` | Client Portal | Full-width glass top bar like the website, simpler and more spacious |
| `x-layouts.applicant` | Applicant form | Centred glass card, progress bar and step chips, mobile-first |
| `x-layouts.auth` | Sign-in screens | Website hero layout: animated logo and headline beside a glass sign-in card |

## Components

| Component | Markup |
|---|---|
| Buttons | `.btn`, `.btn-primary`, `.btn-ghost`, `.btn-danger`, `.btn-sm`, `.btn-lg`, `.btn-icon`, `.is-loading` |
| Form field | `<x-field name label type hint required />` (text, email, password with show/hide, select, textarea) |
| Status badge | `<x-status-badge status="ongoing" />` |
| Icon | `<x-icon name="shield" />` (original line icons; see the component for names) |
| Card / stat | `.card`, `.card-header`, `.card-body`, `.stat`, `.stat-value` |
| Table | `.table-wrap` > `.table-toolbar` + `.table-scroll` > `table.table` |
| Tabs | `[role=tablist]` > `.tab[role=tab][aria-controls]` + `.tab-panel` |
| Dropdown menu | `.dropdown` > `[data-dropdown-toggle]` + `.menu.glass` |
| Modal | `<dialog class="modal">`, opened with `[data-modal-open=id]` |
| Toast | `DAE.toast('Saved', 'success')` or flashed `status` |
| Alerts | `.alert.alert-success / -danger / -warning / -info` |
| Applicant stepper | `.stepper`, `.stepper-bar`, `.step-chip.is-done / .is-current` |
| Misc | `.avatar`, `.empty`, `.timeline`, `.segmented`, `.badge`, `.flag`, `.code-grid` |
