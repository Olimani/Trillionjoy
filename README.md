# Trillion Joy — Luxury Gifting Website

React + TypeScript + Vite + Tailwind CSS v4 + Motion + Lucide.

## Run locally

```bash
npm install
npm run dev          # http://localhost:5173
```

## Build for trillionjoy.ng

```bash
npm run build        # outputs dist/
```

Upload `dist/` to any static host. The site uses clean URLs (`/collections/silver`, `/collections/gold`, `/collections/diamond`), so the host must send unknown paths to `index.html`:

- **Netlify** — `public/_redirects` is already included.
- **Vercel** — `vercel.json` is already included.
- **Apache / cPanel** — add an `.htaccess` with `FallbackResource /index.html`.

`npm run build:preview` makes a portable copy in `dist-preview/` with relative paths and `#silver-collection`-style links, for hosting where rewrites aren't available.

## Editing content

Everything lives in two files, and every section of the site reads from them:

| What | Where |
| --- | --- |
| Prices, taglines, descriptions, trunk counts, photos | `src/data/collections.ts` |
| Hamper contents and their categories | `src/data/products.ts` |
| Phone, email, WhatsApp number | `BUSINESS` in `src/data/collections.ts` |
| WhatsApp message wording | `src/hooks/useWhatsAppOrder.ts` |

Change a price once, and the cards, comparison table, detail page, order form, WhatsApp message and footer all update. The SEO structured data in `index.html` also has prices; update those by hand.

## Content source

Inventories were transcribed from *The All New Trillion Joy Hamper Collection.pdf* (Silver p.5 — 28 items, Gold p.8 — 20 items, Diamond p.11 — 42 items) and checked line by line against the PDF. Names are kept exactly as printed, including "BL Charge 6 Bluetooth Speaker" and "Two Leather Luxury Trunk with Gold Hardware" in Gold.

All photographs in `src/assets/` were extracted from the brochure's embedded images, not screenshots. The Diamond three-trunk packaging image was rebuilt from the two layers it was made of on page 12.

## Before launch

- **Instagram** — no URL was supplied. Add it in `src/components/Footer.tsx` (there's a marked spot).
- **Individual product photos** — the brochure has none, so product cards are text only. If you add photos, put an `image` field on `Product` and render it in `ProductCard`.
- Check `og-image.jpg` and the domain in `index.html`, `sitemap.xml` and `robots.txt`.

## Structure

```
src/
  components/  Navbar, Hero, BrandStory, CollectionShowcase, CollectionCard,
               CollectionDetail, ProductGrid, ProductAccordion, CollectionComparison,
               PackagingGallery, Lightbox, CorporateGifting, OrderModal,
               ContactSection, Footer, ui
  data/        collections.ts, products.ts
  hooks/       useWhatsAppOrder.ts
  lib/         router.tsx (two-route router), order.tsx, seo.ts
  pages/       Home, Silver, Gold, Diamond
  assets/      images/, logos/
```

Ordering is an enquiry flow, with no payments taken on the site. The customer fills in the form, reviews a summary, and WhatsApp opens with a prefilled message to 2348140880218. The site never says an order is confirmed.

## Live at lux.trillionjoy.ng (Go54 hosting)

This branch (`lux`) deploys itself. Every push to `lux` runs `.github/workflows/deploy-lux.yml`, which builds the
site and uploads `dist/` over FTP to lux.trillionjoy.ng (document root `/domains/lux.trillionjoy.ng/public_html`).

One-time setup:
1. DirectAdmin > lux.trillionjoy.ng > FTP Management > Create FTP account, with a custom path of
   `/domains/lux.trillionjoy.ng/public_html`.
2. GitHub > repo > Settings > Secrets and variables > Actions: add `FTP_LUX_USERNAME` (the full FTP username,
   e.g. `deploy@lux.trillionjoy.ng`) and `FTP_LUX_PASSWORD`. `FTP_SERVER` / `FTP_PROTOCOL` are shared with the main site.
3. Actions > Deploy lux.trillionjoy.ng > Run workflow (branch `lux`).

`public/.htaccess` makes the collection page links work on Apache/LiteSpeed.
