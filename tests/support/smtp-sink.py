#!/usr/bin/env python3
"""Test-only SMTP server: accepts mail (with a login) and saves each message as a .eml file.
Usage: smtp-sink.py PORT OUTDIR [--reject]   (--reject answers every message with a temporary failure)"""
import asyncio, os, sys, time, uuid
from aiosmtpd.controller import Controller
from aiosmtpd.smtp import AuthResult, LoginPassword

port, outdir = int(sys.argv[1]), sys.argv[2]
reject = "--reject" in sys.argv
os.makedirs(outdir, exist_ok=True)

class Handler:
    async def handle_DATA(self, server, session, envelope):
        if reject:
            return "451 4.3.0 Temporary failure (test)"
        name = os.path.join(outdir, "%d-%s.eml" % (time.time_ns(), uuid.uuid4().hex[:6]))
        with open(name, "wb") as f:
            f.write(b"X-Envelope-From: " + envelope.mail_from.encode() + b"\r\n")
            f.write(b"X-Envelope-To: " + ",".join(envelope.rcpt_tos).encode() + b"\r\n")
            f.write(envelope.original_content)
        return "250 OK"

def auth(server, session, envelope, mechanism, data):
    ok = isinstance(data, LoginPassword) and data.login == b"smtp-test" and data.password == b"smtp-test-pass"
    return AuthResult(success=ok)

c = Controller(Handler(), hostname="127.0.0.1", port=port, authenticator=auth, auth_required=True, auth_require_tls=False)
c.start()
print("ready", flush=True)
try:
    while True:
        time.sleep(3600)
except KeyboardInterrupt:
    c.stop()
