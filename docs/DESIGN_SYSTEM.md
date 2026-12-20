# Phase 5 visual foundation

The public page gives visitors a catalog status and a clear staff entrance.
The company name is plain text. The line drawing of rolled material is
decorative and conveys no specification. The palette is provisional while
client photography and branding are pending.

| Role | Color |
| --- | --- |
| Page background | `#F8F9F5` |
| Panel surfaces | `#FFFFFF` |
| Headings | `#152C26` |
| Primary action and accent | `#215C46` |
| Secondary text | `#4C6058` |
| Dividers | `#D5DED6` |

The public layout uses locally built Instrument Sans in weights 400, 500 and
600. Body text is 18px, navigation and footer text 14px, and the main heading
scales between 44px and 92px. Content occupies 88% of the viewport up to
76rem. Spacing follows a 4px scale with 16, 24, 32 and 48px gaps.
The public button has an 8px radius and a 44px minimum height. It uses a
green outline, switches to white on green on hover, and has an offset
keyboard focus ring. The public layout uses no shadows or motion.

## Admin dashboard visual revision 01

The administration panel keeps Filament controls, Inter Variable and
Heroicons. The layered mark identifies the admin workspace and leaves the
public site and client logo settings unchanged. The theme lives in
`resources/css/filament/admin/theme.css`. Dashboard-specific styles live
in `overview.css`. Build both with `npm.cmd run build` in the project root.

| Role | Color or treatment |
| --- | --- |
| Main canvas, cards and borders | `#F6F8FB`, `#FFFFFF`, `#E2E7EE` |
| Primary and secondary text | `#1A2432`, `#576579` |
| Primary action, hover and focus | `#215C46`, `#164633`, `#16674E` |
| Input boundary and invalid state | `#8995A5`, `#BF3040` |
| Product, category, inquiry and new inquiry cards | `#EAE6FF`, `#DAF4E8`, `#DFEDFF`, `#FFE8D8` |
| Success, warning, information and destructive actions | `#116142`, `#895104`, `#23589B`, `#B52436` |
| Quote request and general inquiry chart | `#8873DF`, `#58BDA1` with text labels, counts and percentages |

Use 24–28px page headings, 17px section headings, 14px body text,
12–13px secondary labels and 26–31px metric values. Use 10px control
radii, 16px panel radii, a 4px spacing scale and 16–24px panel padding.
Cards use a fine border and two low-opacity shadows. Reserve larger
shadows for overlays. Use 42px primary controls and 44px mobile controls.
Hover and press feedback takes 120–150ms. Sidebar transitions take 220ms.
Honor the reduced-motion preference. Keep text labels alongside status colors.

The desktop sidebar is 240px wide and collapses to an icon rail. Below
1024px, Filament provides the drawer. Activity switches display the existing
received, added and updated lists. All chart values come directly from
`DashboardStats`. The empty chart has a neutral track and a zero total.
Wide tables scroll inside their own containers on smaller screens.
Keep the customer first and the copyable reference available in the inquiry list.
Forms use additional columns when the available layout supports them.

## Admin form alignment (revision 02-A)

Use the Dashboard as the reference for outer page edges. Let Filament's
`.fi-main.fi-width-7xl` provide the centered, border-box container. Its
maximum width is 100rem (1600px at the default root size), including
`clamp(20px, 2.25vw, 36px)` of padding on each side. Below 640px the
padding is 14px. Do not add a second centered wrapper to a workspace form.
Use the inner grid to control line lengths and field widths instead.

| Viewport | Sidebar | Left and right gaps | Content width | Title x |
| --- | --- | ---: | ---: | ---: |
| 1920px | Expanded | 76px | 1528px | 316px |
| 1920px | Collapsed | 160px | 1528px | 232px |
| 1440px | Expanded | 32.39px | 1135.22px | 272.39px |
| 768px | Drawer closed | 20px | 728px | 68px |
| 390px | Drawer closed | 14px | 362px | 62px |

Measure from the sidebar's right edge (240px expanded or 72px collapsed)
to the form, then from the form to the viewport's right edge. Below 1024px
the drawer reserves no width. The heading leaves 48px for its menu button.
Compare at the same zoom, viewport and sidebar state, allowing up to 2px
for rounding. Check full-width sections and submit controls as well.

Create Product uses a 3:2 split, with the gallery below. Website settings
uses two equal upper columns with social links below and a 76ch description
limit. Both switch to stacked sections below 1280px. Create Category uses
a 2:1 grid per entry from 768px up. Keep one bordered card per entry and
let the Add category action wrap beneath the title on narrow screens.
The existing edit pages retain their narrower form widths.

## Product management enhancement (revision 02-B)

Revision 02-B preserves the existing green brand identity, color tokens,
sidebar, outer `.fi-main.fi-width-7xl` margins, card geometry and input
tokens while updating Products listing, Create Product and Edit Product:

