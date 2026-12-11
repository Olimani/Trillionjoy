/* Trillion Joy checkout (Phase 2)
 * Runs only on /checkout. Needs assets/cart.js (window.TJCart) to load first.
 *
 * What this does:  collects and validates customer + delivery details, shows an order summary built from the
 *                  site's own product data, and a final review. The completed order is then sent to the team
 *                  through the existing WhatsApp / email channels.
 * What it does NOT do: take payment, store orders on a server, calculate delivery, or mark anything as paid.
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

  var RULES = {
    name: function (v) {
      v = clean(v);
      if (!v) return "Please enter your full name.";
      if (v.length > 80) return "Please keep your name under 80 characters.";
      if (!/^[A-Za-zÀ-ɏ' .\-]+$/.test(v)) return "Your name can only contain letters, spaces, hyphens and apostrophes.";
      if (v.split(" ").filter(function (w) { return /[A-Za-zÀ-ɏ]{2,}/.test(w); }).length < 2) return "Please enter your first and last name.";
      return "";
    },
    email: function (v) {
      v = clean(v);
      if (!v) return "Please enter your email address.";
      if (v.length > 254 || !/^[^\s@]+@[^\s@.]+(\.[^\s@.]+)*\.[A-Za-z]{2,}$/.test(v)) return "Please enter a valid email address, e.g. name@example.com.";
      return "";
    },
    phone: function (v) {
      if (!clean(v)) return "Please enter your phone number.";
      if (!normalisePhone(v)) return "Please enter a valid phone number, e.g. 0803 123 4567, or an international number starting with +.";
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
  function saveState() { try { window.sessionStorage.setItem(STORE_KEY, JSON.stringify(state)); } catch (e) {} }
  function values() { var o = {}; FIELDS.forEach(function (f) { o[f.key] = state.values[f.key] || ""; }); return o; }

  function reference() {
    if (!state.reference) {
      var d = new Date(), p = function (n) { return (n < 10 ? "0" : "") + n; };
      var abc = "ABCDEFGHJKLMNPQRSTUVWXYZ23456789", r = "";
      var rnd = window.crypto && window.crypto.getRandomValues ? window.crypto.getRandomValues(new Uint32Array(5)) : [0, 0, 0, 0, 0].map(function () { return Math.random() * 1e9; });
      for (var i = 0; i < 5; i++) r += abc[rnd[i] % abc.length];
      state.reference = "TJ-" + String(d.getFullYear()).slice(2) + p(d.getMonth() + 1) + p(d.getDate()) + "-" + r;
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
  window.TJCheckout = { buildOrder: buildOrder, validate: function () { return validateAll(values()); }, normalisePhone: normalisePhone, states: STATES.slice() };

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
      '<p class="tj-privacy">Your details are used only to arrange this order. They stay in this browser tab until you close it.</p>' +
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
      '<p class="tj-co-sum__only">The total shown covers the selected hampers only. Delivery charges are not included.</p>' +
      deliveryMessageHTML();
  }

  function reviewHTML() {
    var o = buildOrder(), c = o.customer, d = o.delivery;
    var row = function (label, value) { return '<div><dt>' + label + '</dt><dd>' + esc(value) + '</dd></div>'; };
    return '<div class="tj-co-card tj-co-review" data-co-review>' +
      '<h2 id="tj-co-step-title" class="tj-co-card__title" tabindex="-1">Review your order</h2>' +
      '<p class="tj-co-card__lead">Please check everything below before sending your order. Reference <strong data-co-ref>' + esc(o.reference) + '</strong></p>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Customer information</h3><button type="button" class="tj-co-sum__edit" data-edit-details="name">Edit</button></div>' +
        '<dl class="tj-rv-list">' + row("Name", c.full_name) + row("Email", c.email) + row("Phone", c.phone_e164) + '</dl></section>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Delivery information</h3><button type="button" class="tj-co-sum__edit" data-edit-details="state">Edit</button></div>' +
        '<dl class="tj-rv-list">' + row("Address", d.address) + row("City / LGA", d.city_lga) + row("State", d.state) + (d.instructions ? row("Instructions", d.instructions) : "") + '</dl></section>' +
      '<section class="tj-rv-block"><div class="tj-rv-block__head"><h3>Hampers</h3><a href="' + CONFIG.cartUrl + '" class="tj-co-sum__edit">Edit cart</a></div>' +
        itemsHTML(false) + totalsHTML() + '<p class="tj-co-sum__only tj-co-sum__only--dark">The total covers the selected hampers only. Delivery charges are not included.</p>' + deliveryMessageHTML() + '</section>' +
      '<section class="tj-rv-send">' +
        '<label class="tj-check"><input type="checkbox" data-co-confirm/><span>I confirm that my details and hamper selection are correct.</span></label>' +
        '<h3 class="tj-rv-send__title">Send your order</h3>' +
        '<p class="tj-rv-send__text">Online order submission is not available yet. Send this completed order to our team on WhatsApp or by email. They will confirm availability, the delivery charge and how to pay. No payment is taken on this website.</p>' +
        '<div class="tj-rv-send__row">' +
          (CONFIG.whatsapp ? '<button type="button" class="btn-red tj-btn-block" data-send="wa" disabled>' + ICON.wa + ' Send order on WhatsApp</button>' : "") +
          (CONFIG.email ? '<button type="button" class="btn-green tj-btn-block" data-send="mail" disabled>' + ICON.mail + ' Send order by email</button>' : "") +
        '</div>' +
        '<p class="tj-rv-send__need" data-send-need>Tick the box above to send your order.</p>' +
        '<div class="tj-rv-sent" data-sent hidden role="status" tabindex="-1"></div>' +
        '<button type="button" class="tj-text-btn tj-rv-back" data-edit-details="name">&larr; Back to your details</button>' +
      '</section>' +
    '</div>';
  }

  function emptyHTML() {
    return '<div class="tj-co-card tj-co-empty"><span class="tj-empty__icon">' + ICON.bagLarge + '</span>' +
      '<h2 class="tj-empty__title" id="tj-co-step-title" tabindex="-1">Your cart is empty</h2>' +
      '<p class="tj-empty__text">Add a hamper to your cart before checking out.</p>' +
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
  var mainEl = root.querySelector("[data-co-main]"), sumEl = root.querySelector("[data-co-sum]"), grid = root.querySelector("[data-co-grid]"), stepsEl = root.querySelector("[data-co-steps]");
  var errorsShown = false, touched = {}, sumOpen = false;

  function render(focus) {
    var empty = Cart.count() === 0;
    grid.classList.toggle("is-empty", empty);
    if (empty) {
      stepsEl.innerHTML = ""; sumEl.hidden = true; sumEl.innerHTML = "";
      mainEl.innerHTML = emptyHTML();
    } else {
      if (state.step === "review" && Object.keys(validateAll(values())).length) state.step = "details";
      stepsEl.innerHTML = stepsHTML(state.step);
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
    ["name", "email", "city", "address"].forEach(function (k) { state.values[k] = clean(state.values[k]); });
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
    if (e.target.closest("[data-clear-done]")) {
      Cart.clear();
      try { window.sessionStorage.removeItem(STORE_KEY); } catch (x) {}
      state = { v: 1, values: {}, step: "details", reference: null };
      mainEl.innerHTML = '<div class="tj-co-card tj-co-thanks"><span class="tj-empty__icon">' + ICON.check.replace('width="16" height="16"', 'width="40" height="40"') + '</span>' +
        '<h2 class="tj-empty__title" id="tj-co-step-title" tabindex="-1">Thank you for choosing Trillion Joy!</h2>' +
        '<p class="tj-empty__text">Once our team receives your message, they will contact you to confirm your order, the delivery charge and payment.</p>' +
        '<a href="/" class="btn-red tj-empty__btn">Back to the website</a></div>';
      stepsEl.innerHTML = ""; sumEl.hidden = true; grid.classList.add("is-empty");
      var h = document.getElementById("tj-co-step-title"); if (h) h.focus();
    }
  });
  mainEl.addEventListener("change", function (e) {
    if (!e.target.matches("[data-co-confirm]")) return;
    var on = e.target.checked;
    $$("[data-send]").forEach(function (b) { b.disabled = !on; });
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

  window.addEventListener("popstate", function () {
    if (state.step === "review" && !(history.state && history.state.tjCheckout === "review")) { state.step = "details"; saveState(); render(true); }
  });

  // Cart edited in the drawer or in another tab: keep the summary, review and empty-cart protection in step.
  Cart.onChange(function () {
    if (mainEl.querySelector(".tj-co-thanks")) return;
    // On the review step the whole review is redrawn, so the customer has to tick the confirmation again.
    if (state.step === "review") { render(false); return; }
    if (!Cart.count() || grid.classList.contains("is-empty")) { render(false); return; }
    sumEl.innerHTML = summaryHTML();
    sumEl.classList.toggle("is-open", sumOpen);
  });

  render(false);
})();
