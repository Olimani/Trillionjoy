#!/usr/bin/env python3
"""Generates /our-story, /collection, /corporate-gifting and /contact from index.html.
Each folder gets a copy of the site with its own title and canonical address, so
https://trillionjoy.ng/collection works with no # and no server setup.
Run after editing index.html:  python3 make-pages.py   (the deploy workflow also runs it)."""
import os, re
ROOT = os.path.dirname(os.path.abspath(__file__))
DOMAIN = "https://trillionjoy.ng"
PAGES = {
    "our-story": "Our Story | Trillion Joy",
    "collection": "The Hamper Collection | Trillion Joy",
    "corporate-gifting": "Corporate Gifting | Trillion Joy",
    "contact": "Contact & Ordering | Trillion Joy",
}
src = open(os.path.join(ROOT, "index.html"), encoding="utf-8").read()
for slug, title in PAGES.items():
    h = re.sub(r"<title>.*?</title>", "<title>%s</title>" % title.replace("&", "&amp;"), src, count=1, flags=re.S)
    h = h.replace('<link rel="canonical" href="%s/"/>' % DOMAIN, '<link rel="canonical" href="%s/%s"/>' % (DOMAIN, slug))
    h = h.replace('<meta property="og:url" content="%s/"/>' % DOMAIN, '<meta property="og:url" content="%s/%s"/>' % (DOMAIN, slug))
    os.makedirs(os.path.join(ROOT, slug), exist_ok=True)
    open(os.path.join(ROOT, slug, "index.html"), "w", encoding="utf-8").write(h)
urls = [DOMAIN + "/"] + ["%s/%s" % (DOMAIN, s) for s in PAGES]
open(os.path.join(ROOT, "sitemap.xml"), "w").write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + "".join("  <url><loc>%s</loc></url>\n" % u for u in urls) + "</urlset>\n")
open(os.path.join(ROOT, "robots.txt"), "w").write("User-agent: *\nAllow: /\nSitemap: %s/sitemap.xml\n" % DOMAIN)
print("Generated:", ", ".join(PAGES))
