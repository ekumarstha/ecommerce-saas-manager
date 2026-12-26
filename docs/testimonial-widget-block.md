# Shopeyai Testimonial Widget block

Generic Gutenberg block available on every store/theme (Manager network plugin, v1.20.251+).

## Insert
Page editor → **+** → **Shopeyai** category → **Shopeyai Testimonial Widget**
(or type `/testimonial` and choose it).

## Use
1. Fill **Add testimonial**: quote, name, role/location, star rating 1–5,
   optional photo (URL or Media Library; initials avatar shows if no photo).
2. Click **Add Testimonial**. Edit/reorder (↑ ↓) / remove each item below the preview.
3. Sidebar settings: section heading, layout **Grid (default) / Slider / List**,
   card style **Cards (shadow) / Minimal / Dark maroon**, columns 1–3,
   autoplay slider, center align, optional CTA button text + link.

Defaults: heading "Testimonials", **grid card style, 3 columns**
(desktop; 2 tablet, 1 mobile), center on, autoplay off, no CTA.

## Frontend
Nice card grid: white cards, gold top border + stars, quote mark,
round avatar, soft shadow with hover lift. Slider layout has
arrows + dots and optional 5s auto-advance (paused on hover/focus,
respects reduced-motion). Colors use store preset variables with
maroon/gold/grey fallback.

Block name: `shopeyai/testimonial-widget` (dynamic, server-rendered;
all fields sanitized/escaped server-side, photo/CTA URLs http(s),
root-relative or fragment only).
