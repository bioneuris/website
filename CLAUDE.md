# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

The marketing site for EarthPlatter (bagasse-based compostable tableware, Ahmedabad, Gujarat). The brand was called Bioneuris until October 2026. The live site is **https://earthplatter.com** and the email address is **contact@earthplatter.com**. The old Vercel address (bioneuris.vercel.app), the Vercel project, the GitHub repo and this folder still carry the old name, but no page text should say Bioneuris. Write the name as one word, "EarthPlatter". EarthPlatter is a supplier, not a manufacturer: it has no factory. Never describe it as a manufacturer or say "we make/mould" or "made in Ahmedabad", and don't mention that it is a distributor either. Use "supplier" / "supplied from Ahmedabad". It delivers across India and exports, so titles and H1s say India (and "exporter"), with Ahmedabad, Gujarat in the descriptions and page text. Static HTML pages with no build step and no framework, plus one PHP script, [enquiry.php](enquiry.php), that emails the contact form (see Contact form email):

| Page | What it is |
|---|---|
| [index.html](index.html) | Home: a scroll-driven "fly through the journey", built on [scrub-engine.js](scrub-engine.js) |
| [about.html](about.html) | Mission, vision, process and features |
| [products.html](products.html) | Product catalogue in plain HTML, with a category filter script |
| [contact.html](contact.html) | Contact details and the enquiry form |
| [404.html](404.html) | Shown for any address that doesn't exist (by .htaccess on the live site) |
| [card.html](card.html) | Digital visiting card at `/card`: one phone-sized card with Call, WhatsApp, Email, Save contact and Share, and a QR code (see Digital visiting card) |
| [privacy.html](privacy.html) | Privacy policy at `/privacy`: what the contact form collects and how it's emailed, Google Analytics and the other outside services (see Privacy policy) |
| [blog/index.html](blog/index.html) | Blog list at `/blog`: every post, newest first, one section per month, each card with its category and date |
| `blog/YYYY/MM/<name>.html` | Blog posts, filed by the month they were published and served at `/blog/YYYY/MM/<name>`. Now in `blog/2026/11/`: what-is-bagasse-tableware, bagasse-plate-size-guide, bagasse-plates-for-events-catering, ordering-faq (FAQPage schema), bagasse-vs-plastic-environmental-impact, bagasse-tableware-for-restaurants-cloud-kitchens |

The blog was called Guides until 2026-12-11, with the list at `/guides` and the posts as flat files in the site root. .htaccess 301-redirects those old addresses to the new ones. Don't add new posts to that redirect list. A new post goes in `blog/<year>/<month>/`, with root-relative paths only (`/assets/site.css`, never `assets/…`, because it sits three folders down), its own canonical, og:url and BreadcrumbList (Home › Blog › post) and Article `datePublished`. Add its card at the top of its month in blog/index.html (start a new month `<section>` above the others when needed) and add it to sitemap.xml. The list lives in `blog/index.html`, not a `blog.html` in the root: a `blog.html` next to the `blog/` folder makes Apache serve `/blog` as the folder (403, since `Options -Indexes` is set). This happened live with `guides/` on 2026-11-20. .htaccess serves `/blog` from blog/index.html, sends `/blog/` and the bare year and month folders to `/blog`, and the normal `$1.html` rule serves the posts.

Shared colours, base styles, the header and the footer live in [assets/site.css](assets/site.css). Each page adds its own `<style>` block (loaded after site.css, so it wins) and an inline `<script>`. The header and footer **HTML** is still copied in about, products, contact, privacy, 404, blog/index.html and every blog post, so a nav or footer change must be made in all of them. Every footer links to `/privacy` (except on the privacy page itself), including index.html's and card.html's own footers. On index.html the scroll engine builds the top bar, and a small script at the bottom of the page adds the About, Blog and Contact links, names the logo link for screen readers, and labels the scene dots (their text is hidden on phones). The header logo is two images, the round emblem and the "EarthPlatter" wordmark (see Images). index.html shows them through CSS on the engine's `.sw-brand__mark` and `.sw-brand__name`.
## Commands

Serve over HTTP with `serve`. It handles clean links (`/about`) and the 404 page the same way Vercel does. `python -m http.server` no longer works, because it can't resolve `/about` to `about.html`:

```powershell
npx serve .
```

`serve` doesn't run PHP, so the contact form can't send from a local copy (it shows its error message). Test the form on the live site.

Deploy: commit, push to GitHub, then pull on the server (the live site, see below):

