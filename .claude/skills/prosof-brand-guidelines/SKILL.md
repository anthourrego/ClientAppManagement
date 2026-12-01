---
name: prosof-brand-guidelines
description: "Apply when creating, modifying, or reviewing Prosof's visual interface, styles, typography, colors, or logo assets. Follow the official Prosof identity manual."
---

# Prosof brand guidelines

## Authority and scope

- Treat the user-provided **Prosof - Manual de identidad.pdf** as the official source for logo use, color, typography, and brand applications. It takes precedence over inferred conventions or older project styling.
- For details not specified here, consult the manual and its diagrams instead of guessing. In particular, preserve the proportions and clear space shown there; do not invent measurements.
- The manual governs brand expression. Existing application styles may still define implementation details needed for usability, accessibility, and the light/dark themes, but do not present those choices as official brand rules.
- Reuse approved project assets, including `public/img/prosof-logo.webp`, when suitable. Do not create a replacement logo or alter an approved asset.

## Brand colors

- The manual's palette is:
  - Lime: `#A8D42E`
  - Gray: `#808080`
  - Olive: `#79A52B`
  - Leaf: `#8DBA38`
- Keep these values exact when using the official palette. Do not assign new semantic roles to colors unless the manual or an approved design specifies them.
- Prefer the existing CSS custom properties in `resources/css/app.css` so the application remains consistent. A project-specific UI color not listed in the manual is an implementation choice, not an additional official brand color.
- Maintain readable contrast. Do not sacrifice accessibility by placing low-contrast brand colors on unsuitable backgrounds; use existing neutral or accessible UI treatments where needed.

## Typography

- Petala Pro is reserved for the brand name; use the approved logo asset for the logotype rather than recreating it with a substitute font.
- Use Manrope for taglines and highlighted text/headings, in keeping with the manual and existing `--font-display` implementation.
- Use Open Sans for body copy, consistent with the manual and existing `--font-sans` implementation.
- Do not substitute or add fonts without checking the manual and available licensed project assets.

## Logo

- Use the manual's approved primary logo and tagline treatment where appropriate. The symbol-only version is an approved responsive option where space requires it; do not create other variants.
- Preserve the logo's original proportions and the clear space specified in the manual.
- Never crop, stretch, distort, asymmetrically deform, rotate, add shadows to, recolor with unapproved colors, or use an incomplete brand name in the logo.
- Follow the manual's guidance for digital, print, and large-format applications. Do not infer technical specifications that are not provided.

## Interface implementation

- Reuse existing CSS custom properties and component styles rather than introducing duplicate hard-coded brand values.
- Use the compact `.hero` heading for modules, including future modules, to prioritize space for their content. Reserve `.hero--summary` for the larger welcome heading on the Resumen dashboard.
- Keep branding changes scoped to the requested interface and avoid changing application behavior as part of visual work.
- Preserve readable contrast, visible focus states, and the current light/dark theme behavior.
- If an asset, font, or brand usage rule is unclear or unavailable, consult the manual or ask for an approved reference rather than inventing one.
