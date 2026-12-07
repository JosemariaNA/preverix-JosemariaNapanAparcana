---
name: "PREVERIX — B2B Commercial Intelligence"
description: "Authoritative, high-clarity enterprise intelligence design system built for structured B2B account dossiers, evidence traceability, and immutable version auditing."
---

## Overview

PREVERIX is a B2B commercial intelligence engine designed for industrial and mining supply chains. The interface prioritizes **auditability, scannability, and structural clarity** over decorative flair. Because analysts and commercial leads inspect dense organizational hierarchies, multi-version claims, and source citations (`INV-1` through `INV-8`), the visual language adopts a **Corporate / Modern** precision aesthetic: crisp cool-alabaster surfaces, a deep slate-navy command header, restrained tonal elevation, and a strict semantic badge taxonomy so users can distinguish verified facts, AI inferences, pending conflicts, and simulated records at a single glance.

## Colors

The palette anchors on **Deep Slate Navy** (`#0F2942`) for primary navigation and authority, paired with **Deep Teal** (`#00696D`) for verified evidence and active states. **Royal Violet** (`#5B00C5` / `#F7EDFF`) is reserved exclusively for AI-suggested inferences (`PREVERIX`), **Indigo** (`#5148D7`) for `SIMULADO` test markers, **Warm Amber** (`#9B4500`) for pending or conflicting reviews, and **Crimson** (`#B91C1C`) for errors. Color never acts as the sole signal—every status pill pairs hue with a crisp inline SVG icon and explicit label.

```yaml
colors:
  primary: "#001428"
  on-primary: "#FFFFFF"
  primary-container: "#0F2942"
  on-primary-container: "#D1E4FF"
  secondary: "#00696D"
  on-secondary: "#FFFFFF"
  secondary-container: "#BDFCFF"
  on-secondary-container: "#003739"
  tertiary: "#5B00C5"
  on-tertiary: "#FFFFFF"
  tertiary-container: "#F7EDFF"
  on-tertiary-container: "#250059"
  error: "#B91C1C"
  on-error: "#FFFFFF"
  error-container: "#FFDAD6"
  on-error-container: "#690005"
  warning: "#9B4500"
  on-warning: "#FFFFFF"
  warning-container: "#FFEDE5"
  on-warning-container: "#532200"
  success: "#006D30"
  on-success: "#FFFFFF"
  success-container: "#C5FFCA"
  on-success-container: "#003916"
  simulado: "#5148D7"
  on-simulado: "#FFFFFF"
  simulado-container: "#F2EFFF"
  on-simulado-container: "#1F00A4"
  background: "#F8F9FF"
  on-background: "#0D1C2E"
  surface: "#F8F9FF"
  surface-container-lowest: "#FFFFFF"
  surface-container-low: "#EFF4FF"
  surface-container: "#E6EEFF"
  surface-container-high: "#DCE9FF"
  on-surface: "#0D1C2E"
  surface-variant: "#E0E2EA"
  on-surface-variant: "#43474D"
  outline: "#74777E"
  outline-variant: "#C3C6CE"
  inverse-surface: "#233144"
  inverse-on-surface: "#EAF1FF"
```

## Typography

**Alata** provides geometric clarity for page titles and section headers, while **Instrument Sans** delivers high x-height legibility for dense forms, tables, and evidence cards. **Spline Sans Mono** is used for entity IDs, invariant codes (`INV-1`–`INV-8`), source URLs, timestamps, and tabular version numbers (`tabular-nums`).

Icons: Inline SVG

