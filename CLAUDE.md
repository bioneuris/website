# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

The marketing site for Bioneuris (bagasse-based compostable tableware, Ahmedabad, Gujarat). Bioneuris is a supplier, not a manufacturer: it has no factory. Never describe it as a manufacturer or say "we make/mould" or "made in Ahmedabad", and don't mention that it is a distributor either. Use "supplier" / "supplied from Ahmedabad". It delivers across India and exports, so titles and H1s say India (and "exporter"), with Ahmedabad, Gujarat in the descriptions and page text. Four static HTML pages with no build step and no framework:

| Page | What it is |
|---|---|
| [index.html](index.html) | Home: a scroll-driven "fly through the journey", built on [scrub-engine.js](scrub-engine.js) |
| [about.html](about.html) | Mission, vision, process and features |
| [products.html](products.html) | Product catalogue in plain HTML, with a category filter script |
| [contact.html](contact.html) | Contact details and the enquiry form |
| [404.html](404.html) | Shown by Vercel for any address that doesn't exist |

Shared colours, base styles, the header and the footer live in [assets/site.css](assets/site.css). Each page adds its own `<style>` block (loaded after site.css, so it wins) and an inline `<script>`. The header and footer **HTML** is still copied in about, products, contact and 404, so a nav or footer change must be made in all four. On index.html the scroll engine builds the top bar, and a small script at the bottom of the page adds the About and Contact links.

## Commands

Serve over HTTP with `serve`. It handles clean links (`/about`) and the 404 page the same way Vercel does. `python -m http.server` no longer works, because it can't resolve `/about` to `about.html`:

```powershell
npx serve .
```

Deploy (linked Vercel project `bioneuris`, static, no build step):

```powershell
npx vercel           # preview
npx vercel --prod    # production
```

[.vercelignore](.vercelignore) keeps everything that isn't the live site out of deploys: `originals/`, `.claude/`, this file, `node_modules/` and the npm files. Add any new non-site files to it.

The code is on GitHub at https://github.com/bioneuris/website (branch `main`). [.gitignore](.gitignore) keeps `originals/`, `.claude/`, `node_modules/` and `.vercel/` out of git, so the full-size source images and the Claude Code skills exist only on the local machine.

