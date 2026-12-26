# Shopeyai Video Widget block

Generic Gutenberg block available on every store/theme (Manager network plugin, v1.20.250+).

## Insert
Page editor → **+** → **Shopeyai** category → **Shopeyai Video Widget**
(or type `/video` and choose it).

## Use — paste link, video shows
1. Paste a YouTube link in **Paste YouTube link**
   (watch / youtu.be / Shorts / embed / live — Vimeo and MP4/WebM links also work).
2. Click **Add Video** (or press Enter). Thumbnail shows automatically. No API key.
3. Optional: type a title under each video, reorder with ↑ ↓, remove with trash.
4. Sidebar settings: section heading, layout **Grid / Slider / List**,
   columns 1–3, autoplay slider, center align, optional CTA button text + link.

Defaults: heading "Videos", grid, 3 columns, center on, autoplay off, no CTA.

## Frontend
Responsive 16:9 lazy thumbnail facade with play button — the
youtube-nocookie/Vimeo iframe (or MP4 player) loads only on click.
Slider layout has arrows + dots and optional 5s auto-advance
(paused on hover/focus, respects reduced-motion). Mobile: 1 column.
Colors use store preset variables with maroon/gold/grey fallback.

Block name: `shopeyai/video-widget` (dynamic, server-rendered;
URLs whitelisted server-side to YouTube/Vimeo/MP4-WebM only).