```yaml
typography:
  display-md:
    fontFamily: "Alata"
    fontSize: 34px
    fontWeight: 400
    lineHeight: 42px
    letterSpacing: -0.5px
  display-md-mobile:
    fontFamily: "Alata"
    fontSize: 26px
    fontWeight: 400
    lineHeight: 34px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Alata"
    fontSize: 26px
    fontWeight: 400
    lineHeight: 34px
    letterSpacing: -0.25px
  headline-md:
    fontFamily: "Alata"
    fontSize: 20px
    fontWeight: 400
    lineHeight: 28px
    letterSpacing: 0px
  title-lg:
    fontFamily: "Instrument Sans"
    fontSize: 18px
    fontWeight: 600
    lineHeight: 26px
    letterSpacing: 0px
  title-md:
    fontFamily: "Instrument Sans"
    fontSize: 15px
    fontWeight: 600
    lineHeight: 22px
    letterSpacing: 0px
  body-md:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 20px
    letterSpacing: 0px
  body-sm:
    fontFamily: "Instrument Sans"
    fontSize: 13px
    fontWeight: 400
    lineHeight: 18px
    letterSpacing: 0px
  label-lg:
    fontFamily: "Instrument Sans"
    fontSize: 13px
    fontWeight: 600
    lineHeight: 18px
    letterSpacing: 0.1px
  label-sm:
    fontFamily: "Instrument Sans"
    fontSize: 11px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.3px
  mono-sm:
    fontFamily: "Spline Sans Mono"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0px
  mono-xs:
    fontFamily: "Spline Sans Mono"
    fontSize: 11px
    fontWeight: 400
    lineHeight: 15px
    letterSpacing: 0px
```

## Layout & Spacing

Desktop views (`1280px+`) use a **12-column fluid grid** inside a centered max-width container (`max-w-7xl`, `1280px`) with `24px` page margins and `20px`–`24px` grid gutters. Primary workspace views pair a `7` or `8` column main workspace with a `5` or `4` column contextual rail (e.g., commercial milestones on P1, live version feed on P4). Directory collections use balanced 2-column grids (`grid-cols-1 lg:grid-cols-2`) with equal-height stretched cards. On mobile viewports (`<768px`), multi-column grids collapse cleanly to single-column stacks with `16px` gutters.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 16px
  gutter-lg: 24px
  gutter-xl: 32px
  section: 40px
  page-margin: 24px
```

## Elevation & Depth

Hierarchy relies on **tonal surface layering** paired with **crisp 1px `outline-variant` hairlines** rather than heavy drop shadows. The page canvas sits on `surface` (`#F8F9FF`), primary cards sit on `surface-container-lowest` (`#FFFFFF`) with a subtle `1px` border and minimal `shadow-sm`, and nested evidence or metadata blocks step softly onto `surface-container-low` (`#EFF4FF`) or semantic tinted containers (`tertiary-container` with a dashed `tertiary` border exclusively for AI-inferred `PREVERIX` blocks).

## Shapes

Corners are crisp and structured—never overly bubbly. Cards and panels use `12px` (`md`), inputs and buttons use `8px` (`DEFAULT`), and status badges/chips use `6px` (`sm`) or `full` pills for compact counts, keeping nested radii stepped down cleanly.

```yaml
rounded:
  sm: 6px
  DEFAULT: 8px
  md: 12px
  lg: 16px
  full: 9999px
```

## Motion & Micro-interaction

Transitions are crisp, functional, and restrained (`120ms`–`180ms` `ease-out`) on interactive controls (hover backgrounds, border highlights, tab switches). Nothing loops or animates layout geometry.

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 180ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
```

## Voice & Content Strategy

Copy is **Spanish (es-PE / B2B corporate)**, precise, and audit-oriented. Domain terms (`Expediente`, `Cargo`, `Persona vinculada`, `Vínculo`, `Afirmación`, `Fuente documental`, `Versión vigente`, `Versión histórica`, `SIMULADO`, `INV-1`–`INV-8`) are preserved verbatim. Action labels use clear verb phrases (`Registrar afirmación en base de datos`, `Ver detalle con evidencia (P3)`, `Corregir creando nueva versión`). Dates follow `YYYY-MM-DD` or `DD/MM/YYYY` with `tabular-nums`.

## Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Badge** → `@components/badge.html` — `badge-numeric`, `badge-dot`
- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Input Field** → `@components/input-field.html` — `input-field-text`, `input-field-icon`
- **Table** → `@components/table.html` — `table-standard`, `table-interactive`, `table-selectable`
