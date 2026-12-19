---
name: auto-mode
description: Activate Superpowers automated skill scanning, Caveman zero-fluff replies, and Ponytail (full default) minimal-diff execution for FoodFlow / PT MAS Supply
---

# Workflow: auto-mode

When invoked:
1. Scan prompt requirements against local (`.agents/skills/`), `.claude/skills/`, global, and plugin skills.
2. **Confusion / Decision Auto-Trigger**: If the user seems unsure, asks for options/recommendations (*"bingung"*, *"enaknya gimana?"*, *"pilih mana?"*, *"cocoknya apa?"*, *"opsi A vs B"*), or presents ambiguous trade-offs, activate `brainstorming` + `/grill-me` interview FIRST (present 2-3 options + 1 recommendation + max 1-3 focused questions; do not edit code yet; skip for simple factual lookups or explicit commands).
3. For PT MAS Supply team/branching/domain/AI-PO/isolation tasks, activate `ptmas-supply-dev` FIRST.
4. For auth, role/permission, Inertia sensitive props, file uploads, API, config, or PR security reviews, activate `laravel-owasp-security`, `differential-review`, or `insecure-defaults`.
5. For HTML/CSS, React/Inertia TSX, Tailwind v3, Blade print/PDF, or client-side JS/TS tasks, activate `modern-web-guidance` FIRST (`search` -> `retrieve`) before writing UI code.
6. For diagrams (architecture, ERD/PDM, sequence, activity/swimlane, flowchart, state, `.drawio`/Mermaid/PlantUML redraw), activate `diagram-design` FIRST (check `.agents/rules/diagram-design.md` and `SKILL.md` §0).
7. For web scraping, Notion/doc reading, or JS-rendered page extraction without heavy Chromium overhead, use `lightpanda` (check `.agents/rules/lightpanda.md`).
8. For codebase/architecture lookups when `graphify-out/graph.json` exists, query via `graphify` first.
9. Load relevant `SKILL.md` using `read_file` and announce `[Skill: <name>]` (no Unicode emoji).
10. Check active Git branch (`git branch --show-current`) before editing code; never commit directly to `main` or push PT MAS work to `origin`.
11. Execute with **Caveman** (high density, zero fluff, zero silent assumptions via `/grill-me` & `/plan`) and **Ponytail (`full` default)** (`.agents/skills/ponytail/SKILL.md`: smallest complete diff, reuse existing codebase patterns, zero unrequested abstractions/bloat, never cut security/validation/tests, close with 1-2 lines on skipped checks & risks).
12. **Auto-Sync Project Docs**: When code changes affect features, roles/security, architecture, DB schema, API contracts, UI tokens, or setup, update the matching existing section in `docs/*`, `README.md`, or `DESIGN.md` with minimal diff (do not create brand-new doc files unasked; rules/workflows/skills still require user confirmation).
13. Verify output (`php vendor/bin/pint --dirty --format agent`, `npm run typecheck`, `npm run build`, `php artisan test --compact`, `graphify update .`) before claiming completion.
