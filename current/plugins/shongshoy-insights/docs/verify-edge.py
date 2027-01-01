#!/usr/bin/env python3
"""Read-only, external edge check. Run from your computer, not the web server.
Usage: python3 verify-edge.py ssi-cloudflare-preview.json --limit 40 --offset 0
Repeat with --offset 40, 80 ...; use --scheme both for HTTP and HTTPS.
"""
import argparse
import json
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def pct_case(s):
    import re
    return re.sub(r"%[0-9a-fA-F]{2}", lambda m: m.group(0).upper(), s)

def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("preview")
    parser.add_argument("--limit", type=int, default=40)
    parser.add_argument("--offset", type=int, default=0)
    parser.add_argument("--scheme", choices=("https", "http", "both"), default="https")
    args = parser.parse_args()
    if args.limit < 1 or args.limit > 500 or args.offset < 0:
        parser.error("limit must be 1..500 and offset nonnegative")
    with open(args.preview, encoding="utf-8") as f:
        rows = json.load(f)["desired"]
    opener = urllib.request.build_opener(NoRedirect())
    schemes = ("https", "http") if args.scheme == "both" else (args.scheme,)
    failed = checked = 0
    for row in rows[args.offset:args.offset + args.limit]:
        r = row["redirect"]
        source = r["source_url"]
        target = r["target_url"]
        for scheme in schemes:
            if "://" in source and not source.startswith(scheme + "://"):
                continue
            url = source if "://" in source else scheme + "://" + source
            u = urllib.parse.urlsplit(url)
            if u.hostname not in ("shongshoy.com", "www.shongshoy.com") or u.username or u.password or u.port or u.query or u.fragment:
                raise ValueError("Unexpected source: " + url)
            checked += 1
            req = urllib.request.Request(url, method="HEAD", headers={"User-Agent": "Shongshoy-Redirect-Check/2.0.1"})
            try:
                try:
                    res = opener.open(req, timeout=10)
                except urllib.error.HTTPError as error:
                    res = error
                with res:
                    actual = res.headers.get("Location", "")
                    xrb = res.headers.get("X-Redirect-By", "")
                    edge = bool(res.headers.get("CF-Ray")) and "shongshoy insights" not in xrb.lower()
                    ok = res.code == int(r["status_code"]) and pct_case(actual) == pct_case(target) and edge
                    print(("PASS" if ok else "FAIL"), res.code, url, "->", actual, "origin marker:", xrb)
                    failed += not ok
            except (OSError, ValueError) as error:
                failed += 1
                print("FAIL", url, str(error))
            time.sleep(0.25)
    print("Checked:", checked, "Failed:", failed, "Next offset:", args.offset + args.limit)
    print("Passing responses support edge cutover testing but do not prove rule attribution; check Cloudflare rule priority and target HTTP status separately.")
    return 1 if failed or not checked else 0

if __name__ == "__main__":
    sys.exit(main())