`.claude/skills/` holds scroll-world, web-design-guidelines and the claude-seo skills (`seo`, `seo-audit`, `seo-schema`, …, from https://github.com/AgriciDaniel/claude-seo v2.5.0), with the SEO agents in `.claude/agents/`. The SEO skills call their Python tools through `.claude/skills/seo/scripts/claude-seo` by absolute path, so moving this folder means re-copying them. Run `/seo setup` once to create their Python environment in `.claude/skills/seo/.venv`.

## Links and addresses

- [vercel.json](vercel.json) turns on clean URLs: pages are served at `/`, `/about`, `/products` and `/contact`, and old `.html` addresses redirect there.
- Internal links use those clean, root-relative paths (`href="/products"`, `/contact?product=…`, `/products#bowls`), including the links in index.html's scroll-world config. Don't link to `*.html`.
- 404.html can be shown at any address, so every path in it starts with `/` (`/assets/site.css`, not `assets/site.css`).
- Adding a page means adding it to the nav in all four headers (and index.html's link script), plus `sitemap.xml` and the page's own canonical and preview tags (see below).

## Search and link previews

- Every page's `<head>` has a canonical link and Open Graph and Twitter tags pointing at **https://bioneuris.vercel.app**. The same address appears in `robots.txt`, `sitemap.xml` and the business details on index.html. If a custom domain is added, replace that address everywhere with a find-and-replace.
- The preview image is [assets/share.jpg](assets/share.jpg) (1200×630, JPEG for WhatsApp compatibility). It was made from `originals/home/range.png`, with the logo and tagline set in Lora and Karla.
- index.html carries the business details for Google as JSON-LD (Organization and WebSite: name, logo `assets/bioneuris-logo-512.png`, email, both phone numbers, Ahmedabad, Gujarat). Keep it in sync with the contact page if any of these change.
- Page titles and meta descriptions double as the preview text. Update `lastmod` in `sitemap.xml` when pages change significantly.

## Styling

Plain CSS: shared rules in `assets/site.css`, page rules in each page's `<style>` block, with ordinary media queries (mostly 860px, 600px and 400px). Colours are CSS variables on `:root` (`--green: #3b7a4a`, `--ink`, `--bg: #fdfcf8`, …). Fonts are Lora (headings) and Karla (body) from Google Fonts. Each page already turns off CSS transitions under `prefers-reduced-motion`.

## Animations (Motion)

- [assets/vendor/motion.js](assets/vendor/motion.js) is Motion's browser build (global `Motion`), copied from `node_modules/motion/dist/motion.js`. The browser never reads `node_modules/`, so the folder isn't kept; `package.json` only exists to fetch that file. To update Motion, run `npm install motion@latest` (which recreates `node_modules/`) and copy the file again.
- [assets/motion-effects.js](assets/motion-effects.js) holds the site's animations. Both scripts load with `defer` in the `<head>` of about, products and contact.
  - `data-reveal` on an element, or `data-reveal-children` on a parent, makes it fade up when it scrolls into view. Elements entering together are staggered.
  - Page scripts call `window.bnMotion.enter(elements)` (products filter) and `window.bnMotion.pop(element)` (contact country picker and form status).
  - It does nothing under reduced motion or if Motion fails to load, and it never hides content that is on screen at load.
  - The rise animates the CSS `translate` property, not `transform`, so it can't override the `transform` hover lifts in the page CSS. Keep it that way.
- Don't add Motion to index.html, because the scroll engine runs its own animation loop.
- Motion's AI kit (`npx motion-ai`, interactive only) can add a `/motion` skill and Motion's MCP servers to this project.

## Home page (scroll-world)

index.html calls `mountScrollWorld()` from [scrub-engine.js](scrub-engine.js), an unmodified copy of `.claude/skills/scroll-world/references/scrub-engine.js`. It passes one entry per scene: copy, tags, a `still` (poster image) and an optional `clip` (a scroll-scrubbed video). No clips exist yet: no section sets `clip` and every entry in `connectors` is `null`, so the page fades between the still images. The clips are rendered with the scroll-world skill, which needs the Higgsfield and Monid CLIs, ffmpeg, and paid credits.

The engine builds everything with JavaScript, so below `#world` sits `<main class="bn-home">`: the page's H1, a summary, links to each product category, the six steps and a footer, in plain HTML. It is what search engines, AI crawlers and visitors without JavaScript read, and it slides up over the last scene at the end of the journey (z-index 45: above the scene layers, below the top bar). Keep its text in step with the scene copy and the product range.

## Products and contact

- Products are written out in plain HTML in products.html (one `<section class="cat">` per category, one `<li class="card">` per product), so crawlers can read them. The page script only runs the filter. A new category also needs a filter chip (`data-id` = the section's `id`). Update the counts in the chips, the section heads, about.html ("37 Products in the range") and the home page summary when products are added or removed.
- Every card has a Material row: sugarcane bagasse for plates, bowls, clamshells and containers; paper for straws and cutlery; paper with a foil coating for the foil-coated straws. Don't describe straws or cutlery as bagasse or sugarcane fibre.
- The straws category was "Sipper Lids & Straws" (`#sippers`); it is now "Paper Straws" (`#straws`), and the filter script still accepts `#sippers`.
- "Enquire" links go to `/contact?product=<name>`, which pre-fills the subject.
- The contact form posts to FormSubmit (`formsubmit.co/ajax/bioneuris@gmail.com`). The first submission triggers a one-time activation email to that inbox. Country flags load from flagcdn.com.

## Images

- `assets/` holds only files the site serves, all optimized:
  - product photos: `assets/products/<category>/<name>.webp`, max 720px, WebP quality about 88. The 7" and 9" round plate photos are cropped to 4:3 around the plate, because their originals are very wide.
  - scene stills (`assets/home/`) and `about-product-photo.webp`: native resolution, quality about 82. About now shows `assets/home/range.webp`; `about-product-photo.webp` is unused because it shows Gemini's ✦ mark. Replace it with a real product photo when there is one.
  - logo: `bioneuris-logo.webp` (128px) for headers, `favicon.png` (96px) for the browser tab, and `bioneuris-logo-512.png` for Google's business details
  - `share.jpg`: the link-preview image (see above)
- Four product photos (500 ml and 750 ml containers, plain white and printed straws) show a faint ✦ in the bottom-right corner: Gemini's mark for AI-generated images. It's invisible on the white-background photos.
- `originals/` holds the full-size source files in the same folder layout: the PNG originals, `products.zip`, and the unused hero photo and video. It isn't deployed or committed to git. Put new source files there and an optimized copy in `assets/`.
- `assets/products/compartment/9-compartment-round.webp` exists but isn't in the catalogue yet.
