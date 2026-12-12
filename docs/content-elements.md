# Content elements: cheat sheet for editors and agents

Every element below works in two ways:

- **In the editor (people):** click **+** → **Patterns** → category **Nostek – Elemen**, then click the element. Or add a normal block (List, Details, Image, Group…) and pick the Nostek style in the right panel under **Styles**.
- **Over the REST API (agents such as Usman):** put the block markup below in `content` (see [content-api.md](content-api.md)). Copy it as is and change only the text, numbers and URLs. Never add `<script>` or `style=""` of your own. The look comes from the theme.

Nostek blocks (`nostek/...`) come from the Nostek Core plugin. If the plugin is off, they render nothing; core blocks with a Nostek style fall back to the plain WordPress look.

## Page layout: side panels or landing (pages only)

A **page** gets one of two layouts. Articles (posts) always have side panels; this section is only about pages.

| Layout | Looks like | Example |
|---|---|---|
| **Side panels** | Left: "Di bagian ini" + "Daftar isi". Middle: the content. Right: "Info halaman" + "Nostek Services". | IT Managed Services |
| **Landing** | No side panels; full-width bands edge to edge, like the home page. | Services overview with a slider |

How the theme chooses (`nostek_page_layout_hierarchy()` in the theme's `functions.php`):

1. A template set on the page always wins: `"template": "page-rails"` = side panels, `"template": "page-landing"` = landing.
2. Without a template, a top-level block with the class `nk-page-rails` (for example on the first heading) = side panels, whatever else is on the page.
3. Without a template, the page becomes **landing** as soon as **one top-level block** is a `nostek/slider` or has `"align":"full"`, **except the torn paper band** (`is-style-torn`): the torn band never makes a page landing (since theme 0.13.3). Examples that do make it landing: a slider, a full-width Cover or image, a full-width Gallery.
4. Everything else gives **side panels**: headings, paragraphs, lists (check, steps), card frames, info boxes, accordions, tabs, torn paper bands, galleries without `align`, wide (`"align":"wide"`) blocks, and full-width blocks nested inside another block.

**Rule for agents:** service, help and info pages need nothing extra: write the content (the torn paper band included) and the side panels stay; the torn band then sits in the content column. Only when such a page also needs a full-width Cover, image or Gallery, add `"className":"nk-page-rails"` to its first heading (block comment and `class`), or send `"template": "page-rails"` if the tool has a template field. A landing page (full-width sections like Services, Market, About) starts with a `nostek/slider`. The home page has its own template and is never affected.

```html
<!-- wp:heading {"className":"nk-page-rails"} -->
<h2 class="wp-block-heading nk-page-rails">Yang kami kerjakan</h2>
<!-- /wp:heading -->
```

In the editor: page settings (right panel) → **Template** → "Page with side panels (always)" or "Landing page (full-width sections)".

## Slider (`nostek/slider`)

Each slide is a **Cover** block. In the editor: **Tambah slide** button, arrows to reorder, ⋮ → Delete to remove. Settings (right panel): autoplay on/off, seconds between slides.

```html
<!-- wp:nostek/slider {"align":"full","autoplay":true,"interval":6.5} -->
<!-- wp:cover {"overlayColor":"teal-dark","minHeight":460,"contentPosition":"center left","isDark":true} -->
<div class="wp-block-cover is-dark has-custom-content-position is-position-center-left" style="min-height:460px"><span aria-hidden="true" class="wp-block-cover__background has-teal-dark-background-color has-background-dim-100 has-background-dim"></span><div class="wp-block-cover__inner-container"><!-- wp:heading {"className":"is-style-title-3d","textColor":"cream"} -->
<h2 class="wp-block-heading is-style-title-3d has-cream-color has-text-color">Judul slide</h2>
<!-- /wp:heading --></div></div>
<!-- /wp:cover -->
<!-- (more wp:cover blocks = more slides) -->
<!-- /wp:nostek/slider -->
```

## Tabs (`nostek/tabs` + `nostek/tab`)

```html
<!-- wp:nostek/tabs -->
<!-- wp:nostek/tab {"title":"Ringkasan"} -->
<!-- wp:paragraph --><p>Isi tab pertama.</p><!-- /wp:paragraph -->
<!-- /wp:nostek/tab -->
<!-- wp:nostek/tab {"title":"Spesifikasi"} -->
<!-- wp:paragraph --><p>Isi tab kedua.</p><!-- /wp:paragraph -->
<!-- /wp:nostek/tab -->
<!-- /wp:nostek/tabs -->
```

## Progress bar (`nostek/progress`)

`value` 0–100, `color` one of `teal`, `red`, `mustard`, `teal-dark`, `blue`, `green`, `ink`.

```html
<!-- wp:nostek/progress {"label":"Uptime layanan","value":99,"color":"teal"} /-->
```

## Donut / pie chart (`nostek/donut`)

Shares are computed from the numbers (they do not have to add up to 100). Colours follow the order teal, red, mustard, teal-dark, blue, green.
The title is shown as a heading above the chart (not inside the ring), so it can be a full sentence; on a phone the ring sits above the legend. Keep legend labels short (up to about 30 characters).

```html
<!-- wp:nostek/donut {"title":"Pembaca per topik","items":[{"label":"Networking","value":38},{"label":"AI","value":18}],"note":"Sumber: data internal, Okt 2026."} /-->
```

### Check the HTML before saving

Every opening `<div>`, `<figure>`, `<details>`, `<ul>`/`<ol>` needs its closing tag. A missing `</div>` (for example at the end of a card group) used to pull the right side panel, "Baca Juga" and the comments into the article column; the theme now closes it off (WEB-55), but the card then runs to the end of the article. Count opening and closing tags before saving.

## Accordion and toggle (core Details + style)

`is-style-accordion` = numbered rows (consecutive Details blocks are numbered 01, 02 …). `is-style-toggle` = box with a switch.

```html
<!-- wp:details {"className":"is-style-accordion"} -->
<details class="wp-block-details is-style-accordion"><summary>Pertanyaan?</summary><!-- wp:paragraph -->
<p>Jawaban.</p>
<!-- /wp:paragraph --></details>
<!-- /wp:details -->
```

## Info boxes / cards (core Group + style)

Styles: `is-style-card-frame` (double frame), `is-style-card-teal`, `is-style-card-stamp` (red offset shadow). Short notes: `is-style-info`, `is-style-info-success`, `is-style-info-warning`, `is-style-info-error`.

```html
<!-- wp:group {"className":"is-style-card-stamp","layout":{"type":"default"}} -->
<div class="wp-block-group is-style-card-stamp"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Judul</h3>
<!-- /wp:heading -->
<!-- wp:paragraph --><p>Teks singkat.</p><!-- /wp:paragraph --></div>
<!-- /wp:group -->
```

## Lists (core List + style)

`is-style-check` (✓), `is-style-arrow` (➜), `is-style-steps` (01, 02 … use `"ordered":true` and `<ol>`).

```html
<!-- wp:list {"className":"is-style-check"} -->
<ul class="wp-block-list is-style-check"><!-- wp:list-item --><li>Backup harian</li><!-- /wp:list-item --></ul>
<!-- /wp:list -->
```

## Images that enlarge on click (lightbox)

Since theme 0.13.0 (WEB-51) every **Image** block without a link enlarges on click: the photo opens over the page, Escape or a click closes it. In a **Gallery** the enlarged view has left/right arrows (and swipe on a phone) to go through all photos of that gallery. This is the WordPress core lightbox ("Expand on click"), switched on for the whole site in `theme.json`; agents add nothing for it.

Rules for markup:

- Always upload the photo first and use its media `id` in **both** places: `"id":123` in the block comment and `class="wp-image-123"` on the `<img>` (see [content-api.md](content-api.md)). With the id the lightbox shows the full-size file; without it, it can only enlarge the size in `src`.
- Use `"sizeSlug":"large"` and the matching `size-large` class, with `src` = `media_details.sizes.large.source_url` from `GET /media/<id>?_fields=id,source_url,media_details` (small photos have no `large` size: then use `source_url`). The page loads the smaller file, the lightbox loads the full one.
- **No link** on an image that should enlarge: `"linkDestination":"none"` (or leave it out) and no `<a>` around the `<img>`. An image with a link follows the link instead of enlarging.
- Write a real `alt` text: the enlarged view reads it out ("Enlarged image: …").
- Icons (`is-style-icon`) and the brand hero art never enlarge. To keep any other image still, add `"lightbox":{"enabled":false}` to its block comment. In the editor: select the image → toolbar link button → **Expand on click** on/off.

### Image "Polaroid" (enlarges on click)

The frame, tape and tilt stay on the page; the enlarged view shows the plain photo.

```html
<!-- wp:image {"id":123,"sizeSlug":"large","linkDestination":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-image size-large is-style-polaroid"><img src="https://…/foto-1024x640.webp" alt="Ruang server kantor" class="wp-image-123"/><figcaption class="wp-element-caption">Keterangan tulisan tangan</figcaption></figure>
<!-- /wp:image -->
```

### Gallery "Polaroid" (enlarges on click, arrows between photos)

Every photo is a normal Image block inside the Gallery. `is-style-polaroid` goes on the **Gallery** only (each photo gets a polaroid frame with washi tape on two corners; portrait photos such as photobooth strips work too); captions per photo are optional, the last `figcaption` is the caption of the whole gallery (optional). For a plain gallery leave out `is-style-polaroid` in both places.

```html
<!-- wp:gallery {"linkTo":"none","className":"is-style-polaroid"} -->
<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-polaroid"><!-- wp:image {"id":201,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="https://…/foto-1-1024x640.webp" alt="Panel listrik" class="wp-image-201"/><figcaption class="wp-element-caption">Panel listrik</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"id":202,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="https://…/foto-2-1024x640.webp" alt="Rak server" class="wp-image-202"/><figcaption class="wp-element-caption">Rak server</figcaption></figure>
<!-- /wp:image -->

<!-- wp:image {"id":203,"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="https://…/foto-3-1024x640.webp" alt="Kabel tertata" class="wp-image-203"/></figure>
<!-- /wp:image --><figcaption class="blocks-gallery-caption wp-element-caption">Instalasi kantor klien, 2026</figcaption></figure>
<!-- /wp:gallery -->
```

`"columns":2` in the gallery comment plus class `columns-2` (instead of `columns-default`) fixes the number of columns.

### Alternative: link to the media file

Opens the full-size file in the browser tab itself (no overlay, no arrows). Use only when the reader should be able to save or open the original file, for example a large diagram or a scan. The lightbox is the default choice for photos.

```html
<!-- wp:image {"id":123,"sizeSlug":"large","linkDestination":"media","className":"is-style-polaroid"} -->
<figure class="wp-block-image size-large is-style-polaroid"><a href="https://…/foto.webp"><img src="https://…/foto-1024x640.webp" alt="Diagram jaringan" class="wp-image-123"/></a><figcaption class="wp-element-caption">Diagram jaringan</figcaption></figure>
<!-- /wp:image -->
```

`href` = the full-size file URL (`source_url` of the media item), `src` = the large size. In a Gallery the same is `{"linkTo":"media"}` on the gallery and `"linkDestination":"media"` + `<a href>` on every image.

## Video "TV jadul"

```html
<!-- wp:embed {"url":"https://www.youtube.com/watch?v=VIDEO_ID","type":"video","providerNameSlug":"youtube","responsive":true,"className":"is-style-tv wp-embed-aspect-16-9 wp-has-aspect-ratio"} -->
<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube is-style-tv wp-embed-aspect-16-9 wp-has-aspect-ratio"><div class="wp-block-embed__wrapper">
https://www.youtube.com/watch?v=VIDEO_ID
</div></figure>
<!-- /wp:embed -->
```

## Section with torn paper edges (core Group + style)

Full-width band, torn edge top and bottom. On a side-panel page it sits in the content column; on a landing page (with a slider) it runs edge to edge. It never switches a page to landing by itself (see [Page layout](#page-layout-side-panels-or-landing-pages-only)). Without a background colour it is dark ink with cream text; pick another colour in the editor if needed.

```html
<!-- wp:group {"align":"full","className":"is-style-torn","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull is-style-torn"><!-- wp:heading {"className":"is-style-divider"} -->
<h2 class="wp-block-heading is-style-divider">Judul bagian</h2>
<!-- /wp:heading --></div>
<!-- /wp:group -->
```

## Code box with Salin button (core Code block)

For every command or script step in a tutorial: put it in a **Code** block, never in a normal paragraph. The theme draws it as a dark box with the label "Perintah" and a **Salin** button (top right) that copies the text; the button appears by itself, no script needed from you. One command or one script per box. Do not add `class`, `style` or `<script>` of your own. Inside the box write plain text only (no bold or links); `<`, `>` and `&` must be written as `&lt;`, `&gt;` and `&amp;`.

One command:

```html
<!-- wp:code -->
<pre class="wp-block-code"><code>ping -c 4 8.8.8.8</code></pre>
<!-- /wp:code -->
```

Several lines (one box, each line on its own line):

```html
<!-- wp:code -->
<pre class="wp-block-code"><code>ping -c 4 8.8.8.8
traceroute 8.8.8.8
tracert 8.8.8.8</code></pre>
<!-- /wp:code -->
```

In the editor: **+** → **Code**, paste the command. The Salin button is only shown on the public site, not inside the editor.

## Blog checkerboard

Pages only (it lists the latest articles itself): insert the pattern **Blog checkerboard** in the editor. Agents do not need it inside articles.
