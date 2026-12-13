/* Trillion Joy checkout (Phase 2)
 * Runs only on /checkout. Needs assets/cart.js (window.TJCart) to load first.
 *
 * What this does:  collects and validates customer + delivery details, shows an order summary built from the
 *                  site's own product data, and a final review. The order is then either
 *                  - placed online (POST /api/orders.php, Phase 3), when TJ_CONFIG.ordersApi is true, or when it is
 *                    "staff" and a staff member has turned on staff test mode (/checkout#staff-test), or
 *                  - sent to the team through WhatsApp / email (always available as a fallback).
 * What it does NOT do: take payment, calculate delivery, or mark anything as paid. The server prices every
 *                  order from its own product list; the browser's prices are only compared, never trusted.
 *
 * Future payment: TJCheckout.buildOrder() returns the order in the shape a server endpoint should accept.
 * It sends product ids and quantities only; the server must price every item from its own product list
 * (never from the browser) before starting a Paystack transaction.
 */
(function () {
  "use strict";
  var root = document.querySelector("[data-checkout-page]");
  var Cart = window.TJCart;
  if (!root || !Cart) return;

  var CONFIG = Cart.config, naira = Cart.naira, esc = Cart.esc, ICON = Cart.icons;
  var STORE_KEY = "tj_checkout_v1"; // sessionStorage: this tab only, cleared when the tab closes
  var DELIVERY_MESSAGE_1 = "Our team will contact you with the delivery details once your order is ready.";
  var DELIVERY_MESSAGE_2 = "Thank you for choosing Trillion Joy!";
  var reduceMotion = window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  /* ---------- online ordering switch and staff test mode ---------- */
  // Staff test mode exists only while TJ_CONFIG.ordersApi is "staff". With false (the default) or true (live),
  // #staff-test does nothing at all, and any token left in this tab from earlier is forgotten.
  var STAFF_KEY = "tj_staff_test_token";
  function staffToken() { try { return window.sessionStorage.getItem(STAFF_KEY) || ""; } catch (e) { return ""; } }
  function forgetStaffToken() { try { window.sessionStorage.removeItem(STAFF_KEY); } catch (e) {} }
  if (!CONFIG.staffTestAllowed || location.hash === "#staff-test-off") {
    forgetStaffToken();
  } else if (location.hash === "#staff-test" && !staffToken()) {
    var t = window.prompt("Staff test mode: paste the staff test token from the private server config.");
    if (t && t.trim().length >= 32) { try { window.sessionStorage.setItem(STAFF_KEY, t.trim()); } catch (e) {} }
  }
  var STAFF = CONFIG.staffTestAllowed === true && !!staffToken();
  var ONLINE = CONFIG.ordersApi === true || STAFF;

  var STATES = ["Abia", "Adamawa", "Akwa Ibom", "Anambra", "Bauchi", "Bayelsa", "Benue", "Borno", "Cross River", "Delta",
    "Ebonyi", "Edo", "Ekiti", "Enugu", "Federal Capital Territory (Abuja)", "Gombe", "Imo", "Jigawa", "Kaduna", "Kano",
    "Katsina", "Kebbi", "Kogi", "Kwara", "Lagos", "Nasarawa", "Niger", "Ogun", "Ondo", "Osun", "Oyo", "Plateau",
    "Rivers", "Sokoto", "Taraba", "Yobe", "Zamfara"];

  var FIELDS = [
    { key: "name", label: "Full name", group: "customer", type: "text", autocomplete: "name", required: true },
    { key: "email", label: "Email address", group: "customer", type: "email", autocomplete: "email", required: true, inputmode: "email" },
    { key: "phone", label: "Phone number", group: "customer", type: "tel", autocomplete: "tel", required: true, inputmode: "tel", hint: "e.g. 0803 123 4567, or an international number starting with +" },
    { key: "state", label: "State", group: "delivery", type: "select", autocomplete: "address-level1", required: true },
    { key: "city", label: "City / Local Government Area", group: "delivery", type: "text", autocomplete: "address-level2", required: true },
    { key: "address", label: "Full delivery address", group: "delivery", type: "textarea", autocomplete: "street-address", required: true, rows: 3, hint: "House number, street, area and a nearby landmark" },
    { key: "notes", label: "Additional delivery instructions", group: "delivery", type: "textarea", required: false, rows: 3, max: 500, hint: "Optional, e.g. best time to deliver or gate code" }
  ];

  /* ---------- validation ---------- */
  function clean(v) { return String(v == null ? "" : v).replace(/\s+/g, " ").trim(); }

  /** Nigerian mobile (0803…, +234 803…, 234803…) or an international number starting with + / 00. Returns E.164 or null. */
  function normalisePhone(v) {
    var s = String(v || "").replace(/[\s().\-]/g, "");
    if (/^00/.test(s)) s = "+" + s.slice(2);
    var ng = s.match(/^(?:\+?234|0)([789][01]\d{8})$/);
    if (ng) return "+234" + ng[1];
    if (/^\+234/.test(s)) return null; // +234 but not a valid Nigerian mobile
    if (/^\+[1-9]\d{7,14}$/.test(s)) return s;
    return null;
  }

  // Names: letters in any language (with their accent marks). Between parts: one space, hyphen or apostrophe, or a
  // full stop optionally followed by a space or hyphen (initials and titles: "Ada O. Okafor", "Dr. Ada"). A name may
  // end with a full stop. One-word names are fine. The same rule runs on the server (server/src/Validator.php).
  var NAME_RE, LETTER_RE;
  try { NAME_RE = new RegExp("^\\p{L}\\p{M}*(?:(?:\\.[ \\-]?|[ '\\-])?\\p{L}\\p{M}*)*\\.?$", "u"); LETTER_RE = new RegExp("\\p{L}", "gu"); }
  catch (e) { NAME_RE = /^[A-Za-z\u00C0-\u024F\u1E00-\u1EFF][\u0300-\u036F]*(?:(?:\.[ \-]?|[ '\-])?[A-Za-z\u00C0-\u024F\u1E00-\u1EFF][\u0300-\u036F]*)*\.?$/; LETTER_RE = /[A-Za-z\u00C0-\u024F\u1E00-\u1EFF]/g; }
  var EMAIL_RE = /^[A-Za-z0-9!#$%&'*+\/=?^_`{|}~-]+(?:\.[A-Za-z0-9!#$%&'*+\/=?^_`{|}~-]+)*@(?:[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?\.)+[A-Za-z]{2,}$/;
  function normaliseName(v) {
    v = String(v == null ? "" : v);
    if (v.normalize) v = v.normalize("NFC");
    return clean(v.replace(/[\u200B-\u200F\u202A-\u202E\u2060-\u2064\uFEFF]/g, "")).replace(/[\u2018\u2019\u02BC]/g, "'").replace(/[\u2010\u2011]/g, "-");
  }

  var RULES = {
    name: function (v) {
      v = normaliseName(v);
      if (!v) return "Please enter your full name.";
      if (v.length > 80) return "Please keep your name under 80 characters.";
      if (!NAME_RE.test(v)) return "Please use letters only. You can use a space, hyphen, apostrophe or full stop between names.";
      if ((v.match(LETTER_RE) || []).length < 2) return "Please enter your full name.";
      return "";
    },
    email: function (v) {
      v = clean(v);
      if (!v) return "Please enter your email address.";
      if (v.length > 254 || !EMAIL_RE.test(v)) return "Please enter a real email address, like name@example.com.";
      return "";
    },
    phone: function (v) {
      if (!clean(v)) return "Please enter your phone number.";
      if (!normalisePhone(v)) return "Please enter a real phone number, like 0803 123 4567, or one that starts with +.";
      return "";
    },
    state: function (v) { return STATES.indexOf(v) < 0 ? "Please choose the delivery state." : ""; },
    city: function (v) {
      v = clean(v);
      if (v.length < 2) return "Please enter the city or Local Government Area.";
      if (v.length > 80) return "Please keep this under 80 characters.";
      if (!/[A-Za-z]/.test(v)) return "Please enter a valid city or Local Government Area.";
      return "";
    },
    address: function (v) {
      v = clean(v);
      if (!v) return "Please enter the full delivery address.";
      if (v.length < 10 || !/[A-Za-z]/.test(v)) return "Please enter the full address, including the house number and street.";
      if (v.length > 300) return "Please keep the address under 300 characters.";
      return "";
    },
    notes: function (v) { return String(v || "").trim().length > 500 ? "Please keep delivery instructions under 500 characters." : ""; }
  };

  function validateAll(values) {
    var errors = {};
    FIELDS.forEach(function (f) { var e = RULES[f.key](values[f.key]); if (e) errors[f.key] = e; });
    return errors;
  }

  /* ---------- tab storage ---------- */
  function loadState() {
    try { var d = JSON.parse(window.sessionStorage.getItem(STORE_KEY) || "null"); if (d && d.v === 1) return d; } catch (e) {}
    return { v: 1, values: {}, step: "details", reference: null };
  }
  var state = loadState();
  if (!state.startedAt) state.startedAt = Date.now();
  function saveState() { try { window.sessionStorage.setItem(STORE_KEY, JSON.stringify(state)); } catch (e) {} }
  function values() { var o = {}; FIELDS.forEach(function (f) { o[f.key] = state.values[f.key] || ""; }); return o; }

  // Reference for WhatsApp / email orders. When online ordering is on, these fallback orders use TJW- so
  // staff can tell them apart from online orders, whose TJ- reference is made by the server.
  function reference() {
    var prefix = ONLINE ? "TJW-" : "TJ-";
    if (state.reference && state.reference.indexOf(prefix) !== 0) state.reference = null;
    if (!state.reference) {
      var d = new Date(), p = function (n) { return (n < 10 ? "0" : "") + n; };
      var abc = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789", r = "";
      var rnd = window.crypto && window.crypto.getRandomValues ? window.crypto.getRandomValues(new Uint32Array(5)) : [0, 0, 0, 0, 0].map(function () { return Math.random() * 1e9; });
      for (var i = 0; i < 5; i++) r += abc[rnd[i] % abc.length];
      state.reference = prefix + String(d.getFullYear()).slice(2) + p(d.getMonth() + 1) + p(d.getDate()) + "-" + r;
      saveState();
    }
    return state.reference;
  }

  /* ---------- order (shape for a future secure server endpoint) ---------- */
  function buildOrder() {
    var v = values(), lines = Cart.lines();
    return {
      schema: "trillionjoy.order/1",
      reference: reference(),
      created_at: new Date().toISOString(),
      currency: CONFIG.currency,
      customer: { full_name: clean(v.name), email: clean(v.email).toLowerCase(), phone: clean(v.phone), phone_e164: normalisePhone(v.phone) },
      delivery: { state: v.state, city_lga: clean(v.city), address: clean(v.address), instructions: String(v.notes || "").trim() },
      // The only order data a server should trust: which hampers and how many.
      items: lines.map(function (l) { return { product_id: l.id, quantity: l.qty }; }),
      // Shown to the customer; for reference only. The server must recalculate from its own product list.
      display: {
        items: lines.map(function (l) { return { product_id: l.id, name: l.product.name + " Hamper", quantity: l.qty, unit_price: l.product.price, line_total: l.lineTotal }; }),
        hamper_subtotal: Cart.subtotal(),
        note: "Display values only. Do not use for payment; recalculate on the server."
      },
      delivery_fee: null, // confirmed by the team after the order; never calculated in the browser
      payment: { status: "unpaid", provider: null }
    };
  }
  window.TJCheckout = { buildOrder: buildOrder, buildRequest: buildRequest, validate: function () { return validateAll(values()); }, normalisePhone: normalisePhone,
    normaliseName: normaliseName, rules: RULES, states: STATES.slice(), online: ONLINE, staff: STAFF };

  /* ---------- online order request (schema 2): ids and quantities only, plus what the browser showed ---------- */
  function buildRequest() {
    var v = values();
    return {
      schema: "trillionjoy.order/2",
      customer: { full_name: normaliseName(v.name), email: clean(v.email).toLowerCase(), phone: clean(v.phone) },
      delivery: { state: v.state, city_lga: clean(v.city), address: clean(v.address), instructions: String(v.notes || "").trim() },
      items: Cart.lines().map(function (l) { return { product_id: l.id, quantity: l.qty }; }),
      // Only compared with the server's own total, so a stale page cannot place an order at old prices.
      expected_subtotal_kobo: Math.round(Cart.subtotal() * 100)
    };
  }
  function uuid4() {
    if (window.crypto && window.crypto.randomUUID) return window.crypto.randomUUID();
    var b = window.crypto.getRandomValues(new Uint8Array(16)), h = [];
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    for (var i = 0; i < 16; i++) h.push((b[i] + 256).toString(16).slice(1));
    return h.slice(0, 4).join("") + "-" + h.slice(4, 6).join("") + "-" + h.slice(6, 8).join("") + "-" + h.slice(8, 10).join("") + "-" + h.slice(10).join("");
  }

  function orderText(nl) {
    var o = buildOrder(), d = o.delivery, c = o.customer;
    var out = ["Hello Trillion Joy, I would like to place an order.", "", "Order reference: " + o.reference, "", "HAMPERS"];
    o.display.items.forEach(function (i) { out.push("- " + i.quantity + " x " + i.name + " (" + naira(i.unit_price) + " each) = " + naira(i.line_total)); });
    out.push("Hamper subtotal: " + naira(o.display.hamper_subtotal) + " (hampers only; delivery to be confirmed)", "",
      "CUSTOMER", "Name: " + c.full_name, "Email: " + c.email, "Phone: " + c.phone_e164, "",
      "DELIVERY", "Address: " + d.address, "City / LGA: " + d.city_lga, "State: " + d.state);
    if (d.instructions) out.push("Instructions: " + d.instructions);
    out.push("", "Please confirm availability, the delivery charge and how to pay. Thank you.");
    return out.join(nl);
  }
  function waHref() { return "https://wa.me/" + CONFIG.whatsapp + "?text=" + encodeURIComponent(orderText("\n")); }
  function mailHref() {
    var n = Cart.count();
    return "mailto:" + CONFIG.email + "?subject=" + encodeURIComponent("Order " + reference() + ": " + n + " hamper" + (n === 1 ? "" : "s") + " (" + naira(Cart.subtotal()) + ")") +
      "&body=" + encodeURIComponent(orderText("\r\n"));
  }

  /* ---------- markup ---------- */
  function stepsHTML(active) {
    var steps = [["cart", "Cart", CONFIG.cartUrl], ["details", "Details"], ["review", "Review"]];
    var idx = { cart: 0, details: 1, review: 2, sent: 2 }[active];
    return '<ol class="tj-steps" aria-label="Checkout progress">' + steps.map(function (s, i) {
      var cls = i < idx ? "is-done" : i === idx ? "is-current" : "";
      var label = '<span class="tj-steps__dot" aria-hidden="true">' + (i < idx ? "&#10003;" : i + 1) + '</span><span class="tj-steps__label">' + s[1] + '</span>';
      var inner = s[2] && i < idx ? '<a href="' + s[2] + '">' + label + '</a>' : label;
      return '<li class="' + cls + '"' + (i === idx ? ' aria-current="step"' : "") + '>' + inner + '</li>';
    }).join("") + '</ol>';
  }

  function fieldHTML(f) {
    var v = state.values[f.key] || "", id = "co-" + f.key, describedBy = [];
    if (f.hint) describedBy.push(id + "-hint");
    var attrs = ' id="' + id + '" name="' + f.key + '"' + (f.autocomplete ? ' autocomplete="' + f.autocomplete + '"' : "") +
      (f.required ? ' required aria-required="true"' : "") + (f.inputmode ? ' inputmode="' + f.inputmode + '"' : "") +
      (describedBy.length ? ' aria-describedby="' + describedBy.join(" ") + '"' : "");
    var control;
    if (f.type === "select") {
      control = '<div class="tj-select"><select' + attrs + '><option value="">Select a state</option>' +
        STATES.map(function (s) { return '<option' + (s === v ? " selected" : "") + '>' + esc(s) + '</option>'; }).join("") + '</select></div>';
    } else if (f.type === "textarea") {
      control = '<textarea' + attrs + ' rows="' + f.rows + '"' + (f.max ? ' maxlength="' + f.max + '"' : ' maxlength="300"') + '>' + esc(v) + '</textarea>';
    } else {
      control = '<input type="' + f.type + '"' + attrs + ' value="' + esc(v) + '" maxlength="' + (f.key === "email" ? 254 : 80) + '"/>';
    }
    return '<div class="tj-field' + (f.type === "textarea" || f.key === "address" ? " tj-field--wide" : "") + '" data-field="' + f.key + '">' +
      '<label for="' + id + '">' + esc(f.label) + (f.required ? ' <span class="tj-req" aria-hidden="true">*</span>' : ' <span class="tj-opt">(optional)</span>') + '</label>' +
      control +
      (f.hint ? '<p class="tj-field__hint" id="' + id + '-hint">' + esc(f.hint) + (f.max ? ' <span class="tj-count" data-count-for="' + f.key + '">' + v.length + "/" + f.max + "</span>" : "") + '</p>' : "") +
    '</div>';
  }

  function detailsHTML() {
    var group = function (g) { return FIELDS.filter(function (f) { return f.group === g; }).map(fieldHTML).join(""); };
    return '<form class="tj-co-card tj-co-form" novalidate data-co-form aria-labelledby="tj-co-step-title">' +
      '<h2 id="tj-co-step-title" class="tj-co-card__title" tabindex="-1">Your details</h2>' +
      '<p class="tj-co-card__lead">Fields marked <span class="tj-req">*</span> are required.</p>' +
      '<div class="tj-errsum" data-errsum hidden tabindex="-1" role="alert"></div>' +
      '<fieldset class="tj-fieldset"><legend>Customer information</legend><div class="tj-fields">' + group("customer") + '</div></fieldset>' +
      '<fieldset class="tj-fieldset"><legend>Delivery information</legend><div class="tj-fields">' + group("delivery") + '</div></fieldset>' +
      // Hidden from people; automated form-fillers tend to complete it, and the server then refuses the order.
      (ONLINE ? '<div class="tj-hp" aria-hidden="true"><label>Leave this empty<input type="text" name="website" tabindex="-1" autocomplete="off" value="' + esc(state.hp || "") + '"/></label></div>' : "") +
      '<p class="tj-privacy">' + (ONLINE
        ? 'Your details are used only to process and deliver this order. See our <a href="' + CONFIG.privacyUrl + '">Privacy Notice</a>.'
        : 'Your details are used only to arrange this order. They stay in this browser tab until you close it.') + '</p>' +
      '<div class="tj-co-actions"><a href="' + CONFIG.cartUrl + '" class="tj-text-btn">&larr; Return to cart</a>' +
      '<button type="submit" class="btn-red tj-co-next">Review your order</button></div>' +
    '</form>';
  }

  function itemsHTML(compact) {
    return '<ul class="tj-co-items' + (compact ? " tj-co-items--compact" : "") + '">' + Cart.lines().map(function (l) {
      return '<li class="tj-co-item">' +
        '<div class="tj-co-item__media"><img src="' + esc(l.product.image) + '" alt="' + esc(l.product.imageAlt) + '" width="64" height="64" loading="lazy"/><span class="tj-co-item__qty" aria-hidden="true">' + l.qty + '</span></div>' +
        '<div class="tj-co-item__info"><p class="tj-co-item__name">' + esc(l.product.name) + ' Hamper</p><p class="tj-co-item__meta">Qty ' + l.qty + ' &times; ' + naira(l.product.price) + '</p></div>' +
        '<p class="tj-co-item__total">' + naira(l.lineTotal) + '</p>' +
      '</li>';
    }).join("") + '</ul>';
  }

  function totalsHTML() {
    var n = Cart.count();
    return '<dl class="tj-co-totals">' +
      '<div><dt>Hamper subtotal <small>(' + n + ' item' + (n === 1 ? "" : "s") + ')</small></dt><dd data-co-subtotal>' + naira(Cart.subtotal()) + '</dd></div>' +
      '<div class="tj-co-totals__muted"><dt>Delivery</dt><dd>Calculated separately</dd></div>' +
      '<div class="tj-co-totals__grand"><dt>Total <small>(hampers only)</small></dt><dd data-co-total>' + naira(Cart.subtotal()) + '</dd></div>' +
    '</dl>';
  }
  function deliveryMessageHTML() {
    return '<div class="tj-co-delivery" data-delivery-message><p>' + DELIVERY_MESSAGE_1 + '</p><p>' + DELIVERY_MESSAGE_2 + '</p></div>';
  }

  function summaryHTML() {
    return '<div class="tj-co-sum__head"><h2 class="tj-co-sum__title">Order summary</h2><a href="' + CONFIG.cartUrl + '" class="tj-co-sum__edit">Edit cart</a></div>' +
      '<button type="button" class="tj-co-sum__toggle" aria-expanded="false" aria-controls="tj-co-sumbody" data-sum-toggle><span>Show hampers</span><strong>' + naira(Cart.subtotal()) + '</strong></button>' +
      '<div class="tj-co-sum__body" id="tj-co-sumbody">' + itemsHTML(true) + '</div>' +
      totalsHTML() +
      '<p class="tj-co-sum__only">This total is for the hampers only. Delivery is extra.</p>' +
      deliveryMessageHTML();
  }

  function reviewHTML() {
    var o = buildOrder(), c = o.customer, d = o.delivery;
    var row = function (label, value) { return '<div><dt>' + label + '</dt><dd>' + esc(value) + '</dd></div>'; };
    return '<div class="tj-co-card tj-co-review" data-co-review>' +
      '<h2 id="tj-co-step-title" class="tj-co-card__title" tabindex="-1">Review your order</h2>' +
      '<p class="tj-co-card__lead">Please check your order before you send it. Reference <strong data-co-ref>' + esc(o.reference) + '</strong></p>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Customer information</h3><button type="button" class="tj-co-sum__edit" data-edit-details="name">Edit</button></div>' +
        '<dl class="tj-rv-list">' + row("Name", c.full_name) + row("Email", c.email) + row("Phone", c.phone_e164) + '</dl></section>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Delivery information</h3><button type="button" class="tj-co-sum__edit" data-edit-details="state">Edit</button></div>' +
        '<dl class="tj-rv-list">' + row("Address", d.address) + row("City / LGA", d.city_lga) + row("State", d.state) + (d.instructions ? row("Instructions", d.instructions) : "") + '</dl></section>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Hampers</h3><a href="' + CONFIG.cartUrl + '" class="tj-co-sum__edit">Edit cart</a></div>' +
        itemsHTML(false) + totalsHTML() + '<p class="tj-co-sum__only tj-co-sum__only--dark">This total is for the hampers only. Delivery is extra.</p>' + deliveryMessageHTML() + '</section>' +
      (ONLINE ? placeSectionHTML() :
      '<section class="tj-rv-send">' +
        '<label class="tj-check"><input type="checkbox" data-co-confirm/><span>My details and hampers are correct.</span></label>' +
        '<h3 class="tj-rv-send__title">Send your order</h3>' +
        '<p class="tj-rv-send__text">You can&#x27;t order on the website yet. Send this order to our team on WhatsApp or by email. They will tell you if it is in stock, the delivery cost and how to pay. You don&#x27;t pay anything on this website.</p>' +
        '<div class="tj-rv-send__row">' +
          (CONFIG.whatsapp ? '<button type="button" class="btn-red tj-btn-block" data-send="wa" disabled>' + ICON.wa + ' Send order on WhatsApp</button>' : "") +
          (CONFIG.email ? '<button type="button" class="btn-green tj-btn-block" data-send="mail" disabled>' + ICON.mail + ' Send order by email</button>' : "") +
        '</div>' +
        '<p class="tj-rv-send__need" data-send-need>Tick the box above to send your order.</p>' +
        '<div class="tj-rv-sent" data-sent hidden role="status" tabindex="-1"></div>' +
        '<button type="button" class="tj-text-btn tj-rv-back" data-edit-details="name">&larr; Back to your details</button>' +
      '</section>') +
    '</div>';
  }

  function fallbackButtonsHTML() {
    return (CONFIG.whatsapp ? '<button type="button" class="tj-btn-alt tj-btn-block" data-send="wa" disabled>' + ICON.wa + ' Send on WhatsApp</button>' : "") +
      (CONFIG.email ? '<button type="button" class="tj-btn-alt tj-btn-block" data-send="mail" disabled>' + ICON.mail + ' Send by email</button>' : "");
  }

  /* Online ordering: "Place order" is the main action. WhatsApp / email stay available as a clearly secondary choice. */
  var PLACE_TEXT = {
    team: "We save your order and send it to our team. They will confirm it and tell you how to pay.",
    pay: "We save your order, then take you to Paystack to pay for your hampers by card, bank transfer or USSD. Or choose to pay later."
  };
  function placeLabel() {
    return payOnline === true ? "Pay " + naira(Cart.subtotal()) + " now" : "Place order";
  }
  function placeSectionHTML() {
    return '<section class="tj-rv-send" data-place-section>' +
      '<label class="tj-check"><input type="checkbox" data-co-confirm/><span>My details and hampers are correct.</span></label>' +
      '<h3 class="tj-rv-send__title">Place your order</h3>' +
      '<p class="tj-rv-send__text"><span data-place-pay>' + esc(payOnline === true ? PLACE_TEXT.pay : PLACE_TEXT.team) + '</span> Delivery is paid separately.</p>' +
      '<div class="tj-place-error" data-place-error hidden role="alert" tabindex="-1"></div>' +
      '<div class="tj-rv-send__row tj-rv-send__row--one"><button type="button" class="btn-red tj-btn-block tj-place-btn" data-place-order="main" disabled><span data-place-label>' + esc(placeLabel()) + '</span></button></div>' +
      '<p class="tj-place-later"' + (payOnline === true ? "" : " hidden") + ' data-place-later-wrap><button type="button" class="tj-text-btn" data-place-order="later" disabled>Place order, pay later</button></p>' +
      '<p class="tj-rv-send__need" data-send-need>Tick the box above first.</p>' +
      '<p class="tj-privacy tj-privacy--place">By ordering, you agree that we may use your details to deliver your order. See our <a href="' + CONFIG.privacyUrl + '">Privacy Notice</a>.</p>' +
      '<div class="tj-fallback" data-fallback>' +
        '<p class="tj-fallback__or"><span>or</span></p>' +
        '<p class="tj-fallback__title">Prefer to chat with us?</p>' +
        '<p class="tj-fallback__text">We will open WhatsApp or your email with your order written out. Your order is not saved here until our team replies.</p>' +
        '<div class="tj-rv-send__row">' + fallbackButtonsHTML() + '</div>' +
      '</div>' +
      '<div class="tj-rv-sent" data-sent hidden role="status" tabindex="-1"></div>' +
      '<button type="button" class="tj-text-btn tj-rv-back" data-edit-details="name">&larr; Back to your details</button>' +
    '</section>';
  }

  // Whether this kind of order (staff test, or real) can be paid online right now. Asked once; the server decides.
  var payOnline = null;
  function checkPayOnline() {
    if (payOnline !== null || !ONLINE) return;
    payOnline = false;
    fetch(CONFIG.paymentsEndpoint || "/api/payments.php", { method: "POST", headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify({ action: "available" }), credentials: "same-origin", cache: "no-store" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        payOnline = !!(d && d.ok && (STAFF ? d.test : d.live));
        var el = mainEl.querySelector("[data-place-pay]"); if (el) el.textContent = payOnline ? PLACE_TEXT.pay : PLACE_TEXT.team;
        var lb = mainEl.querySelector("[data-place-label]"); if (lb && !placing) lb.textContent = placeLabel();
        var lw = mainEl.querySelector("[data-place-later-wrap]"); if (lw) lw.hidden = !payOnline;
      }, function () {});
  }

  /* Order confirmation. It says "paid" only after our server confirmed the payment with Paystack. */
  function confirmationHTML(o) {
    var paid = o.hamper_payment_status === "paid";
    var canPay = !paid && o.payment_available === true && !!o.key;
    var test = o.is_test ? '<p class="tj-conf__test">STAFF TEST ORDER &ndash; not a real order' + (canPay || paid ? " (Paystack test mode: no real money)" : "") + '</p>' : "";
    var items = (o.items || []).map(function (i) {
      return '<li><span>' + i.quantity + ' &times; ' + esc(i.name) + '</span><strong>' + naira(i.line_total_kobo / 100) + '</strong></li>';
    }).join("");
    var amount = naira(o.items_subtotal_kobo / 100);
    var payStatus = paid ? '<strong data-paid>Paid.</strong> We have received your payment of ' + amount + ' for the hampers.'
      : canPay ? '<strong>Not yet paid.</strong> Pay now below, or our team will tell you how to pay.'
      : '<strong>Not yet paid.</strong> Our team will tell you how to pay.';
    return '<div class="tj-co-card tj-conf" data-confirmation>' + test +
      '<p class="tj-eyebrow tj-eyebrow--dark">Trillion Joy</p>' +
      '<h2 class="tj-co-card__title" id="tj-co-step-title" tabindex="-1">' + (paid ? "Payment received" : "Order received") + '</h2>' +
      '<p class="tj-conf__ref">Reference <strong data-conf-ref>' + esc(o.reference) + '</strong></p>' +
      (paid ? '<p class="tj-conf__notice tj-conf__notice--paid" data-paid-notice><strong>Thank you! We got your payment of ' + amount + ' for the hampers. Delivery is extra. Our team will tell you the cost.</strong></p>'
        : '<p class="tj-conf__notice" data-not-receipt><strong>This confirms we have received your order. It is not a payment receipt. No payment has been taken.</strong></p>') +
      (canPay ? payBoxHTML(o, amount) : "") +
      '<dl class="tj-conf__status">' +
        '<div><dt>Order</dt><dd>Received</dd></div>' +
        '<div><dt>Hamper payment</dt><dd>' + payStatus + '</dd></div>' +
        '<div><dt>Delivery charge</dt><dd><strong>To be confirmed.</strong> It is extra and paid separately.</dd></div>' +
      '</dl>' +
      '<ul class="tj-conf__items">' + items + '</ul>' +
      '<p class="tj-conf__sub"><span>' + (paid ? 'Paid for hampers' : 'Hamper subtotal <small>(amount due for hampers)</small>') + '</span><strong data-conf-subtotal>' + amount + '</strong></p>' +
      deliveryMessageHTML() +
      (o.email ? '<p class="tj-conf__email">We are also sending ' + (paid ? "a payment receipt" : "an order confirmation") + ' to <strong>' + esc(o.email) + '</strong>. If it does not arrive, please check your spam folder.</p>' : "") +
      '<a href="/" class="btn-red tj-empty__btn">Back to the website</a>' +
    '</div>';
  }

  function payBoxHTML(o, amount) {
    return '<div class="tj-pay" data-pay-box>' +
      '<button type="button" class="btn-red tj-btn-block" data-pay><span data-pay-label>Pay ' + amount + ' now</span></button>' +
      '<p class="tj-pay__note">Pay safely with Paystack: card, bank transfer or USSD. You come back here after. This pays for the hampers only. Delivery is paid separately.</p>' +
      '<div class="tj-place-error" data-pay-msg role="alert" tabindex="-1"' + (o.payMsg ? "" : " hidden") + '>' + (o.payMsg ? payMsgHTML(o.payMsg) : "") + '</div>' +
    '</div>';
  }

  var PAY_MSG = {
    unconfirmed: "We have not got your payment yet. If you paid, wait a moment and check again. We will also email you once it comes in.",
    unavailable: "You can't pay online right now. Our team will tell you how to pay.",
    provider: "We couldn't reach Paystack. Please try again in a moment.",
    network: "We couldn't connect. Please check your internet and try again.",
    attempts: "Too many payment tries for this order. Please contact our team.",
    server: "Something went wrong. Please try again, or wait for our team to call you."
  };
  function payMsgHTML(code) {
    return '<p class="tj-place-error__title">' + esc(PAY_MSG[code] || PAY_MSG.server) + '</p>' +
      (code === "unconfirmed" ? '<button type="button" class="btn-gold tj-btn-gold" data-pay-check>Check again</button>' : "");
  }

  function emptyHTML() {
    return '<div class="tj-co-card tj-co-empty"><span class="tj-empty__icon">' + ICON.bagLarge + '</span>' +
      '<h2 class="tj-empty__title" id="tj-co-step-title" tabindex="-1">Your cart is empty</h2>' +
      '<p class="tj-empty__text">Add a hamper to your cart first.</p>' +
      '<a href="' + CONFIG.shopUrl + '" class="btn-red tj-empty__btn">Continue shopping</a></div>';
  }

  /* ---------- page ---------- */
  root.innerHTML =
    '<div class="container-x tj-page__inner">' +
      '<nav class="tj-crumbs" aria-label="Breadcrumb"><a href="/">Home</a><span aria-hidden="true">/</span><a href="' + CONFIG.cartUrl + '">Cart</a><span aria-hidden="true">/</span><span aria-current="page">Checkout</span></nav>' +
      '<p class="tj-eyebrow tj-eyebrow--dark">Almost there</p>' +
      '<h1 class="tj-page__title">Checkout</h1>' +
      '<span class="rule tj-page__rule"></span>' +
      '<div data-co-steps></div>' +
      '<div class="tj-co-grid" data-co-grid>' +
        '<div class="tj-co-main" data-co-main></div>' +
        '<aside class="tj-co-sum" aria-label="Order summary" data-co-sum></aside>' +
      '</div>' +
    '</div>';
  if (STAFF) {
    var banner = document.createElement("p");
    banner.className = "tj-staff-banner"; banner.setAttribute("role", "note");
    banner.innerHTML = "<strong>Staff test mode.</strong> Orders placed here are saved as tests. <a href=\"#staff-test-off\" data-staff-off>Leave test mode</a>";
    root.insertBefore(banner, root.firstChild);
    banner.addEventListener("click", function (e) { if (e.target.closest("[data-staff-off]")) { e.preventDefault(); try { window.sessionStorage.removeItem(STAFF_KEY); } catch (x) {} window.location.hash = ""; window.location.reload(); } });
  }
  var mainEl = root.querySelector("[data-co-main]"), sumEl = root.querySelector("[data-co-sum]"), grid = root.querySelector("[data-co-grid]"), stepsEl = root.querySelector("[data-co-steps]");
  var errorsShown = false, touched = {}, sumOpen = false;

  function render(focus) {
    if (state.placed && Cart.count() > 0) { state.placed = null; saveState(); } // a new order has been started
    if (state.placed) {
      grid.classList.add("is-empty"); grid.classList.remove("is-review");
      stepsEl.innerHTML = stepsHTML("sent"); sumEl.hidden = true; sumEl.innerHTML = "";
      mainEl.innerHTML = confirmationHTML(state.placed);
      if (focus) { var hh = root.querySelector("#tj-co-step-title"); root.scrollIntoView({ block: "start" }); if (hh) hh.focus({ preventScroll: true }); }
      return;
    }
    var empty = Cart.count() === 0;
    grid.classList.toggle("is-empty", empty);
    if (empty) {
      stepsEl.innerHTML = ""; sumEl.hidden = true; sumEl.innerHTML = "";
      mainEl.innerHTML = emptyHTML();
    } else {
      if (state.step === "review" && Object.keys(validateAll(values())).length) state.step = "details";
      stepsEl.innerHTML = stepsHTML(state.step);
      if (state.step === "review") checkPayOnline();
      grid.classList.toggle("is-review", state.step === "review"); // phones: the review already shows the summary
      sumEl.hidden = false;
      sumEl.innerHTML = summaryHTML();
      sumEl.classList.toggle("is-open", sumOpen);
      var t = sumEl.querySelector("[data-sum-toggle]"); t.setAttribute("aria-expanded", String(sumOpen)); t.firstChild.textContent = sumOpen ? "Hide hampers" : "Show hampers";
      mainEl.innerHTML = state.step === "review" ? reviewHTML() : detailsHTML();
      if (state.step === "details" && errorsShown) showErrors(validateAll(values()), false);
    }
    if (focus) {
      var h = root.querySelector("#tj-co-step-title");
      root.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "start" });
      if (h) setTimeout(function () { h.focus({ preventScroll: true }); }, reduceMotion ? 0 : 250);
    }
  }

  function goto(step, pushHistory) {
    state.step = step; saveState();
    if (pushHistory && step === "review") { try { history.pushState({ tjCheckout: "review" }, ""); } catch (e) {} }
    render(true);
  }

  /* ---------- errors ---------- */
  function setFieldError(key, msg) {
    var wrap = mainEl.querySelector('[data-field="' + key + '"]'); if (!wrap) return;
    var input = wrap.querySelector("input,select,textarea"), id = "co-" + key + "-err", old = document.getElementById(id);
    if (old) old.remove();
    var hint = wrap.querySelector(".tj-field__hint");
    var ids = (hint ? [hint.id] : []);
    wrap.classList.toggle("has-error", !!msg);
    if (msg) {
      var p = document.createElement("p");
      p.className = "tj-field__error"; p.id = id; p.textContent = msg;
      wrap.appendChild(p);
      input.setAttribute("aria-invalid", "true");
      ids.push(id);
    } else {
      input.removeAttribute("aria-invalid");
    }
    if (ids.length) input.setAttribute("aria-describedby", ids.join(" ")); else input.removeAttribute("aria-describedby");
  }
  function showErrors(errors, focusSummary) {
    FIELDS.forEach(function (f) { setFieldError(f.key, errors[f.key] || ""); });
    var sum = mainEl.querySelector("[data-errsum]"), keys = Object.keys(errors);
    if (!sum) return;
    if (!keys.length) { sum.hidden = true; sum.innerHTML = ""; return; }
    sum.hidden = false;
    sum.innerHTML = '<p class="tj-errsum__title">Please correct ' + (keys.length === 1 ? "1 field" : keys.length + " fields") + ' to continue</p><ul>' +
      FIELDS.filter(function (f) { return errors[f.key]; }).map(function (f) { return '<li><a href="#co-' + f.key + '" data-jump="' + f.key + '">' + esc(f.label) + ': ' + esc(errors[f.key]) + '</a></li>'; }).join("") + '</ul>';
    if (focusSummary) { sum.scrollIntoView({ behavior: reduceMotion ? "auto" : "smooth", block: "center" }); sum.focus({ preventScroll: true }); }
  }

  /* ---------- events ---------- */
  mainEl.addEventListener("input", function (e) {
    if (e.target.name === "website") { state.hp = e.target.value; saveState(); return; }
    var key = e.target.name; if (!key || !RULES[key]) return;
    state.values[key] = e.target.value; saveState();
    var c = mainEl.querySelector('[data-count-for="' + key + '"]'); if (c) c.textContent = e.target.value.length + "/500";
    if (errorsShown || touched[key]) setFieldError(key, RULES[key](e.target.value));
  });
  mainEl.addEventListener("change", function (e) {
    var key = e.target.name; if (key && RULES[key]) { state.values[key] = e.target.value; saveState(); touched[key] = true; setFieldError(key, RULES[key](e.target.value)); }
  });
  mainEl.addEventListener("focusout", function (e) {
    var key = e.target.name; if (!key || !RULES[key]) return;
    if (clean(e.target.value) || errorsShown) { touched[key] = true; setFieldError(key, RULES[key](e.target.value)); }
  });
  mainEl.addEventListener("submit", function (e) {
    e.preventDefault();
    if (!Cart.count()) { render(true); return; }
    // Read every field afresh (covers browser autofill that fires no input event).
    FIELDS.forEach(function (f) { var el = document.getElementById("co-" + f.key); if (el) state.values[f.key] = el.value; });
    saveState();
    var errors = validateAll(values());
    errorsShown = true;
    if (Object.keys(errors).length) { showErrors(errors, true); return; }
    // Tidy what was typed before the review.
    ["email", "city", "address"].forEach(function (k) { state.values[k] = clean(state.values[k]); });
    state.values.name = normaliseName(state.values.name);
    goto("review", true);
  });
  mainEl.addEventListener("click", function (e) {
    var jump = e.target.closest("[data-jump]");
    if (jump) { e.preventDefault(); var el = document.getElementById("co-" + jump.getAttribute("data-jump")); if (el) { el.scrollIntoView({ block: "center", behavior: reduceMotion ? "auto" : "smooth" }); el.focus({ preventScroll: true }); } return; }
    var edit = e.target.closest("[data-edit-details]");
    if (edit) {
      var k = edit.getAttribute("data-edit-details");
      state.step = "details"; saveState(); render(false);
      var f = document.getElementById("co-" + k);
      if (f) { f.scrollIntoView({ block: "center", behavior: reduceMotion ? "auto" : "smooth" }); f.focus({ preventScroll: true }); }
      return;
    }
    var send = e.target.closest("[data-send]");
    if (send && !send.disabled) sendOrder(send.getAttribute("data-send"));
    var place = e.target.closest("[data-place-order]");
    if (place && !place.disabled) placeOrder(place.getAttribute("data-place-order") === "main" && payOnline === true);
    if (e.target.closest("[data-reload]")) { window.location.reload(); return; }
    var pay = e.target.closest("[data-pay]");
    if (pay && !pay.disabled) { startPayment(); return; }
    if (e.target.closest("[data-pay-check]")) { checkPayment(); return; }
    if (e.target.closest("[data-clear-done]")) {
      Cart.clear();
      try { window.sessionStorage.removeItem(STORE_KEY); } catch (x) {}
      state = { v: 1, values: {}, step: "details", reference: null };
      mainEl.innerHTML = '<div class="tj-co-card tj-co-thanks"><span class="tj-empty__icon">' + ICON.check.replace('width="16" height="16"', 'width="40" height="40"') + '</span>' +
        '<h2 class="tj-empty__title" id="tj-co-step-title" tabindex="-1">Thank you for choosing Trillion Joy!</h2>' +
        '<p class="tj-empty__text">When our team gets your message, they will contact you about your order, delivery and payment.</p>' +
        '<a href="/" class="btn-red tj-empty__btn">Back to the website</a></div>';
      stepsEl.innerHTML = ""; sumEl.hidden = true; grid.classList.add("is-empty");
      var h = document.getElementById("tj-co-step-title"); if (h) h.focus();
    }
  });
  mainEl.addEventListener("change", function (e) {
    if (!e.target.matches("[data-co-confirm]")) return;
    var on = e.target.checked;
    $$("[data-send]").forEach(function (b) { b.disabled = !on; });
    $$("[data-place-order]").forEach(function (b) { b.disabled = !on || placing; });
    var need = mainEl.querySelector("[data-send-need]"); if (need) need.hidden = on;
  });
  sumEl.addEventListener("click", function (e) {
    if (!e.target.closest("[data-sum-toggle]")) return;
    sumOpen = !sumOpen;
    sumEl.classList.toggle("is-open", sumOpen);
    var t = sumEl.querySelector("[data-sum-toggle]"); t.setAttribute("aria-expanded", String(sumOpen)); t.firstChild.textContent = sumOpen ? "Hide hampers" : "Show hampers";
  });

  function $$(s) { return Array.prototype.slice.call(mainEl.querySelectorAll(s)); }

  function sendOrder(channel) {
    // Final checks: cart still has hampers and every field is still valid.
    if (!Cart.count()) { render(true); return; }
    if (Object.keys(validateAll(values())).length) { goto("details"); return; }
    var box = mainEl.querySelector("[data-sent]");
    if (channel === "wa") window.open(waHref(), "_blank", "noopener,noreferrer");
    else window.location.href = mailHref();
    box.hidden = false;
    box.innerHTML = '<p class="tj-rv-sent__title">' + (channel === "wa" ? "WhatsApp has opened with your order." : "Your email app has opened with your order.") + '</p>' +
      '<p>Please press <strong>Send</strong> there to submit it to our team. Your order is only received once that message is sent. Reference <strong>' + esc(reference()) + '</strong>.</p>' +
      '<p class="tj-rv-sent__small">Didn’t open? <a href="' + esc(channel === "wa" ? waHref() : mailHref()) + '"' + (channel === "wa" ? ' target="_blank" rel="noopener noreferrer"' : "") + '>Try again</a>' +
      (channel === "wa" && CONFIG.email ? ' or <a href="' + esc(mailHref()) + '">send by email instead</a>' : "") + '.</p>' +
      '<button type="button" class="btn-gold tj-btn-gold" data-clear-done>I have sent my order</button>';
    box.focus();
  }

  /* ---------- online order ---------- */
  var placing = false, ERR = {
    network: "We couldn't connect to our order system. Please check your internet and try again.",
    unavailable: "You can't order online right now.",
    rate: "We got many orders from your connection in a short time. Please wait a few minutes and try again.",
    server: "Something went wrong while saving your order.",
    prices: "Our prices have changed. Please reload the page to see the new prices before you order.",
    items: "Something in your cart has changed. Please check your cart and try again."
  };

  function setPlacing(on) {
    placing = on;
    var label = mainEl.querySelector("[data-place-label]"), box = mainEl.querySelector("[data-co-confirm]");
    $$("[data-place-order]").forEach(function (btn) { btn.disabled = on || !(box && box.checked); btn.setAttribute("aria-busy", String(on)); });
    if (label) label.textContent = on ? "Saving your order\u2026" : placeLabel();
  }

  function showPlaceError(message, opts) {
    opts = opts || {};
    var box = mainEl.querySelector("[data-place-error]"); if (!box) return;
    var confirmed = (mainEl.querySelector("[data-co-confirm]") || {}).checked;
    box.hidden = false;
    box.innerHTML = '<p class="tj-place-error__title">' + esc(message) + '</p>' +
      (opts.maybeReceived ? '<p>If you already got an email confirming this order, we have it. You don&#x27;t need to send it again.</p>' : "") +
      (opts.reload ? '<button type="button" class="btn-red tj-btn-block" data-reload>Reload the page</button>' :
        (opts.retry ? '<button type="button" class="btn-red tj-btn-block" data-place-order' + (confirmed ? "" : " disabled") + '><span>Try again</span></button>' : "")) +
      (opts.fallback ? '<p class="tj-place-error__alt">Or send your order to our team instead:</p><div class="tj-rv-send__row">' + fallbackButtonsHTML().replace(/ disabled>/g, confirmed ? ">" : " disabled>") + '</div>' : "");
    var fb = mainEl.querySelector("[data-fallback]"); if (fb && opts.fallback) fb.hidden = true; // shown inside the message instead
    box.focus();
  }

  function placeOrder(thenPay) {
    if (placing) return;
    if (!Cart.count()) { render(true); return; }
    if (Object.keys(validateAll(values())).length) { goto("details"); return; }
    var req = buildRequest(), fp = JSON.stringify(req);
    // Same order as the last attempt: reuse its key, so a retry can never create a second order.
    if (!state.pending || state.pending.fp !== fp) { state.pending = { key: uuid4(), fp: fp }; }
    req.idempotency_key = state.pending.key;
    req.hp = state.hp || "";
    req.elapsed_ms = Math.max(0, Date.now() - (state.startedAt || Date.now()));
    saveState();
    var errBox = mainEl.querySelector("[data-place-error]"); if (errBox) { errBox.hidden = true; errBox.innerHTML = ""; }
    setPlacing(true);

    var headers = { "Content-Type": "application/json", "Accept": "application/json" };
    if (STAFF) headers["X-TJ-Staff-Token"] = staffToken();
    var ctl = window.AbortController ? new AbortController() : null, timer = setTimeout(function () { if (ctl) ctl.abort(); }, 15000);
    fetch(CONFIG.ordersEndpoint, { method: "POST", headers: headers, body: JSON.stringify(req), credentials: "same-origin", cache: "no-store", signal: ctl ? ctl.signal : undefined })
      .then(function (res) { return res.json().catch(function () { return {}; }).then(function (data) { return { status: res.status, data: data }; }); })
      .then(function (r) {
        clearTimeout(timer); setPlacing(false);
        var d = r.data || {};
        if ((r.status === 201 || r.status === 200) && d.ok && d.order && d.order.reference) {
          state.placed = d.order; state.placed.email = req.customer.email;
          // Kept so this tab (and only this tab) can start or check the payment of this order.
          state.placed.key = req.idempotency_key; state.placed.payment_available = d.payment_available === true;
          state.pending = null; state.reference = null; state.values = {}; state.step = "details"; state.hp = ""; state.startedAt = null;
          saveState();
          Cart.clear(); // fires onChange; the confirmation stays because the cart is now empty
          render(true);
          // "Pay now": the order is saved first (the server sets the amount), then straight on to Paystack.
          if (thenPay && state.placed.payment_available) startPayment();
          return;
        }
        if (r.status === 422 && d.errors) {
          var fieldErrors = {}, items = false;
          Object.keys(d.errors).forEach(function (k) {
            if (k === "items") items = true;
            else if (RULES[k]) fieldErrors[k] = RULES[k](values()[k]) || "Please check this field.";
          });
          if (Object.keys(fieldErrors).length) { state.step = "details"; saveState(); errorsShown = true; render(true); showErrors(fieldErrors, true); return; }
          if (items) { showPlaceError(ERR.items, { fallback: false }); return; }
        }
        if (r.status === 409 && d.error === "prices_changed") { showPlaceError(ERR.prices, { reload: true }); return; }
        if (r.status === 409 && d.error === "idempotency_conflict") { state.pending = null; saveState(); showPlaceError(ERR.server, { retry: true, fallback: true, maybeReceived: true }); return; }
        if (r.status === 429) { showPlaceError(ERR.rate, { retry: true, fallback: true }); return; }
        if (r.status === 503 && d.error === "orders_unavailable") { showPlaceError(ERR.unavailable + " Please send your order to our team instead.", { fallback: true }); return; }
        if (r.status === 400 || r.status === 403 || r.status === 413 || r.status === 415) { showPlaceError(ERR.server, { fallback: true }); return; }
        showPlaceError(ERR.server, { retry: true, fallback: true, maybeReceived: true });
      })
      .catch(function () {
        clearTimeout(timer); setPlacing(false);
        // The request may or may not have reached the server: "Try again" re-sends with the same key.
        showPlaceError(ERR.network, { retry: true, fallback: true, maybeReceived: true });
      });
  }


  /* ---------- online payment (Paystack hosted page) ---------- */
  // The browser never sends an amount: the server charges the saved order's hamper subtotal, and marks it
  // paid only after confirming the payment with Paystack itself.
  var paying = false;
  function payRequest(action) {
    var o = state.placed;
    var ctl = window.AbortController ? new AbortController() : null, timer = setTimeout(function () { if (ctl) ctl.abort(); }, 25000);
    return fetch(CONFIG.paymentsEndpoint || "/api/payments.php", { method: "POST", headers: { "Content-Type": "application/json", "Accept": "application/json" },
      body: JSON.stringify({ action: action, reference: o.reference, idempotency_key: o.key }), credentials: "same-origin", cache: "no-store", signal: ctl ? ctl.signal : undefined })
      .then(function (res) { clearTimeout(timer); return res.json().catch(function () { return {}; }).then(function (data) { return { status: res.status, data: data || {} }; }); },
        function (err) { clearTimeout(timer); throw err; });
  }
  function setPaying(on, label) {
    paying = on;
    var b = mainEl.querySelector("[data-pay]"), l = mainEl.querySelector("[data-pay-label]");
    if (b) { b.disabled = on; b.setAttribute("aria-busy", String(on)); }
    if (l) l.textContent = label || ("Pay " + naira(state.placed.items_subtotal_kobo / 100) + " now");
  }
  function showPayMsg(code) {
    if (!state.placed) return;
    state.placed.payMsg = code; saveState();
    var box = mainEl.querySelector("[data-pay-msg]"); if (!box) return;
    box.hidden = false; box.innerHTML = payMsgHTML(code); box.focus();
  }
  function markPaid() {
    state.placed.hamper_payment_status = "paid"; state.placed.payMsg = null; saveState(); render(true);
  }
  function startPayment() {
    if (paying || !state.placed) return;
    setPaying(true, "Opening secure payment…");
    payRequest("start").then(function (r) {
      var d = r.data;
      if (r.status === 200 && d.ok && d.paid) { markPaid(); return; }
      var url = r.status === 200 && d.ok ? String(d.authorization_url || "") : "";
      if (/^https:\/\//.test(url) || /^http:\/\/127\.0\.0\.1:\d+\//.test(url)) {
        state.placed.payMsg = null; saveState();
        window.location.assign(url);
        return;
      }
      setPaying(false);
      if (r.status === 503) {
        state.placed.payment_available = false; showPayMsg("unavailable");
        var bx = mainEl.querySelector("[data-pay]"); if (bx) bx.hidden = true;
        return;
      }
      showPayMsg(r.status === 502 ? "provider" : r.status === 429 ? "attempts" : "server");
    }, function () { setPaying(false); showPayMsg("network"); });
  }
  function checkPayment() {
    if (paying || !state.placed) return;
    setPaying(true, "Checking your payment…");
    var box = mainEl.querySelector("[data-pay-msg]"); if (box) { box.hidden = true; }
    payRequest("status").then(function (r) {
      setPaying(false);
      if (r.status === 200 && r.data.ok && r.data.paid) { markPaid(); return; }
      showPayMsg(r.status === 200 ? "unconfirmed" : "network");
    }, function () { setPaying(false); showPayMsg("network"); });
  }
  // Back from the Paystack page (?trxref=…&reference=…): the address alone proves nothing, so ask our server.
  var returnedFromPayment = /[?&](trxref|reference)=/.test(location.search);
  if (returnedFromPayment) {
    try { history.replaceState(history.state, "", location.pathname + location.hash); } catch (e) {}
  }

  window.addEventListener("popstate", function () {
    if (state.step === "review" && !(history.state && history.state.tjCheckout === "review")) { state.step = "details"; saveState(); render(true); }
  });

  // Cart edited in the drawer or in another tab: keep the summary, review and empty-cart protection in step.
  Cart.onChange(function () {
    if (mainEl.querySelector(".tj-co-thanks")) return;
    if (state.placed && !Cart.count()) return;
    // On the review step the whole review is redrawn, so the customer has to tick the confirmation again.
    if (state.step === "review") { render(false); return; }
    if (!Cart.count() || grid.classList.contains("is-empty")) { render(false); return; }
    sumEl.innerHTML = summaryHTML();
    sumEl.classList.toggle("is-open", sumOpen);
  });

  render(false);
  if (returnedFromPayment && state.placed && state.placed.key && state.placed.hamper_payment_status !== "paid") checkPayment();
})();