- **Products table toolbar & selection:** Search stays on the left; a
  visible `Delete selected` button sits immediately left of `Filters` on
  the right (muted destructive disabled styling at zero selections, active
  destructive `#B52436` with dynamic `(N)` count when eligible rows are
  checked). Checkboxes occupy column 1 (`padding-inline: 16px 4px`) for
  eligible rows only, scoped to the current page with an indeterminate
  header state and subtle green selected row highlight (`#EDF7F2` + 3px
  green leading border). Each eligible row exposes `[ Edit ] [ Delete ]`.
- **Sizes badges:** The visible `SKU` column is replaced by `Sizes`
  rendering pill badges (`12 × 12 in`) and an in-place `+N more` /
  `Show less` toggle (`disabledClick()` so toggling does not navigate to
  Edit). Products without sizes display `—`.
- **Available Sizes repeater & currency price:** The visible `SKU` field
  is replaced by the `Available Sizes` repeater (`[ Width ] × [ Length ]
  [ Unit ] [ Remove ]` + `+ Add another size`). The `Price` input displays
  the configured business currency label and symbol (`Price (USD)` / `$`
  or `Price (PHP)` / `₱`), or `Price (Currency unset)` with an `Unset`
  suffix until configured in Website Settings.
- **Cover Image vs. Additional Images split:** Inside `Product images`, a
  20-column desktop grid (`lg: 7 / 13`, ~35% / 65%) separates the dedicated
  `Cover Image` panel on the left from `Additional Images` on the right;
  both panels stack vertically below `1024px`.
- **Collapsible multi-product creation & bottom action bar:** Create
  Product removes `Create & create another` and wraps entries in
  collapsible numbered cards (`Product N — {Name}`), auto-collapsing
  filled prior cards on `+ Add another product` and auto-expanding cards
  with errors on submit (`novalidate` form wrapper). The full-width bottom
  bar aligns `[ Create ]` / `[ Create N products ]` and `[ Cancel ]` on
  the left with `[ + Add another product ]` pushed to the far-right edge
  (`margin-inline-start: auto`), wrapping cleanly on mobile (`390px`).
- **Delete confirmation modals:** Single (`Delete product?`) and bulk
  (`Delete N products?`) modals show red trash badges, explicit product
  names (plus scrollable thumbnails/names for bulk selections), a clear
  permanent-deletion warning, and initial safe focus on `Cancel`.

## Global modal centering & Add Category slot card (revision 02-C)

- **Global viewport modal centering:** Filament 5's default
  `.fi-modal-window-ctn` applies `sm:grid-rows-[1fr_auto_3fr]`, which
  biases standard dialogs 25% of remaining viewport height above center
  (e.g., `-130.13px` at `1440×900`). `theme.css` overrides this cleanly
  for all standard dialogs (`.fi-modal:not(.fi-modal-slide-over):not(.fi-width-screen) > .fi-modal-window-ctn`)
  with `grid-template-rows: 1fr auto 1fr; align-items: center;` and
  safe-area viewport padding, achieving `0.00px`–`0.01px` horizontal and
  vertical center deviation independent of sidebar state or scroll position
  while keeping slide-overs, drawers, dropdowns, toasts, and inline
  validation untouched. Transitions use `180ms` and honor
  `prefers-reduced-motion: reduce`.
- **Non-redundant confirmation copy:** All destructive confirmation modals
  (product single/bulk delete, category delete, unsaved category/product
  removal, and unsaved cancel) pass their specific confirmation question
  via `modalDescription()` (preventing Filament's generic `"Are you sure
  you would like to do this?"` fallback), center short supporting copy,
  keep multi-item preview lists left-aligned, and focus `Cancel` initially.
- **Reusable interactive dashed placeholder card:** Implemented as
  `<x-admin.add-slot-card>` (`resources/views/components/admin/add-slot-card.blade.php`)
  with configurable `label`, `description`, `icon`, `action`,
  `loadingTarget`, `loadingLabel`, `disabled`, `ariaLabel`, `size`, and
  `color`. Applied on Create Category (`size="category"`): full card width
  matching Category 1 (`0px` edge diff), `350px` fixed desktop height
  (`188px` below `768px`, unaffected by validation errors), `16px` radius,
  `2px dashed #B9D3C6` outline on `#FBFDFC`, `80×80px` `#E3F3EB` icon
  circle (`60×60px` mobile) with `34px` `#215C46` plus icon, and subtle
  `180ms` green hover (`#2C785C` dashed border, `#EFF7F3` tint, `#D1ECDE`
  circle at `scale(1.04)`). The entire card is a native `<button type="button">`
  reusing `mountAction('add', {}, { schemaComponent: 'form.categories' })`
  alongside the upper-right `Add category` shortcut.
