#!/usr/bin/env python3
"""Generates /our-story, /collection, /corporate-gifting, /contact, /cart and /checkout from index.html.
Each folder gets a copy of the site with its own title and canonical address, so
https://trillionjoy.ng/collection works with no # and no server setup.
It also applies the WhatsApp number and email from window.TJ_CONFIG (top of index.html) to every link.
Run after editing index.html:  python3 make-pages.py   (the deploy workflow also runs it)."""
import json, os, re
ROOT = os.path.dirname(os.path.abspath(__file__))
DOMAIN = "https://trillionjoy.ng"
PAGES = {
    "our-story": "Our Story | Trillion Joy",
    "collection": "The Hamper Collection | Trillion Joy",
    "corporate-gifting": "Corporate Gifting | Trillion Joy",
    "contact": "Contact & Ordering | Trillion Joy",
}
src = open(os.path.join(ROOT, "index.html"), encoding="utf-8").read()

# The WhatsApp number lives in ONE place: window.TJ_CONFIG at the top of index.html.
# Every WhatsApp link and the number shown on the contact section are brought in line with it here,
# so changing that one line (and running this script, which the deploy does) updates the whole site.
m = re.search(r'window\.TJ_CONFIG=\{"whatsapp":"(\d+)"', src)
assert m, "window.TJ_CONFIG with a whatsapp number was not found at the top of index.html"
WA = m.group(1)
assert re.fullmatch(r"234[789]\d{9}", WA), "TJ_CONFIG whatsapp must be in international form without + or spaces, e.g. 2347016799207"
WA_SHOWN = "+%s %s %s %s" % (WA[:3], WA[3:6], WA[6:9], WA[9:])
synced = re.sub(r"https://wa\.me/\d+", "https://wa.me/" + WA, src)
synced = re.sub(r'(>WhatsApp</span><span class="[^"]*">)\+[\d ]+(</span>)', lambda x: x.group(1) + WA_SHOWN + x.group(2), synced)
if synced != src:
    open(os.path.join(ROOT, "index.html"), "w", encoding="utf-8").write(synced)
    print("Updated WhatsApp links in index.html to", WA_SHOWN)
    src = synced

# The business email lives in the same place: window.TJ_CONFIG.email.
# Any other address used in mailto: links or the Google business details is treated as the old address and
# replaced everywhere it appears (links, the address shown on the page, and URL-encoded copies).
m = re.search(r'window\.TJ_CONFIG=\{[^}]*"email":"([^"]+)"', src)
assert m, "window.TJ_CONFIG with an email was not found at the top of index.html"
EMAIL = m.group(1)
assert re.fullmatch(r"[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}", EMAIL), "TJ_CONFIG email is not a valid address: %s" % EMAIL
# Online ordering switch: must be written exactly as false, "staff" or true (see DEPLOY.md, Online orders).
m = re.search(r'window\.TJ_CONFIG=(\{[^<]*?\});', src)
assert m, "window.TJ_CONFIG was not found at the top of index.html"
ORDERS_API = json.loads(m.group(1)).get("ordersApi", False)
assert ORDERS_API is False or ORDERS_API is True or ORDERS_API == "staff", \
    'TJ_CONFIG ordersApi must be false, "staff" or true, not %r' % (ORDERS_API,)
old = set(re.findall(r'mailto:([^?"\'&\s]+)', src)) | set(re.findall(r'"email":"([^"]+)"', src))
synced = src
for addr in sorted(old - {EMAIL}, key=len, reverse=True):
    synced = synced.replace(addr, EMAIL).replace(addr.replace("@", "%40"), EMAIL.replace("@", "%40"))
if synced != src:
    open(os.path.join(ROOT, "index.html"), "w", encoding="utf-8").write(synced)
    print("Updated email links in index.html to", EMAIL)
    src = synced

for slug, title in PAGES.items():
    h = re.sub(r"<title>.*?</title>", "<title>%s</title>" % title.replace("&", "&amp;"), src, count=1, flags=re.S)
    h = h.replace('<link rel="canonical" href="%s/"/>' % DOMAIN, '<link rel="canonical" href="%s/%s"/>' % (DOMAIN, slug))
    h = h.replace('<meta property="og:url" content="%s/"/>' % DOMAIN, '<meta property="og:url" content="%s/%s"/>' % (DOMAIN, slug))
    os.makedirs(os.path.join(ROOT, slug), exist_ok=True)
    open(os.path.join(ROOT, slug, "index.html"), "w", encoding="utf-8").write(h)
