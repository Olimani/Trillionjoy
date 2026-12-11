#!/usr/bin/env python3
"""A stand-in for the Paystack API and its hosted payment page. TESTS ONLY: it never touches money.

  python3 fake-paystack.py PORT SECRET_KEY [WEBHOOK_URL]

Implements what the backend uses: POST /transaction/initialize and GET /transaction/verify/<ref>,
answering in Paystack's JSON shape. Its "payment page" (/pay/<ref>) has three buttons: pay, pay the
wrong amount, cancel. Paying marks the transaction successful, sends a signed charge.success webhook
to WEBHOOK_URL (if given), then redirects to the callback URL with ?trxref=&reference=, as Paystack does.
GET /_state shows every transaction (for test assertions).
"""
import hashlib, hmac, html, json, sys, threading, urllib.parse, urllib.request
from datetime import datetime, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

PORT = int(sys.argv[1])
KEY = sys.argv[2]
WEBHOOK = sys.argv[3] if len(sys.argv) > 3 else ""
TXNS = {}
LOCK = threading.Lock()
NEXT_ID = [5000000]


def webhook(txn):
    body = json.dumps({"event": "charge.success", "data": verify_data(txn)}).encode()
    sig = hmac.new(KEY.encode(), body, hashlib.sha512).hexdigest()
    req = urllib.request.Request(WEBHOOK, data=body, method="POST",
                                 headers={"Content-Type": "application/json", "X-Paystack-Signature": sig})
    try:
        with urllib.request.urlopen(req, timeout=10) as r:
            txn["webhook_status"] = r.status
    except urllib.error.HTTPError as e:
        txn["webhook_status"] = e.code
    except Exception as e:  # noqa: BLE001
        txn["webhook_status"] = "error: %s" % e


def verify_data(t):
    return {"id": t["id"], "status": t["status"], "reference": t["reference"], "amount": t["paid_amount"],
            "currency": t["currency"], "channel": "card" if t["status"] == "success" else None,
            "gateway_response": "Successful" if t["status"] == "success" else "The transaction was not completed",
            "paid_at": t.get("paid_at"), "metadata": t["metadata"]}


class H(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def send_json(self, code, obj):
        b = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def authed(self):
        if self.headers.get("Authorization") != "Bearer " + KEY:
            self.send_json(401, {"status": False, "message": "Invalid key"})
            return False
        return True

    def do_GET(self):
        path = urllib.parse.urlparse(self.path).path
        if path == "/_state":
            with LOCK:
                return self.send_json(200, TXNS)
        if path.startswith("/transaction/verify/"):
            if not self.authed():
                return
            ref = urllib.parse.unquote(path.rsplit("/", 1)[1])
            with LOCK:
                t = TXNS.get(ref)
                if t is None:
                    return self.send_json(400, {"status": False, "message": "Transaction reference not found"})
                t["verify_calls"] += 1
                return self.send_json(200, {"status": True, "message": "Verification successful", "data": verify_data(t)})
        if path.startswith("/pay/"):
            ref = urllib.parse.unquote(path[5:])
            t = TXNS.get(ref)
            if t is None:
                self.send_response(404)
                self.end_headers()
                return
            naira = "₦{:,.0f}".format(t["amount"] / 100)
            page = ("<!doctype html><meta charset=utf-8><title>Fake Paystack (test)</title>"
                    "<h1>Fake Paystack (TEST)</h1><p data-fake-amount>%s</p><p>%s</p>"
                    "<form method=post><button name=outcome value=success data-fake-pay>Pay %s</button>"
                    "<button name=outcome value=wrong data-fake-pay-wrong>Pay the wrong amount</button>"
                    "<button name=outcome value=cancel data-fake-cancel>Cancel</button></form>") % (
                        html.escape(naira), html.escape(t["email"]), html.escape(naira))
            b = page.encode()
            self.send_response(200)
            self.send_header("Content-Type", "text/html; charset=utf-8")
            self.send_header("Content-Length", str(len(b)))
            self.end_headers()
            self.wfile.write(b)
            return
        self.send_json(404, {"status": False, "message": "not found"})

    def do_POST(self):
        path = urllib.parse.urlparse(self.path).path
        n = int(self.headers.get("Content-Length") or 0)
        raw = self.rfile.read(n)
        if path == "/transaction/initialize":
            if not self.authed():
                return
            try:
                p = json.loads(raw)
            except ValueError:
                return self.send_json(400, {"status": False, "message": "Invalid JSON"})
            amt = p.get("amount")
            if not isinstance(amt, str) or not amt.isdigit() or int(amt) <= 0 or "@" not in str(p.get("email", "")):
                return self.send_json(400, {"status": False, "message": "Invalid amount or email"})
            ref = p.get("reference")
            with LOCK:
                if ref in TXNS:
                    return self.send_json(400, {"status": False, "message": "Duplicate Transaction Reference"})
                NEXT_ID[0] += 1
                TXNS[ref] = {"id": NEXT_ID[0], "reference": ref, "amount": int(amt), "paid_amount": int(amt),
                             "currency": p.get("currency", "NGN"), "email": p["email"], "callback_url": p.get("callback_url", ""),
                             "metadata": p.get("metadata") or {}, "status": "abandoned", "verify_calls": 0}
            return self.send_json(200, {"status": True, "message": "Authorization URL created", "data": {
                "authorization_url": "http://127.0.0.1:%d/pay/%s" % (PORT, urllib.parse.quote(ref)),
                "access_code": "fake_" + hashlib.sha1(ref.encode()).hexdigest()[:12], "reference": ref}})
        if path.startswith("/pay/"):
            ref = urllib.parse.unquote(path[5:])
            outcome = urllib.parse.parse_qs(raw.decode()).get("outcome", [""])[0]
            with LOCK:
                t = TXNS.get(ref)
                if t is None:
                    return self.send_json(404, {})
                if outcome in ("success", "wrong"):
                    t["status"] = "success"
                    t["paid_amount"] = t["amount"] if outcome == "success" else 100
                    t["paid_at"] = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%S.000Z")
            if outcome in ("success", "wrong") and WEBHOOK:
                webhook(t)
            sep = "&" if "?" in t["callback_url"] else "?"
            self.send_response(302)
            self.send_header("Location", t["callback_url"] + sep + "trxref=%s&reference=%s" % (urllib.parse.quote(ref), urllib.parse.quote(ref)))
            self.end_headers()
            return
        self.send_json(404, {"status": False, "message": "not found"})


srv = ThreadingHTTPServer(("127.0.0.1", PORT), H)
print("ready", flush=True)
srv.serve_forever()
