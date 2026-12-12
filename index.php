import os
import re
from urllib.parse import urljoin
from flask import Flask, Response, jsonify
import requests
from bs4 import BeautifulSoup

app = Flask(__name__)

LOGIN_URL = "https://sip.registercamp.com/"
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

    if not user or not password:
        return "Login Not Configured", 1, {}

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

    try:
        r_login = session.get(LOGIN_URL, timeout=20)
        r_login.raise_for_status()

        soup = BeautifulSoup(r_login.text, "html.parser")
        form = soup.find("form")
        post_url = LOGIN_URL
        payload = {}
        hidden_values = {}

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
                    payload[name] = val
                    hidden_values[name] = val
                elif name in ("u", "p") or inp_type == "password":
                    continue
                elif inp_type == "checkbox":
                    if inp.has_attr("checked"):
                        payload[name] = val or "1"
                elif inp_type == "submit":
                    payload[name] = val
                elif inp_type in ("text", "email", "tel"):
                    payload[name] = val

            btn = form.find("button", attrs={"name": True})
            if btn and btn.get("name"):
                payload[btn.get("name")] = btn.get("value") or ""

        payload["u"] = user
        payload["p"] = password

        r_post = session.post(
            post_url,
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
            r_dash = session.get(DASHBOARD_URL, headers={"Referer": post_url}, timeout=20)
            dash_status = r_dash.status_code
            final_url = str(r_dash.url)
            final_html = r_dash.text
            bal = extract_client_balance(final_html)

        title_match = re.search(r"<title[^>]*>(.*?)</title>", final_html or "", re.I | re.S)
        page_title = re.sub(r"\s+", " ", title_match.group(1)).strip() if title_match else ""

        debug_info = {
            "login_status": r_login.status_code,
            "post_url": post_url,
            "post_status": r_post.status_code,
            "final_url": final_url,
            "dash_status": dash_status,
            "page_title": page_title,
            "hidden_values": hidden_values,
            "cookies_count": len(session.cookies),
        }

        if bal:
            return f"৳{bal}", 0, debug_info

        return "Session Expired", 1, debug_info

    except requests.RequestException as e:
        return "Connection Failed", 1, {"error": str(e)}


@app.route("/")
def home():
    return jsonify({"status": "ok", "service": "hostserver-balance"})


@app.route("/balance")
def balance():
    bal_str, err, _ = build_session_and_fetch()
    return xml_response(bal_str, err)


@app.route("/debug-check")
def debug_check():
    bal_str, err, info = build_session_and_fetch()
    return jsonify({"balanceString": bal_str, "error": err, "debug": info})


if __name__ == "__main__":
    port = int(os.environ.get("PORT", 5000))
    app.run(host="0.0.0.0", port=port)