# App pages (/cart, /checkout): same header, footer and styles, with the page content replaced by a shell that
# assets/cart.js / assets/checkout.js fill in. Not indexed by search engines and not listed in the sitemap.
def app_page(slug, title, main, extra_head="", extra_scripts="", index=False):
    h = re.sub(r"<title>.*?</title>", "<title>%s</title>" % title, src, count=1, flags=re.S)
    h = h.replace('<link rel="canonical" href="%s/"/>' % DOMAIN, '<link rel="canonical" href="%s/%s"/>%s' % (DOMAIN, slug, "" if index else '<meta name="robots" content="noindex, follow"/>'))
    h = h.replace('<meta property="og:url" content="%s/"/>' % DOMAIN, '<meta property="og:url" content="%s/%s"/>' % (DOMAIN, slug))
    h, n = re.subn(r"<main>.*?</main>", lambda m: main, h, count=1, flags=re.S)
    assert n == 1, "could not find <main> in index.html"
    # tj-on-cart gives these pages a solid header and hides the floating WhatsApp button
    h = h.replace("<body>", '<body class="%s">' % ("tj-on-cart" if slug == "cart" else "tj-on-cart tj-on-" + slug), 1)
    if extra_head:
        assert h.count("</head>") == 1; h = h.replace("</head>", extra_head + "</head>")
    if extra_scripts:
        tag = '<script src="/assets/cart.js" defer></script>'
        assert h.count(tag) == 1, "cart.js script tag not found"; h = h.replace(tag, tag + extra_scripts)
    os.makedirs(os.path.join(ROOT, slug), exist_ok=True)
    open(os.path.join(ROOT, slug, "index.html"), "w", encoding="utf-8").write(h)

app_page("cart", "Your Cart | Trillion Joy",
         '<main id="cart" class="tj-page"><div data-cart-page><div class="container-x tj-page__inner">'
         '<h1 class="tj-page__title">Your Cart</h1>'
         '<noscript><p class="tj-note">Please turn on JavaScript to use the cart, or order on WhatsApp or by email.</p></noscript>'
         '</div></div></main>')
app_page("checkout", "Checkout | Trillion Joy",
         '<main id="checkout" class="tj-page"><div data-checkout-page><div class="container-x tj-page__inner">'
         '<h1 class="tj-page__title">Checkout</h1>'
         '<noscript><p class="tj-note">Please turn on JavaScript to check out, or order on WhatsApp or by email.</p></noscript>'
         '</div></div></main>',
         extra_head='<link rel="stylesheet" href="/assets/checkout.css"/>',
         extra_scripts='<script src="/assets/checkout.js" defer></script>')

# Privacy notice: written in docs/privacy.html (the page content only), placed in the site's header and footer here.
app_page("privacy", "Privacy Notice | Trillion Joy",
         open(os.path.join(ROOT, "docs", "privacy.html"), encoding="utf-8").read().split("-->", 1)[1].strip(),
         extra_head='<link rel="stylesheet" href="/assets/legal.css"/>', index=True)

# Server price list: the PHP order backend prices every order from this file, generated from the same
# product data the website shows, so the two can never disagree. Browser prices are never trusted.
import json, hashlib
m = re.search(r"window\.__HAMPERS=(\{.*?\});</script>", src, flags=re.S)
assert m, "window.__HAMPERS not found in index.html"
hampers = json.loads(m.group(1))["H"]
ld_prices = sorted(int(p) for p in re.findall(r'"price":"?(\d+)"?', src))
products = {}
for h in hampers:
    assert re.fullmatch(r"[a-z0-9-]{1,32}", h["id"]), "bad product id %r" % h["id"]
    assert isinstance(h["price"], int) and h["price"] > 0, "bad price for %s" % h["id"]
    products[h["id"]] = {"name": h["name"] + " Hamper", "tier": int(h["tier"]), "price_kobo": h["price"] * 100,
                         "contents": [i["name"] for i in h["items"]], "active": True}
site_prices = sorted(h["price"] for h in hampers)
assert ld_prices == sorted(site_prices * (len(ld_prices) // max(1, len(site_prices)))), \
    "JSON-LD prices %s do not match the product prices %s in index.html" % (ld_prices, site_prices)
canon = json.dumps(products, sort_keys=True, ensure_ascii=False, separators=(",", ":"))
version = hashlib.sha256(canon.encode("utf-8")).hexdigest()[:12]
def php(v, ind=""):
    if isinstance(v, bool): return "true" if v else "false"
    if isinstance(v, int): return str(v)
    if isinstance(v, str): return "'" + v.replace("\\", "\\\\").replace("'", "\\'") + "'"
    if isinstance(v, list): return "[" + ", ".join(php(x) for x in v) + "]"
    if isinstance(v, dict):
        inner = ind + "    "
        return "[\n" + "".join("%s%s => %s,\n" % (inner, php(k), php(x, inner)) for k, x in v.items()) + ind + "]"
    raise TypeError(type(v))
open(os.path.join(ROOT, "server", "src", "catalog.generated.php"), "w", encoding="utf-8").write(
    "<?php\n// GENERATED by make-pages.py from window.__HAMPERS in index.html. Do not edit by hand.\n"
    "declare(strict_types=1);\n\ndefined('TJ_APP') || exit;\n\nreturn " +
    php({"version": version, "currency": "NGN", "products": products}) + ";\n")

urls = [DOMAIN + "/"] + ["%s/%s" % (DOMAIN, s) for s in PAGES] + [DOMAIN + "/privacy"]
open(os.path.join(ROOT, "sitemap.xml"), "w").write('<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + "".join("  <url><loc>%s</loc></url>\n" % u for u in urls) + "</urlset>\n")
open(os.path.join(ROOT, "robots.txt"), "w").write("User-agent: *\nAllow: /\nSitemap: %s/sitemap.xml\n" % DOMAIN)
print("Generated:", ", ".join(list(PAGES) + ["cart", "checkout", "privacy"]), "and server price list", version)
