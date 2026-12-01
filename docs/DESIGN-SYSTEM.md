# Liquid Glass design system

An original, framework-free design system inspired by the Apple macOS visual language. Files: `public/assets/dae/glass.css`, `glass.js`, `theme.js`. Live style guide: **`/ops/design-system`** (staff sign-in required).

## Principles

- **Glass for chrome, solid for data.** Sidebars, top bars, menus, modals and toasts are translucent with background blur. Tables, forms, applicant data, findings and reports always sit on solid, high-contrast surfaces.
- **System typography.** San Francisco on Apple devices, Segoe UI on Windows, with a clear size scale (28 / 22 / 17 / 15 / 13 / 12).
- **Restrained colour.** Neutral greys with a single blue accent. Status colours always carry the same meaning: Requested = red, Ongoing = amber, Completed = green, Invited = grey, record found = red flag.
- **Calm motion.** Short, eased transitions, switched off when the device asks for reduced motion.
- **Light and dark.** Follows the device by default; users can pin Light or Dark.
- **Accessible.** Visible focus rings, skip link, labelled controls, keyboard-operable menus and dialogs; WCAG 2.1 AA contrast as the target.
- **No inline code.** A strict Content Security Policy blocks inline scripts and styles, so behaviour comes from `data-*` hooks in `glass.js` and styles from classes.

## Tokens (CSS custom properties)

| Group | Tokens |
|---|---|
| Typography | `--font-sans`, `--font-display`, `--font-mono`, `--fs-xs` … `--fs-3xl` |
| Surfaces | `--surface`, `--surface-2` (solid); `--glass`, `--glass-strong`, `--blur` (translucent) |
| Text | `--ink`, `--ink-2`, `--muted`, `--faint` |
| Accent & status | `--accent`, `--success`, `--warning`, `--danger`, `--info`, each with `-soft` |
| Shape & depth | `--r-xs` … `--r-xl`, `--shadow-sm/md/lg`, `--focus` |
| Motion | `--ease`, `--dur-fast`, `--dur`, `--dur-slow` |

## Shells

| Layout component | Used by | Character |
|---|---|---|
| `x-layouts.ops` | Operations Console | Collapsible glass sidebar, sticky glass top bar, dense content |
| `x-layouts.portal` | Client Portal | Floating glass top navigation, simpler and more spacious |
| `x-layouts.applicant` | Applicant form | Centred glass card, progress bar and step chips, mobile-first |
| `x-layouts.auth` | Sign-in screens | Centred glass card |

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
