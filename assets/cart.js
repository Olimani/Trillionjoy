/* Trillion Joy shopping cart (Phase 1)
 * Plain JavaScript, no dependencies. Loaded on every page after the inline site scripts.
 *
 * - Product names, prices and images come from window.__HAMPERS (the same data the page uses),
 *   so the cart can never show a price that differs from the website.
 * - Only product ids and quantities are stored in localStorage. Prices are always looked up again,
 *   so editing localStorage cannot change a price.
 * - No payment is taken. TJCart.toCheckoutPayload() returns the cart in a shape a future secure
 *   checkout / Paystack backend can accept; that backend must re-price every item itself.
 */
(function () {
  "use strict";

  // WhatsApp number and email come from window.TJ_CONFIG at the top of index.html (the single source).
  var SITE = window.TJ_CONFIG || {};
  var CONFIG = {
    storageKey: "tj_cart_v1",
    maxQty: 99, // per hamper line; larger orders go through corporate gifting
    currency: "NGN",
    whatsapp: SITE.whatsapp,
    email: SITE.email,
    // Online ordering (Phase 3). TJ_CONFIG.ordersApi: false = off (default), "staff" = customers still use
    // WhatsApp/email but staff can open /checkout#staff-test, true = live (no staff test mode). Anything else
    // counts as false.
    ordersApi: SITE.ordersApi === true,
    staffTestAllowed: SITE.ordersApi === "staff",
    ordersEndpoint: "/api/orders.php",
    paymentsEndpoint: "/api/payments.php",
    privacyUrl: "/privacy",
    cartUrl: "/cart",
    checkoutUrl: "/checkout",
    shopUrl: "/collection"
  };

  /* ---------- catalogue (from the page's own data) ---------- */
  var CATALOG = {};
  ((window.__HAMPERS && window.__HAMPERS.H) || []).forEach(function (h) {
    CATALOG[h.id] = {
      id: h.id,
      name: h.name,
      tier: h.tier,
      price: h.price,
      tagline: h.tagline,
      image: h.image + ".webp",
      imageAlt: h.imageAlt
    };
  });

  /* ---------- helpers ---------- */
  var naira = function (n) { return "₦" + Number(n).toLocaleString("en-NG"); };
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = function (t) {
    return String(t).replace(/[&<>"']/g, function (c) {
      return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c];
    });
  };
  var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /** Returns a whole number 1..maxQty, or null when the value is not a usable quantity. */
  function cleanQty(v) {
    if (typeof v === "string") { v = v.trim(); if (!/^\d+$/.test(v)) return null; }
    var n = Number(v);
    if (!isFinite(n) || Math.floor(n) !== n || n < 1) return null;
    return Math.min(n, CONFIG.maxQty);
  }

  /* ---------- storage (falls back to memory if localStorage is blocked) ---------- */
  var memory = null;
  function readRaw() {
    try { return window.localStorage.getItem(CONFIG.storageKey); } catch (e) { return memory; }
  }
  function writeRaw(v) {
    try { window.localStorage.setItem(CONFIG.storageKey, v); } catch (e) { memory = v; }
  }

  /** Reads and repairs saved items: drops unknown products, merges duplicates, clamps quantities. */
  function load() {
    var data;
    try { data = JSON.parse(readRaw() || "null"); } catch (e) { data = null; }
    var list = data && Array.isArray(data.items) ? data.items : [];
    var out = [], seen = {};
    list.forEach(function (it) {
      if (!it || !CATALOG.hasOwnProperty(it.id)) return;
      var q = cleanQty(it.qty);
      if (q === null) return;
      if (seen.hasOwnProperty(it.id)) {
        out[seen[it.id]].qty = Math.min(out[seen[it.id]].qty + q, CONFIG.maxQty);
      } else {
        seen[it.id] = out.length;
        out.push({ id: it.id, qty: q });
      }
    });
    return out;
  }

  var items = load();
  var listeners = [];

  function save(change) {
    writeRaw(JSON.stringify({ v: 1, items: items, updatedAt: new Date().toISOString() }));
    emit(change || {});
  }
  function emit(change) {
    listeners.forEach(function (fn) { try { fn(change); } catch (e) { /* keep others running */ } });
    try { document.dispatchEvent(new CustomEvent("tj:cart", { detail: change })); } catch (e) {}
  }
  function find(id) {
    for (var i = 0; i < items.length; i++) if (items[i].id === id) return i;
    return -1;
  }

  /* ---------- public cart API ---------- */
  var Cart = {
    config: CONFIG,
    catalog: CATALOG,
    /** [{id, qty, product, lineTotal}] in the order they were added */
    lines: function () {
      return items.map(function (it) {
        var p = CATALOG[it.id];
        return { id: it.id, qty: it.qty, product: p, lineTotal: p.price * it.qty };
      });
    },
    count: function () { return items.reduce(function (s, it) { return s + it.qty; }, 0); },
    subtotal: function () { return items.reduce(function (s, it) { return s + CATALOG[it.id].price * it.qty; }, 0); },
    qtyOf: function (id) { var i = find(id); return i < 0 ? 0 : items[i].qty; },
    /** Adds qty (default 1). Adding a product already in the cart raises its quantity instead of adding a second line. */
    add: function (id, qty) {
      if (!CATALOG.hasOwnProperty(id)) return false;
      var q = qty === undefined ? 1 : cleanQty(qty);
      if (q === null) return false;
      var i = find(id), capped = false;
      if (i < 0) { items.push({ id: id, qty: q }); }
      else {
        var next = items[i].qty + q;
        capped = next > CONFIG.maxQty;
        items[i].qty = Math.min(next, CONFIG.maxQty);
      }
      save({ type: "add", id: id, capped: capped });
      return true;
    },
    /** Sets an exact quantity (1..maxQty). Invalid values are refused and the cart is left unchanged. */
    setQty: function (id, qty) {
      var i = find(id), q = cleanQty(qty);
      if (i < 0 || q === null) return false;
      if (items[i].qty === q) return true;
      items[i].qty = q;
      save({ type: "qty", id: id });
      return true;
    },
    increment: function (id) { var q = Cart.qtyOf(id); return q > 0 && q < CONFIG.maxQty ? Cart.setQty(id, q + 1) : false; },
    decrement: function (id) { var q = Cart.qtyOf(id); return q > 1 ? Cart.setQty(id, q - 1) : false; },
    remove: function (id) {
      var i = find(id);
      if (i < 0) return false;
      items.splice(i, 1);
      save({ type: "remove", id: id });
      return true;
    },
    clear: function () { items = []; save({ type: "clear" }); },
    onChange: function (fn) { listeners.push(fn); },
    /** Cart in a server-friendly shape for a later checkout step. Amounts also given in kobo for Paystack.
     *  The server must look up prices itself and never trust these numbers. */
    toCheckoutPayload: function () {
      var lines = Cart.lines();
      return {
        currency: CONFIG.currency,
        items: lines.map(function (l) {
          return {
            product_id: l.id,
            name: l.product.name + " Hamper",
            quantity: l.qty,
            unit_price: l.product.price,
            unit_price_kobo: l.product.price * 100,
            line_total: l.lineTotal
          };
        }),
        item_count: Cart.count(),
        subtotal: Cart.subtotal(),
        subtotal_kobo: Cart.subtotal() * 100,
        created_at: new Date().toISOString()
      };
    }
  };
  window.TJCart = Cart;

  // Another tab changed the cart: pick it up.
  window.addEventListener("storage", function (e) {
    if (e.key !== CONFIG.storageKey) return;
    items = load();
    emit({ type: "sync" });
  });

  /* ---------- order messages (existing WhatsApp / email ordering, now with the whole cart) ---------- */
  function orderLines() {
    return Cart.lines().map(function (l) {
      return "- " + l.qty + " x " + l.product.name + " Hamper (" + naira(l.product.price) + " each) = " + naira(l.lineTotal);
    });
  }
  function waLink() {
    var m = ["Hello Trillion Joy, I would like to place an order for:", ""]
      .concat(orderLines(), ["", "Subtotal: " + naira(Cart.subtotal()), "", "Please provide the next steps."]).join("\n");
    return "https://wa.me/" + CONFIG.whatsapp + "?text=" + encodeURIComponent(m);
  }
  function mailLink() {
    var b = ["Hello Trillion Joy,", "", "I want to place an order for:", ""]
      .concat(orderLines(), ["", "Subtotal: " + naira(Cart.subtotal()), "",
        "I confirm that I have read and understood the package details, including all the items and inclusions, as outlined in your brochure.",
        "Kindly provide the next steps to complete my order.", "",
        "My name is: ", "My phone number is: ", "My delivery address is: ", "",
        "Thank you. I look forward to hearing from you."]).join("\r\n");
    return "mailto:" + CONFIG.email + "?subject=" + encodeURIComponent("Order: " + Cart.count() + " hamper" + (Cart.count() === 1 ? "" : "s") + " (" + naira(Cart.subtotal()) + ")") + "&body=" + encodeURIComponent(b);
  }

  /* ---------- icons ---------- */
  var ICON = {
    bag: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7V5.5a3 3 0 0 1 6 0V7"/></svg>',
    bagLarge: '<svg viewBox="0 0 24 24" width="44" height="44" fill="none" stroke="currentColor" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 7h12l1 13H5L6 7z"/><path d="M9 7V5.5a3 3 0 0 1 6 0V7"/></svg>',
    close: '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    minus: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>',
    plus: '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    check: '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
    wa: '<svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M12.04 2a9.9 9.9 0 0 0-8.46 15.03L2 22l5.1-1.34A9.9 9.9 0 1 0 12.04 2zm0 1.8a8.1 8.1 0 1 1-4.13 15.08l-.3-.18-3.02.8.8-2.94-.2-.31A8.1 8.1 0 0 1 12.04 3.8zm-3.1 3.6c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.5s1.07 2.9 1.22 3.1c.15.2 2.1 3.2 5.08 4.5 2.5 1.08 3 .87 3.55.82.54-.05 1.74-.71 1.98-1.4.25-.7.25-1.3.17-1.42-.07-.12-.27-.2-.57-.35-.3-.15-1.74-.86-2.01-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.65.07-.3-.15-1.27-.47-2.42-1.5-.9-.8-1.5-1.78-1.67-2.08-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.62-.92-2.22-.24-.57-.49-.5-.67-.5z"/></svg>',
    mail: '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-10 7L2 7"/></svg>'
  };

  /* ---------- shared markup ---------- */
  function lineHTML(l, isNew) {
    var p = l.product, max = CONFIG.maxQty;
    return '<li class="tj-line' + (isNew ? " tj-line--new" : "") + '" data-line="' + esc(l.id) + '">' +
      '<div class="tj-line__media"><img src="' + esc(p.image) + '" alt="' + esc(p.imageAlt) + '" loading="lazy" width="96" height="96"/></div>' +
      '<div class="tj-line__info">' +
        '<p class="tj-line__tier">Tier ' + p.tier + '</p>' +
        '<h3 class="tj-line__name">' + esc(p.name) + ' Hamper</h3>' +
        '<p class="tj-line__unit">' + naira(p.price) + ' each</p>' +
        '<div class="tj-line__controls">' +
          '<div class="tj-qty" role="group" aria-label="Quantity of ' + esc(p.name) + '">' +
            '<button type="button" class="tj-qty__btn" data-qty-dec aria-label="Decrease quantity of ' + esc(p.name) + '"' + (l.qty <= 1 ? " disabled" : "") + '>' + ICON.minus + '</button>' +
            '<input class="tj-qty__input" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="2" autocomplete="off" value="' + l.qty + '" aria-label="Quantity of ' + esc(p.name) + ' (1 to ' + max + ')" data-qty-input/>' +
            '<button type="button" class="tj-qty__btn" data-qty-inc aria-label="Increase quantity of ' + esc(p.name) + '"' + (l.qty >= max ? " disabled" : "") + '>' + ICON.plus + '</button>' +
          '</div>' +
          '<button type="button" class="tj-remove" data-remove aria-label="Remove ' + esc(p.name) + ' from cart">Remove</button>' +
        '</div>' +
      '</div>' +
      '<p class="tj-line__total" aria-label="Line total">' + naira(l.lineTotal) + '</p>' +
    '</li>';
  }
  function emptyHTML(inDrawer) {
    return '<div class="tj-empty">' +
      '<span class="tj-empty__icon">' + ICON.bagLarge + '</span>' +
      '<p class="tj-empty__title">Your cart is empty</p>' +
      '<p class="tj-empty__text">Discover our three tiers of luxury hampers, each beautifully curated for gifting.</p>' +
      '<a href="' + CONFIG.shopUrl + '" class="btn-red tj-empty__btn"' + (inDrawer ? " data-cart-continue" : "") + '>Continue shopping</a>' +
    '</div>';
  }
  function countLabel(n) { return n + " item" + (n === 1 ? "" : "s"); }

  /* ---------- live region ---------- */
  var live = document.createElement("div");
  live.className = "tj-sr";
  live.setAttribute("aria-live", "polite");
  live.setAttribute("role", "status");
  document.body.appendChild(live);
  function announce(t) { live.textContent = ""; setTimeout(function () { live.textContent = t; }, 60); }

  /* ---------- header counter ---------- */
  function renderBadges(bump) {
    var n = Cart.count();
    $$("[data-cart-count]").forEach(function (b) {
      b.textContent = n > 99 ? "99+" : String(n);
      b.classList.toggle("is-empty", n === 0);
      if (bump && !reduceMotion) { b.classList.remove("is-bump"); void b.offsetWidth; b.classList.add("is-bump"); }
    });
    $$("[data-cart-open]").forEach(function (a) { a.setAttribute("aria-label", "Cart, " + countLabel(n)); });
  }

  /* ---------- quantity / remove controls (shared by drawer and cart page) ---------- */
  function wireLines(root) {
    root.addEventListener("click", function (e) {
      var line = e.target.closest && e.target.closest("[data-line]");
      if (!line || !root.contains(line)) return;
      var id = line.getAttribute("data-line");
      if (e.target.closest("[data-qty-inc]")) { Cart.increment(id); focusAfter(root, id, "[data-qty-inc]"); }
      else if (e.target.closest("[data-qty-dec]")) { Cart.decrement(id); focusAfter(root, id, "[data-qty-dec]"); }
      else if (e.target.closest("[data-remove]")) { removeAnimated(line, id); }
    });
    // Typing: digits only; the quantity is applied when the field loses focus or Enter is pressed.
    root.addEventListener("input", function (e) {
      if (!e.target.matches("[data-qty-input]")) return;
      var v = e.target.value.replace(/\D/g, "").slice(0, 2);
      if (v !== e.target.value) e.target.value = v;
    });
    root.addEventListener("keydown", function (e) {
      if (e.target.matches && e.target.matches("[data-qty-input]") && e.key === "Enter") { e.preventDefault(); commitInput(e.target); }
    });
    root.addEventListener("change", function (e) {
      if (e.target.matches("[data-qty-input]")) commitInput(e.target);
    });
  }
  function commitInput(input) {
    var line = input.closest("[data-line]"), id = line.getAttribute("data-line");
    var raw = input.value.replace(/\D/g, ""), n = raw === "" ? NaN : Number(raw);
    var current = Cart.qtyOf(id);
    if (!isFinite(n) || n < 1) { input.value = current; announce("Quantity must be at least 1. Use Remove to take a hamper out of your cart."); return; }
    if (n > CONFIG.maxQty) { n = CONFIG.maxQty; announce("The most you can order online is " + CONFIG.maxQty + " per hamper. For larger orders, please use corporate gifting."); }
    if (n === current) { input.value = current; return; }
    Cart.setQty(id, n);
    var root = input.closest("[data-cart-lines-root]");
    if (root) focusAfter(root, id, "[data-qty-input]");
  }
  function focusAfter(root, id, sel) {
    setTimeout(function () {
      var el = $('[data-line="' + id + '"] ' + sel, root);
      if (el && !el.disabled) el.focus();
      else { var inp = $('[data-line="' + id + '"] [data-qty-input]', root); if (inp) inp.focus(); }
    }, 0);
  }
  function removeAnimated(line, id) {
    var name = CATALOG[id].name;
    var done = function () {
      if (done.ran) return; done.ran = true;
      Cart.remove(id);
      announce(name + " Hamper removed from your cart.");
    };
    if (reduceMotion) return done();
    line.style.height = line.offsetHeight + "px";
    void line.offsetWidth;
    line.classList.add("tj-line--leaving");
    line.addEventListener("transitionend", function (ev) { if (ev.propertyName === "height") done(); });
    setTimeout(done, 450);
  }

  /* ---------- slide-out drawer ---------- */
  var drawerRoot, drawer, lastFocus = null, prevOverflow = "", newId = null;

  function buildDrawer() {
    drawerRoot = document.createElement("div");
    drawerRoot.className = "tj-drawer-root";
    drawerRoot.hidden = true;
    drawerRoot.innerHTML =
      '<div class="tj-backdrop" data-cart-close></div>' +
      '<aside class="tj-drawer" role="dialog" aria-modal="true" aria-labelledby="tj-drawer-title" tabindex="-1">' +
        '<div class="tj-drawer__head">' +
          '<div><p class="tj-eyebrow">Trillion Joy</p><h2 id="tj-drawer-title" class="tj-drawer__title">Your Cart <span class="tj-drawer__count" data-drawer-count></span></h2></div>' +
          '<button type="button" class="tj-icon-btn" data-cart-close aria-label="Close cart">' + ICON.close + '</button>' +
        '</div>' +
        '<div class="tj-drawer__body" data-cart-lines-root><div data-drawer-lines></div></div>' +
        '<div class="tj-drawer__foot" data-drawer-foot></div>' +
      '</aside>';
    document.body.appendChild(drawerRoot);
    drawer = $(".tj-drawer", drawerRoot);
    wireLines($("[data-cart-lines-root]", drawerRoot));
    drawerRoot.addEventListener("click", function (e) {
      if (e.target.closest("[data-cart-close]")) { e.preventDefault(); closeDrawer(); }
      else if (e.target.closest("[data-cart-continue]")) {
        // Let the link carry on (the site's own script scrolls to the collection), just close first.
        closeDrawer(true);
      }
    });
    drawerRoot.addEventListener("keydown", function (e) {
      if (e.key === "Escape") { e.stopPropagation(); closeDrawer(); return; }
      if (e.key !== "Tab") return;
      var f = $$('a[href],button:not([disabled]),input,[tabindex="0"]', drawer).filter(function (x) { return x.offsetParent !== null; });
      if (!f.length) return;
      var a = f[0], z = f[f.length - 1];
      if (e.shiftKey && (document.activeElement === a || document.activeElement === drawer)) { e.preventDefault(); z.focus(); }
      else if (!e.shiftKey && document.activeElement === z) { e.preventDefault(); a.focus(); }
    });
  }

  function renderDrawer() {
    if (!drawerRoot) return;
    var lines = Cart.lines(), n = Cart.count();
    $("[data-drawer-count]", drawerRoot).textContent = n ? "(" + n + ")" : "";
    var list = $("[data-drawer-lines]", drawerRoot), foot = $("[data-drawer-foot]", drawerRoot);
    if (!lines.length) {
      list.innerHTML = emptyHTML(true);
      foot.innerHTML = "";
      foot.hidden = true;
      return;
    }
    list.innerHTML = '<ul class="tj-lines" aria-label="Items in your cart">' + lines.map(function (l) { return lineHTML(l, l.id === newId); }).join("") + "</ul>";
    foot.hidden = false;
    foot.innerHTML =
      '<div class="tj-sum-row"><span>Subtotal <small>(' + countLabel(n) + ')</small></span><strong>' + naira(Cart.subtotal()) + '</strong></div>' +
      '<p class="tj-note">Subtotal covers the hampers only. Delivery charges are confirmed separately by our team. No payment is taken on this website.</p>' +
      '<a href="' + CONFIG.checkoutUrl + '" class="btn-gold tj-btn-block tj-btn-gold" data-checkout-link>Proceed to checkout</a>' +
      '<div class="tj-drawer__links"><a href="' + CONFIG.cartUrl + '" class="tj-text-btn">View cart</a><button type="button" class="tj-text-btn" data-cart-close>Continue shopping</button></div>';
  }

  function isOpen() { return drawerRoot && !drawerRoot.hidden && drawerRoot.classList.contains("is-open"); }

  function openDrawer() {
    if (!drawerRoot) return;
    if (isOpen()) return;
    lastFocus = document.activeElement;
    renderDrawer();
    drawerRoot.hidden = false;
    void drawerRoot.offsetWidth;
    drawerRoot.classList.add("is-open");
    prevOverflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    setTimeout(function () { var c = $("[data-cart-close].tj-icon-btn", drawerRoot); (c || drawer).focus(); }, reduceMotion ? 0 : 80);
  }

  function closeDrawer(keepFocus) {
    if (!isOpen()) return;
    drawerRoot.classList.remove("is-open");
    document.body.style.overflow = prevOverflow;
    var hide = function () { if (!drawerRoot.classList.contains("is-open")) drawerRoot.hidden = true; };
    if (reduceMotion) hide(); else setTimeout(hide, 420);
    if (!keepFocus && lastFocus && lastFocus.focus && document.contains(lastFocus)) lastFocus.focus();
  }
  Cart.open = openDrawer;
  Cart.naira = naira;
  Cart.esc = esc;
  Cart.icons = ICON;
  Cart.close = closeDrawer;

  /* ---------- cart page (/cart) ---------- */
  var page = $("[data-cart-page]");

  function buildPage() {
    page.innerHTML =
      '<div class="container-x tj-page__inner">' +
        '<nav class="tj-crumbs" aria-label="Breadcrumb"><a href="/">Home</a><span aria-hidden="true">/</span><a href="' + CONFIG.shopUrl + '">The Collection</a><span aria-hidden="true">/</span><span aria-current="page">Cart</span></nav>' +
        '<p class="tj-eyebrow tj-eyebrow--dark">Your selection</p>' +
        '<h1 class="tj-page__title">Your Cart</h1>' +
        '<span class="rule tj-page__rule"></span>' +
        '<div class="tj-page__grid" data-page-grid>' +
          '<div class="tj-page__lines" data-cart-lines-root><div data-page-lines></div></div>' +
          '<aside class="tj-summary" aria-labelledby="tj-summary-title" data-page-summary></aside>' +
        '</div>' +
      '</div>';
    wireLines($("[data-cart-lines-root]", page));
    page.addEventListener("click", function (e) {
      if (e.target.closest("[data-cart-clear]")) {
        if (window.confirm("Remove all hampers from your cart?")) { Cart.clear(); announce("Your cart is now empty."); }
      }
    });
  }

  function renderPage() {
    if (!page) return;
    var lines = Cart.lines(), n = Cart.count();
    var grid = $("[data-page-grid]", page), list = $("[data-page-lines]", page), sum = $("[data-page-summary]", page);
    grid.classList.toggle("is-empty", !lines.length);
    if (!lines.length) { list.innerHTML = emptyHTML(false); sum.innerHTML = ""; sum.hidden = true; return; }
    sum.hidden = false;
    list.innerHTML = '<ul class="tj-lines tj-lines--page" aria-label="Items in your cart">' + lines.map(function (l) { return lineHTML(l, false); }).join("") + "</ul>" +
      '<div class="tj-page__after"><a href="' + CONFIG.shopUrl + '" class="tj-text-btn">&larr; Continue shopping</a><button type="button" class="tj-text-btn" data-cart-clear>Clear cart</button></div>';
    sum.innerHTML =
      '<h2 id="tj-summary-title" class="tj-summary__title">Order summary</h2>' +
      '<dl class="tj-summary__rows">' +
        lines.map(function (l) { return '<div><dt>' + l.qty + ' &times; ' + esc(l.product.name) + '</dt><dd>' + naira(l.lineTotal) + '</dd></div>'; }).join("") +
        '<div class="tj-summary__muted"><dt>Delivery</dt><dd>Confirmed with our team</dd></div>' +
      '</dl>' +
      '<div class="tj-sum-row tj-sum-row--lg"><span>Subtotal <small>(' + countLabel(n) + ')</small></span><strong>' + naira(Cart.subtotal()) + '</strong></div>' +
      '<p class="tj-summary__hint">Hampers only. Delivery charges are confirmed separately.</p>' +
      '<div class="tj-summary__actions">' +
        '<a href="' + CONFIG.checkoutUrl + '" class="btn-red tj-btn-block" data-checkout-link>Proceed to checkout</a>' +
      '</div>' +
      ((CONFIG.whatsapp || CONFIG.email) ? '<div class="tj-quick"><p class="tj-quick__label">Or send your cart directly</p><div class="tj-quick__row">' +
        (CONFIG.whatsapp ? '<a href="' + esc(waLink()) + '" target="_blank" rel="noopener noreferrer" class="tj-quick__btn" data-quick-wa>' + ICON.wa + ' WhatsApp</a>' : '') +
        (CONFIG.email ? '<a href="' + esc(mailLink()) + '" class="tj-quick__btn" data-quick-mail>' + ICON.mail + ' Email</a>' : '') +
      '</div></div>' : '') +
      '<p class="tj-note">No payment is taken on this website. Our team confirms availability, delivery and payment with you directly.</p>';
  }

  /* ---------- add to cart buttons ---------- */
  function wireAddButtons() {
    document.addEventListener("click", function (e) {
      var b = e.target.closest && e.target.closest("[data-add-to-cart]");
      if (!b) return;
      e.preventDefault();
      var id = b.getAttribute("data-add-to-cart");
      if (!CATALOG.hasOwnProperty(id)) return;
      var before = Cart.qtyOf(id);
      if (before >= CONFIG.maxQty) {
        announce("You already have the maximum of " + CONFIG.maxQty + " " + CATALOG[id].name + " hampers in your cart.");
        openDrawer();
        return;
      }
      newId = id;
      Cart.add(id, 1);
      buttonAdded(b);
      announce(CATALOG[id].name + " Hamper added to your cart. Cart has " + countLabel(Cart.count()) + ".");
      // If the hamper detail window is open, close it so the drawer is not hidden behind it.
      var dlgClose = $("#dlg #xbtn");
      if (dlgClose) dlgClose.click();
      if (page) { renderPage(); return; }
      openDrawer();
      setTimeout(function () { newId = null; }, 1200);
    });
  }
  function buttonAdded(b) {
    if (b._tjTimer) clearTimeout(b._tjTimer);
    if (!b._tjLabel) b._tjLabel = b.innerHTML;
    b.classList.add("is-added");
    b.innerHTML = ICON.check + " Added to cart";
    b._tjTimer = setTimeout(function () { b.classList.remove("is-added"); b.innerHTML = b._tjLabel; }, 1800);
  }

  /* ---------- header cart button ---------- */
  function wireOpenButtons() {
    document.addEventListener("click", function (e) {
      var a = e.target.closest && e.target.closest("[data-cart-open]");
      if (!a || e.metaKey || e.ctrlKey || e.shiftKey || e.button !== 0) return;
      e.preventDefault();
      if (page) { page.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" }); return; }
      openDrawer();
    });
  }

  /* ---------- start ---------- */
  buildDrawer();
  if (page) buildPage();
  wireAddButtons();
  wireOpenButtons();
  Cart.onChange(function (c) {
    renderBadges(c.type === "add");
    renderDrawer();
    renderPage();
  });
  renderBadges(false);
  renderDrawer();
  renderPage();
  // Save the repaired cart back if anything was dropped or merged on load.
  if (readRaw() !== null) writeRaw(JSON.stringify({ v: 1, items: items, updatedAt: new Date().toISOString() }));
  document.documentElement.classList.add("tj-cart-ready");
})();
