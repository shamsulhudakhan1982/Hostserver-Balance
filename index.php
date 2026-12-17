import os
import re
from urllib.parse import urljoin
from flask import Flask, Response, jsonify, request
import requests
from bs4 import BeautifulSoup

app = Flask(__name__)

LOGIN_URL = "https://sip.registercamp.com/"
CP_LOGIN_URL = "https://sip.registercamp.com/cp/login.php"
DASHBOARD_URL = "https://sip.registercamp.com/cp/icc/"


def xml_response(balance_string: str, error: int = 0) -> Response:
    safe_balance = (
        balance_string.replace("&", "&amp;")
        .replace("<", "&lt;")
        .replace(">", "&gt;")
        .replace('"', "&quot;")
    )
    xml = (
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        "<response>\n"
        f"  <error>{error}</error>\n"
        f"  <balanceString>{safe_balance}</balanceString>\n"
        "</response>"
    )
    return Response(xml, mimetype="application/xml; charset=utf-8")


def extract_client_balance(html_text: str):
    if not html_text:
        return None

    # Client Balance কার্ডের ভেতরের মান (যেমন: 13.78 BDT)
    m_card = re.search(
        r"Client\s*Balance\s*</div>\s*<div[^>]*>\s*([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)?\s*</div>",
        html_text,
        re.I | re.S,
    )
    if m_card:
        return m_card.group(1)

    m_html = re.search(
        r"Client\s*Balance.*?(?:fs-3|fw-bold|<div[^>]*>)\s*([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)?",
        html_text,
        re.I | re.S,
    )
    if m_html:
        return m_html.group(1)

    soup = BeautifulSoup(html_text, "html.parser")
    full_text = re.sub(r"\s+", " ", soup.get_text(" ", strip=True))
    m_txt = re.search(
        r"Client\s*Balance\s*(?:is|:|-)?\s*([0-9]+(?:\.[0-9]+)?)\s*(?:BDT|৳)?",
        full_text,
        re.I,
    )
    if m_txt:
        return m_txt.group(1)

    return None


def build_session_and_fetch():
    user = os.getenv("VOIP_USER", "").strip()
    password = os.getenv("VOIP_PASS", "").strip()
    manual_cookie = os.getenv("VOIP_COOKIE", "").strip()

    if not manual_cookie and (not user or not password):
        return None, 1, {"error": "Login Not Configured"}

    session = requests.Session()
    session.headers.update({
        "User-Agent": (
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
            "AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36"
        ),
        "Accept": "text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8",
        "Accept-Language": "en-US,en;q=0.9",
        "Origin": "https://sip.registercamp.com",
    })

    if manual_cookie:
        session.headers["Cookie"] = manual_cookie

    try:
        r_login = session.get(LOGIN_URL, timeout=20)
        r_login.raise_for_status()

        soup = BeautifulSoup(r_login.text, "html.parser")
        form = soup.find("form")
        post_url = LOGIN_URL
        payload = {}

        if form:
            action = (form.get("action") or "").strip()
            if action and action != "#":
                post_url = urljoin(LOGIN_URL, action)

            for inp in form.find_all("input"):
                name = inp.get("name")
                if not name:
                    continue
                inp_type = (inp.get("type") or "text").lower()
                val = inp.get("value") or ""

                if inp_type == "hidden":
                    payload[name] = val or "login"
                elif name in ("u", "p") or inp_type == "password":
                    continue
                elif inp_type == "checkbox":
                    payload[name] = val or "1"
                elif inp_type in ("submit", "text", "email", "tel"):
                    payload[name] = val

            btn = form.find("button", attrs={"name": True})
            if btn and btn.get("name"):
                payload[btn.get("name")] = btn.get("value") or ""

        if user and password:
            payload["u"] = user
            payload["p"] = password

        targets = [post_url]
        if CP_LOGIN_URL not in targets:
            targets.append(CP_LOGIN_URL)

        bal = None
        final_html = ""
        final_url = ""
        dash_status = 0
        cf_mitigated = "cf-mitigated" in {k.lower(): v for k, v in r_login.headers.items()}

        for target in targets:
            if user and password:
                r_post = session.post(
                    target,
                    data=payload,
                    headers={"Referer": LOGIN_URL},
                    timeout=20,
                    allow_redirects=True,
                )
                bal = extract_client_balance(r_post.text)
                final_html = r_post.text
                final_url = str(r_post.url)
                dash_status = r_post.status_code

            if not bal:
                r_dash = session.get(DASHBOARD_URL, headers={"Referer": target}, timeout=20)
                dash_status = r_dash.status_code
                final_url = str(r_dash.url)
                final_html = r_dash.text
                bal = extract_client_balance(final_html)

            if bal:
                break

        title_match = re.search(r"<title[^>]*>(.*?)</title>", final_html or "", re.I | re.S)
        page_title = re.sub(r"\s+", " ", title_match.group(1)).strip() if title_match else ""

        debug_info = {
            "login_status": r_login.status_code,
            "cf_mitigated": cf_mitigated,
            "final_url": final_url,
            "dash_status": dash_status,
            "page_title": page_title,
        }

        if bal:
            return bal, 0, debug_info

        return None, 1, debug_info

    except Exception as exc:
        return None, 1, {"error": str(exc)}


@app.get("/")
@app.get("/balance")
def get_balance():
    username = request.args.get("username", "").strip()
    fmt = request.args.get("format", "json").strip().lower()

    bal_str, err_code, debug_info = build_session_and_fetch()
    if err_code != 0 or not bal_str:
        if fmt == "xml":
            return xml_response("Session expired or balance not found", error=1), 502
        return jsonify({
            "ok": False,
            "error": "Session expired or balance not found",
            "debug": debug_info,
        }), 502

    try:
        balance_val = float(bal_str)
    except ValueError:
        if fmt == "xml":
            return xml_response(bal_str, error=1), 502
        return jsonify({"ok": False, "error": f"Invalid balance format: {bal_str}"}), 502

    if fmt == "xml":
        return xml_response(f"{balance_val:.2f}", error=0)

    return jsonify({
        "ok": True,
        "username": username,
        "balance": balance_val,
        "currency": "BDT",
    })


if __name__ == "__main__":
    port = int(os.environ.get("PORT", 5000))
    app.run(host="0.0.0.0", port=port)
