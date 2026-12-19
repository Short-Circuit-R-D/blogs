# Update 6 (U1): quick UI fixes

Files: `public/assets/css/site-fixes.css` (new), `public/partials_header.php` (one new line that loads it after site.css; this file also contains the update 5 menu changes, so upload it over the update 5 version).

Fixes:
1. Clicked topic chip (for example CRI) no longer turns white on white. Black pill with white text; red in dark mode.
2. Header text no longer overlaps between 900px and 1300px: the tagline hides below 1320px, the menu never wraps, and the slide-in menu now starts at 1100px instead of 900px.
3. Visible keyboard focus on links, chips and buttons.
4. 44px tap targets on touch screens.
5. Reduced-motion support.

Undo: delete `site-fixes.css` and the `<link>` line in `partials_header.php`. site.css itself is not touched.
Check: reload with Ctrl+F5, click a topic chip (text stays readable), then resize the window from 1400px down to 400px: no overlapping text, menu button appears at 1100px.