```powershell
git push origin main
ssh vizibix.in@ssh.gb.stackcp.com "cd ~/public_html/earthplatter && git pull"
```

Vercel (linked project `bioneuris`, static, no build step) now only redirects to earthplatter.com. Its production address is earthplatter.vercel.app (bioneuris.vercel.app was removed from the project on 2026-10-26, so old links to it show Vercel's "deployment not found"). The `redirects` rules in vercel.json send each page to the same page on earthplatter.com. They're limited to those two hosts, so preview links still show the site, and "/" has its own rule because `/:path*` doesn't catch the home page. Redeploy only when vercel.json changes:

```powershell
npx vercel           # preview
npx vercel --prod    # production
```

The live site is hosted on ServerByte, a reseller of 20i: the panel at cp.serverbyt.in is 20i's StackCP, on Apache, and the account domain is vizibix.in. SSH is key-only, as `vizibix.in@ssh.gb.stackcp.com`. The repo is cloned straight into `public_html/earthplatter/` on the server. The clone was made from the command line, so it doesn't appear in the panel's Git™ Version Control. It reads GitHub through a read-only deploy key (`~/.ssh/id_ed25519` on the server), because the repo is private. After a push to GitHub, update the live files with `ssh vizibix.in@ssh.gb.stackcp.com "cd ~/public_html/earthplatter && git pull"`. The site's domain is earthplatter.com (see Search and link previews). Don't serve it from a vizibix.in subdomain: `public_html/.htaccess` (Vizibix's) sends every vizibix.in subdomain to its `webstore/` storefront app. Because the whole repo sits in the web folder, [.htaccess](.htaccess) hides `.git` and the non-site files (add any new ones there too). Apache ignores vercel.json, so the same file repeats its rules (clean links, `.html` redirects, the 404 page, security headers): change both together. It also sends www and http:// to https://earthplatter.com. StackCDN sits in front of the server and ends HTTPS, so Apache sees every request as plain HTTP: the https check also reads `X-Forwarded-Proto` (without it, HTTPS visitors would loop), and every redirect names `https://` itself. Vizibix's `public_html/.htaccess` applies here too, because it's in a parent folder: .htaccess removes its duplicate security headers and replaces its one-day CDN cache for pages (`s-maxage=86400`) with 10 minutes, so an update shows within about 10 minutes of the `git pull`. The server's copy of .htaccess once had Windows line endings, which made `git pull` refuse to run. If that happens again, check `git diff --ignore-cr-at-eol` is empty, then run `git checkout -- .htaccess` on the server before pulling. The account's `public_html` holds the live Vizibix site, so EarthPlatter goes in `public_html/earthplatter/`. Because every link starts with `/`, that folder must be served as the document root of its own subdomain or domain. The address vizibix.in/earthplatter breaks the CSS and the links.

[.vercelignore](.vercelignore) keeps everything that isn't the live site out of deploys: `originals/`, `.claude/`, this file, `node_modules/` and the npm files, and also `enquiry.php` and `lib/`, because Vercel doesn't run PHP. Add any new non-site files to it.

The code is on GitHub at https://github.com/bioneuris/website (branch `main`). [.gitignore](.gitignore) keeps `originals/`, `.claude/`, `node_modules/` and `.vercel/` out of git, so the full-size source images and the Claude Code skills exist only on the local machine.

