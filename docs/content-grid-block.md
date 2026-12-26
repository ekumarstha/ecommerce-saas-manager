# Shopeyai Content Grid block

Generic Gutenberg block available on every store/theme (Manager network plugin, v1.20.251+).
Good for Project / services / features pages.

## Insert
Page editor → **+** → **Shopeyai** category → **Shopeyai Content Grid**
(or type `/content grid` and choose it).

## Use — add / modify items easily
1. Fill **Add item**: image (optional, URL or Media Library), icon/emoji
   (optional), title, text, link text + link URL.
2. Click **Add Item**. Every item stays editable below the preview
   (**Modify item 1, 2, …**) — change anything, reorder with ↑ ↓,
   remove with trash. No code needed.
3. Sidebar settings: section heading, layout **Grid (default) / Slider**,
   card style **Cards (shadow) / Minimal / Dark maroon**, columns 2–4,
   autoplay slider, center align.

Defaults: grid card style, 3 columns (desktop; 2 tablet, 1 mobile),
center on, autoplay off.

## Frontend
Nice grid cards: image top (16:10) or round icon, maroon title,
text, gold CTA link pill, soft shadow with hover lift. Slider layout
has arrows + dots and optional 5s auto-advance. Colors use store
preset variables with maroon/gold/grey fallback.

Block name: `shopeyai/content-grid` (dynamic, server-rendered;
all fields sanitized/escaped server-side, image/link URLs http(s),
root-relative or fragment only).
