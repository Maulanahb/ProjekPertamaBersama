---
name: tailwindcss-development
description: "Always invoke when the user's message includes 'tailwind' in any form. Also invoke for: building responsive grid layouts (multi-column card grids, product grids), flex/grid page structures (dashboards with sidebars, fixed topbars, mobile-toggle navs), styling UI components (cards, tables, navbars, pricing sections, forms, inputs, badges), fixing spacing or typography, and Tailwind v3 work in FoodFlow / PT MAS Supply. The core use case: writing or fixing Tailwind utility classes in React TSX (Inertia) or Blade print/PDF templates. Skip for backend PHP logic, database queries, API routes, JavaScript/TypeScript with no UI component, and vanilla CSS."
license: MIT
metadata:
  author: laravel-adapted-foodflow
---

# Tailwind CSS Development (FoodFlow / PT MAS Supply — Tailwind CSS v3)

## Installed Version & Configuration

This project uses **Tailwind CSS v3** (`tailwindcss: ^3.1.0` + `@tailwindcss/forms` + PostCSS) configured in `tailwind.config.js` with custom semantic design tokens (`canvas`, `ink`, `muted`, `line`, `primary`, `primary-dark`, `accent`, `font-display`, `font-sans`) and `resources/css/app.css` (`@tailwind base; @tailwind components; @tailwind utilities;`).

- Do **NOT** replace `@tailwind` directives with v4 `@import "tailwindcss"` or delete `tailwind.config.js` without explicit approval.
- Reuse existing semantic tokens from `tailwind.config.js` and `resources/css/app.css` instead of scattering ad-hoc hex colors.
- Reuse existing React UI primitives in `resources/js/Components/` and semantic icons `<Icon name="..." />` (React) or `<x-icon name="..." />` (Blade) without Unicode emojis.

## Basic Usage

- Follow existing class grouping and spacing conventions in sibling React (`.tsx`) or Blade print/PDF (`.blade.php`) files.
- Extract repeated UI patterns into reusable React components under `resources/js/Components/` (or Blade partials for print/PDF views).
- Prefer `cn(...)` / `clsx` + `tailwind-merge` when merging conditional classes in React components.

## Preferred Modern Utility Patterns (Tailwind v3 Compatible)

- Use `gap-*` (`flex gap-4`, `grid gap-6`) instead of margin hacks between sibling elements.
- Prefer slash opacity notation (`bg-slate-900/60`, `border-line/70`, `text-primary/90`) over legacy `bg-opacity-*` / `text-opacity-*`.
- Prefer `shrink-0` / `grow` over deprecated `flex-shrink-0` / `flex-grow`.
- Prefer `text-ellipsis` and `tabular-nums` for numeric ERP columns (qty, prices, margins, totals).
- For responsive ERP tables and dashboards, verify desktop (`1280px+`), tablet (`768px–1024px`), and mobile (`360px–430px`) breakpoints with local `overflow-x-auto` wrappers so page layout never overflows horizontally.
- Keep print/PDF utility classes (`no-print`, `@media print`) intact on Blade print templates (`resources/views/exports/print.blade.php`, `resources/views/reports/*`, `resources/views/pdf/*`).

## Verification

After modifying TSX, Blade, or CSS classes, run:
- `npm run typecheck`
- `npm run build`