`.claude/skills/` holds scroll-world, web-design-guidelines and the claude-seo skills (`seo`, `seo-audit`, `seo-schema`, …, from https://github.com/AgriciDaniel/claude-seo v2.5.0), with the SEO agents in `.claude/agents/`. The SEO skills call their Python tools through `.claude/skills/seo/scripts/claude-seo` by absolute path, so moving this folder means re-copying them. Run `/seo setup` once to create their Python environment in `.claude/skills/seo/.venv`.

## Links and addresses

- [vercel.json](vercel.json) turns on clean URLs: pages are served at `/`, `/about`, `/products` and `/contact`, and old `.html` addresses redirect there. It also sets security headers (`nosniff`, a referrer policy, same-origin framing, no camera/microphone/location, and a Content-Security-Policy). .htaccess sends the same ones plus HSTS (one year, without subdomains, because the mail, webmail and ftp subdomains belong to StackMail/StackCP). Vercel sends its own HSTS.
- The Content-Security-Policy lets pages load only the site's own files (the form posts to the site's own enquiry.php), Google Fonts, flag images from flagcdn.com and Google Analytics (`*.googletagmanager.com`, `*.google-analytics.com`, `*.analytics.google.com`: Google's list for GA4 without Google Signals; turning Signals on in GA needs more Google addresses). It allows inline `<script>` and `<style>` blocks, and `blob:` video for the home page's clips. Any new outside service (analytics, a chat widget, another font or image host, a different form service) must be added to it in both .htaccess and vercel.json, or browsers will block it. Name it in privacy.html too.
- [.well-known/security.txt](.well-known/security.txt) tells security researchers to write to contact@earthplatter.com. Move its `Expires` date (2027-10-01) forward before it passes, keeping it less than a year ahead.
- Internal links use those clean, root-relative paths (`href="/products"`, `/contact?product=…`, `/products#bowls`), including the links in index.html's scroll-world config. Don't link to `*.html`.
- 404.html can be shown at any address, so every path in it starts with `/` (`/assets/site.css`, not `assets/site.css`).
- Adding a page means adding it to the nav in all five headers (and index.html's link script), plus `sitemap.xml` and the page's own canonical and preview tags (see below). The exceptions are card.html, which is left out of the nav and the sitemap on purpose, and privacy.html, which is linked from the footers and the contact form instead of the nav (it is in the sitemap).

## Search and link previews

- Every page's `<head>` has a canonical link and Open Graph and Twitter tags pointing at **https://earthplatter.com** (no www). The same address appears in `robots.txt`, `sitemap.xml` and the business details on index.html. If the address ever changes, replace it everywhere with a find-and-replace.
- **earthplatter.com** was registered at GoDaddy on 2026-10-26 and went live the same day on the ServerByte hosting, with document root `public_html/earthplatter`. Its nameservers at GoDaddy are ServerByte's, `ns1`–`ns4.serverbyt.in` (the server is 185.151.30.226). Its email (MX `mx.stackmail.com`) is 20i's StackMail. earthplatter.vercel.app redirects every page to the same page on earthplatter.com (see Commands).
- [google5c795b0967e3e005.html](google5c795b0967e3e005.html) proves to Google Search Console that we own earthplatter.com (added 2026-10-26). Don't delete or rename it, or Search Console loses the verification. .htaccess skips its usual `.html` redirect for `google….html` files, because Google must find the file at that exact address.
- [017440438b611b610911cfb1318bd338.txt](017440438b611b610911cfb1318bd338.txt) is the site's IndexNow key (added 2026-11-20), containing just the key itself. It proves to Bing/Yandex that we control the site when submitting URLs to the IndexNow API (`https://api.indexnow.org/indexnow`, POST with `host`, `key`, `keyLocation` and `urlList`). Don't delete or rename it. Submit the 5 indexable URLs again after any significant content change (a new page, or a big edit to an existing one) — there's no automated ping yet.
- The preview image is [assets/share.jpg](assets/share.jpg) (1200×630, JPEG for WhatsApp compatibility). It's built from `originals/home/range.png` and the logo artwork: the emblem, wordmark and tagline cut from the logo file and set side by side above the products.
- index.html carries the business details for Google as JSON-LD (Organization and WebSite: name `EarthPlatter`, alternateName `Earth Platter`, slogan, logo `assets/earthplatter-logo-512.png`, email, both phone numbers, Ahmedabad, Gujarat). Keep it in sync with the contact page if any of these change.
- Page titles and meta descriptions double as the preview text. Update `lastmod` in `sitemap.xml` when pages change significantly.

## Styling

Plain CSS: shared rules in `assets/site.css`, page rules in each page's `<style>` block, with ordinary media queries (mostly 860px and 600px). Colours are CSS variables on `:root` (`--green: #3b7a4a`, `--ink`, `--bg: #fdfcf8`, …). The logo's own colours are dark green `#275324`, brown `#866037` and leaf green `#52762e`; the site's UI greens sit well beside them and were kept. Fonts are Lora (headings) and Karla (body) from Google Fonts. Each page already turns off CSS transitions under `prefers-reduced-motion`.

The header logo shrinks in steps so it fits on one line with the nav: emblem 40px plus a 19px-tall wordmark on desktop, 34px + 16px up to 600px, 30px + 14px up to 420px, and the emblem alone up to 380px. The same steps are in `assets/site.css` and in index.html's `<style>`, so change both together.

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

index.html calls `mountScrollWorld()` from [scrub-engine.js](scrub-engine.js), an unmodified copy of `.claude/skills/scroll-world/references/scrub-engine.js`. It passes one entry per scene: copy, tags, a `still` (poster image) and an optional `clip` (a scroll-scrubbed video). Every section has a `clip` and a `clipMobile` in `assets/home/vid/` (`fields`, `mill`, `pulp`, `press`, `range`, `soil`, plus `-m` phone copies at 720×480), animated with the AI notebook below on 2026-12-11. They are 1536×1024 at 24 fps. Every entry in `connectors` is `null`, so the page crossfades from one clip to the next scene. Three clips were trimmed where the AI output broke down near the end: fields to 89 frames (the picture went dark), mill to 65 (a blue band at the top), and range to 39 (a grey band at the top). Pulp, press and soil are the full 97 frames. The untrimmed Colab files are in `originals/home/vid/`. LTX draws at 768×512, so the Colab output looked blurry when enlarged. On 2026-12-11 every clip was sharpened with Real-ESRGAN, run locally on the CPU with spandrel, about 9 s a frame. Each frame was scaled down to 768×512, upscaled 4× and scaled down to 1536×1024, then re-encoded with the engine settings; the phone copies were made from the same frames. The upscaler was a 50/50 weight blend (DNI) of `realesr-general-x4v3` and `realesr-general-wdn-x4v3`: the full-denoise model alone wiped out the plates' fibre texture. Sharpness (Laplacian variance) went up 2–4×. In mill and range, the faint grey rows along the top edge were then lifted to the background white, because phones crop the sides rather than the top. A new Colab render needs the same upscale before it goes in `assets/home/vid/`. A better take of range or mill can replace its clip: re-render it in the notebook with a new seed, and keep the same file names. The scroll-world skill can also render camera-flight clips and connectors, but it needs the Higgsfield and Monid CLIs, ffmpeg, and paid credits. A free alternative is [colab/earthplatter_home_3d_video.ipynb](colab/earthplatter_home_3d_video.ipynb), a Google Colab notebook: upload the six `originals/home/*.png` stills, and it estimates a depth map for each with Depth Anything V2 and renders a 2.5D parallax camera dive per scene plus a frame-matched connector per pair (frame 0 of each dive is the still itself), encoded with the engine's settings (crf 20, `-g 8`, faststart; `-m.mp4` phone copies at 720 wide, `-g 4`). It downloads a zip of `vid/` for `assets/home/vid/` and prints the `clip`/`clipMobile`/`connectors`/`connectorsMobile` lines for index.html. [colab/earthplatter_home_ai_animation.ipynb](colab/earthplatter_home_ai_animation.ipynb) is the AI version: LTX-Video (Lightricks, via diffusers' `LTXImageToVideoPipeline`) animates each still from a per-scene prompt (cane being cut, rollers turning, juice pouring, the press moving, tableware floating, the plate composting), 97 frames at 768×512, enlarged to 1536×1024 on encode. To fit the free T4 it encodes all prompts with T5 first, deletes it, then loads the pipeline with `text_encoder=None` and passes `prompt_embeds`. Prompts are tokenized with the `tokenizers` library from `google-t5/t5-base`'s tokenizer.json (its spiece.model is byte-identical to LTX-Video's; LTX's own tokenizer folder has no tokenizer.json and transformers v5 on Colab fails to convert it), up to 256 tokens (float32 on a T4, bfloat16 on L4/A100). It makes no connectors, so `connectors` stays `null` and the engine crossfades; the clips' first frames are close to, but not exactly, the stills. `colab/` is hidden from the live site by .htaccess and .vercelignore.

On phones, index.html overrides the engine's full-screen cover crop. Without the override, the 3:2 scenes showed only a narrow, blown-up slice on a portrait screen. The override rules are scoped under `#world` so they beat the engine's injected `<style>`, which comes later in `<head>`. Portrait screens up to 860px wide get the whole scene, 135vw wide at most, in the top 49dvh above the copy (44dvh on screens under 720px tall), feathered top and bottom on the page colour. Short landscape screens (max-height 500px) get the scene on the right and a smaller copy column on the left. The still and the clip share the same box, so the swap between them doesn't jump. Checked on 2026-12-11 with headless Chrome at 390×844, 375×667, 768×1024, 844×390 and 667×375; a slow scroll with the CPU throttled 5× reached every frame of every clip. The engine builds everything with JavaScript, so below `#world` sits `<main class="bn-home">`: the page's H1, a summary, links to each product category, the six steps and a footer, in plain HTML. It is what search engines, AI crawlers and visitors without JavaScript read, and it slides up over the last scene at the end of the journey (z-index 45: above the scene layers, below the top bar). Keep its text in step with the scene copy and the product range.

## Analytics

- Google Analytics 4, property "EarthPlatter", measurement ID `G-5B1P791977`. Every page loads Google's `gtag.js` and then [assets/analytics.js](assets/analytics.js), just after the viewport tag in `<head>`. A new page needs the same two lines.
- analytics.js only sends data when the address is earthplatter.com, so `npx serve` and Vercel previews aren't counted. It sends `phone_click`, `email_click`, `whatsapp_click` and `save_contact` for `tel:`, `mailto:`, `https://wa.me/` and `.vcf` links. contact.html sends `generate_lead` when enquiry.php has emailed an enquiry; mark it as a key event in GA (Admin → Events). card.html sends `share` when its Share button is used.
- Which product an enquiry came from shows as the page address `/contact?product=…` in GA's page reports.

## Products and contact

- Products are written out in plain HTML in products.html (one `<section class="cat">` per category, one `<li class="card">` per product), so crawlers can read them. The page script only runs the filter. A new category also needs a filter chip (`data-id` = the section's `id`). Update the counts in the chips, the section heads, about.html ("37 Products in the range") and the home page summary when products are added or removed.
- Every card has a Material row: sugarcane bagasse for plates, bowls, clamshells and containers; paper for straws and cutlery; paper with a foil coating for the foil-coated straws. Don't describe straws or cutlery as bagasse or sugarcane fibre.
- The straws category was "Sipper Lids & Straws" (`#sippers`); it is now "Paper Straws" (`#straws`), and the filter script still accepts `#sippers`.
- "Enquire" links go to `/contact?product=<name>`, which pre-fills the subject.
- The contact form posts to [enquiry.php](enquiry.php), which emails it with the subject "EarthPlatter website enquiry: …" (see Contact form email). Country flags load from flagcdn.com. If the email address changes, run `lib/setup-smtp.php` on the server again, and change the mailto links in contact.html, the mailto link in every footer, the JSON-LD on index.html, card.html, `assets/earthplatter.vcf`, and `.well-known/security.txt`. The contact page has no call number (its Hotline item was removed on 2026-12-11), only WhatsApp. Phone numbers appear in contact.html (WhatsApp), products.html (Call buttons), privacy.html, index.html (links, footer and JSON-LD), card.html (call and WhatsApp links) and `assets/earthplatter.vcf`.

## Contact form email (SMTP)

- contact.html posts the form as JSON to [enquiry.php](enquiry.php), which checks it and emails it over SMTP with PHPMailer (v7.1.1, copied into [lib/PHPMailer/](lib/PHPMailer/) from GitHub, because the server has no Composer project). The mail goes through StackMail (20i's email, the domain's mailbox host): `smtp.stackmail.com`, port 465 (SSL). It is sent from contact@earthplatter.com to contact@earthplatter.com, with Reply-To set to the visitor, so pressing Reply answers them. Each email has an HTML table and a plain-text copy.
- The SMTP login is **not in git**. It lives on the server in `~/earthplatter-private/smtp.php` (mode 600), outside the web folder. [lib/mailer.php](lib/mailer.php) finds it two folders above the website folder, so it breaks if the site moves out of `~/public_html/earthplatter/`. To create it, or to change the password or the recipient, run the setup script from your own computer. It asks for the mailbox password, checks the login, saves the file and can send a test email:

  ```powershell
  ssh -t vizibix.in@ssh.gb.stackcp.com "php ~/public_html/earthplatter/lib/setup-smtp.php"
  ```

- Until that file exists, or if the password changes in StackCP, the form fails: enquiry.php logs the reason with `error_log` (StackCP's error logs) and the page tells visitors to email contact@earthplatter.com instead. Rerun the setup script whenever the mailbox password changes.
- Spam guards in enquiry.php: the hidden `_honey` field (bots that fill it get a fake success), a same-site `Origin` check, and at most 5 enquiries an hour from one visitor and 50 an hour in total (counted in `~/earthplatter-private/enquiry-count.json`, by a salted hash of the connection's addresses, never the IP itself). Messages for 4xx answers ("Please enter a valid email address.") are shown to the visitor.
- `.htaccess` answers 404 for everything under `/lib/`; only `/enquiry.php` is reachable from the web. Fields the form sends: `name`, `email`, `company`, `designation`, `phone` (with the dial code), `country`, `subject`, `message`. Adding a field means adding it to `FIELDS` and the email in enquiry.php, and to privacy.html.

## Privacy policy

- [privacy.html](privacy.html), at https://earthplatter.com/privacy, says in plain words what the site collects and who handles it: the contact form's fields; that our own server emails them to our mailbox (both hosted by 20i) and keeps only a hashed, hour-long spam count; Google Analytics 4, its events and its cookies (`_ga`, `_ga_5B1P791977`); the web host's logs, Google Fonts and flagcdn.com; WhatsApp; and the visitor's rights under India's DPDP Act, 2023. A short note above the contact form's send button links to it.
- It names the business as "EarthPlatter, Ahmedabad, Gujarat, India". When the registered business name and street address are known, add them to its "Who we are" section.
- Keep it true to the site. Change it, and its "Last updated" date (`<time>` near the top) and `lastmod` in `sitemap.xml`, when a form field is added or removed, analytics.js gains an event, the measurement ID changes, a new outside service is added (see the Content-Security-Policy above), or the form's email moves to a different provider.
- Analytics runs without asking visitors first; there is no cookie banner.

## Digital visiting card

- [card.html](card.html), at https://earthplatter.com/card, is a standalone business card for phones: no site header or footer, and `noindex` so it doesn't compete with the contact page in search. It has no nav link; it's shared by link, by its QR code, or from the Share button (the phone's share sheet, or copy the link on desktops).
- WhatsApp is **+91 94288 63154 only** (since 2026-12-11): every WhatsApp link on the site (`https://wa.me/919428863154` with a pre-filled hello message) goes to it — card.html's quick button and its 94288 row, contact.html, and the "WhatsApp us" buttons on index.html and products.html. +91 99980 68755 is call-only (the card labels its row "Call").
- "Save contact" opens [assets/earthplatter.vcf](assets/earthplatter.vcf), a vCard 3.0 file with both numbers, the email, website, Ahmedabad and the emblem as the contact photo. .htaccess serves `.vcf` as `text/vcard`, which makes iPhones open it straight into Contacts. The file is generated with the logo embedded as base64 and its long lines folded, so regenerate it with a script rather than editing it by hand.
- The QR code ([assets/card-qr.svg](assets/card-qr.svg), dark green on transparent, no quiet zone because the page draws a white box around it) opens https://earthplatter.com/card. Print copies with the standard white border are in `originals/print/card-qr.svg` and `card-qr.png`, for the printed visiting card. If the card's address ever changes, regenerate all three.
- The card shows the emblem at 104px from `assets/earthplatter-emblem-240.webp` (the 128px header emblem is soft at that size on sharp screens).

## Images

- `assets/` holds only files the site serves, all optimized:
  - product photos: `assets/products/<category>/<name>.webp`, max 720px, WebP quality about 88. The 7" and 9" round plate photos are cropped to 4:3 around the plate, because their originals are very wide.
  - scene stills (`assets/home/`) and `about-product-photo.webp`: native resolution, quality about 82. About now shows `assets/home/range.webp`; `about-product-photo.webp` is unused because it shows Gemini's ✦ mark. Replace it with a real product photo when there is one.
  - logo files, all cut from `originals/new_logo/EarthPlatter_Logo_Transparent_2x.png` (820×690, stacked: emblem, then the wordmark, then the tagline "compostable tableware from sugarcane"):
    - `earthplatter-emblem.webp` (128px square) and `earthplatter-wordmark.webp` (66px tall): the header logo
    - `favicon.png` (96px) and `/favicon.ico` (16, 32 and 48px): the emblem with its inside filled white, so it shows up on dark browser tabs
    - `apple-touch-icon.png` (180px, on cream, because iOS fills transparent areas with black)
    - `earthplatter-logo-512.png`: the emblem on white, for Google's business details
  - The logo artwork is a raster cut-out with a faint white halo around the letters. It can't be seen on the site's light backgrounds, but clean the edges before putting the logo on a dark background. A vector (SVG) version from the designer would be sharper everywhere.
  - `share.jpg`: the link-preview image (see above)
- Four product photos (500 ml and 750 ml containers, plain white and printed straws) show a faint ✦ in the bottom-right corner: Gemini's mark for AI-generated images. It's invisible on the white-background photos.
- `originals/` holds the full-size source files in the same folder layout: the PNG originals, `products.zip`, and the unused hero photo and video. It isn't deployed or committed to git. Put new source files there and an optimized copy in `assets/`.
- `assets/products/compartment/9-compartment-round.webp` exists but isn't in the catalogue yet.
