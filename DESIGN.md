# DESIGN.md: Core-Flow Store

> Design Read: Operational Retail & Warehouse Ledger App for store admin, procurement, warehouse, and cashier staff, in a Neo-Brutalist Warm Paper & Ink style, dial ENERGY 2 / RHYTHM 2 / MOTION 1.

## Dials

- **ENERGY 2 (Balanced Bold):** Heavy 2px-3px ink borders, hard offset shadows (`4px 4px 0`), and condensed display headings give operational forms and ledger tables clear boundaries without neon glows or gradients.
- **RHYTHM 2 (Consistent Shell, Varied Screens):** The persistent topbar and sidebar keep navigation predictable across shifts, while each workspace adapts its composition to the task (KPI summary + operational shortcuts on `index.php`, two-column POS grid on `pos.php`, draft queue + PO history on `pengadaan.php`, partial receipt ledger on `penerimaan.php`).
- **MOTION 1 (Hover, Active & Focus States Only):** Immediate micro-shifts on hover/active and high-contrast focus outlines. No continuous pulsing dots, floating cards, or looping animations. Respects `prefers-reduced-motion: reduce`.

## Color Palette (Core + 1 Primary Accent)

- **Core Base (Warm Paper):** `--color-paper` (`oklch(92% 0.045 50)`), `--color-paper-2`, `--color-paper-3`. Keeps long cashier and warehouse shifts easier on the eyes than stark `#ffffff`.
- **Core Ink:** `--color-ink` (`oklch(18% 0.080 20)`), `--color-ink-2`, `--color-muted` (`oklch(38% 0.05 30)`, verified >= 5.7:1 contrast across all paper layers).
- **Primary Accent (Mustard):** `--color-accent` (`oklch(86% 0.18 95)`) used strictly for the brand highlight, active nav state, primary submit buttons, and success feedback cards.
- **Secondary Signal (Oxblood):** `--color-accent-2` (`oklch(40% 0.21 25)`) reserved for danger actions, focus rings, low-stock/outflow warnings, and the checkout summary panel.
- **Semantic Status Tokens:**
  - Inflow / Active: `#bbf7d0` background / `#14532d` text (7.52:1)
  - Outflow / Error: `#fecdd3` background / `#881337` text (6.78:1)
  - Pending: `#fed7aa` background / `#7c2d12` text (6.92:1)
  - Inline text on paper: `--color-inflow-ink` (`#14532d`, 7.14:1) and `--color-pending-ink` (`#7c2d12`, 7.34:1)

## Typography

- **Display (`Big Shoulders Display`):** Condensed uppercase headings and buttons for quick scanning across dense retail workflows.
- **Body (`DM Sans`):** Readable labels, table cells, and form text.
- **Monospace (`JetBrains Mono`):** Used specifically for tabular alignment of IDs (`#15`), Rupiah currency, stock counts, and timestamps, not as decorative terminal styling.

## Anti-Slop Constraints

- **Copywriting:** Direct operational Indonesian (concise, no corporate filler, no em dashes).
- **Icons & Decoration:** No emojis in navigation, buttons, or alerts. No decorative left border stripes, no pulsing dots, and no `->` arrows on standard submit buttons.
- **Accessibility & Mobile:** Native `<button>` for actions, `<a href>` for navigation, explicit `<label for>` bindings, visible `:focus-visible` outlines, >= 44px touch targets, and a collapsible mobile navigation menu below `992px`.
