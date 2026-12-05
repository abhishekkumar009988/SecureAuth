"""Verify concurrent operations using a fresh synthetic account and local Mailpit."""
import argparse
import concurrent.futures
import http.cookies
import json
import re
import secrets
import time
import urllib.error
import urllib.parse
import urllib.request

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--port", type=int, default=8080)
parser.add_argument("--mailpit-port", type=int, default=8025)
args = parser.parse_args()
origin = "http://127.0.0.1:" + str(args.port)
inbox = "http://127.0.0.1:" + str(args.mailpit_port)
email = "qa-" + secrets.token_hex(8) + "@example.org"
password = "M8!" + secrets.token_hex(16)

def call(path, data, cookie=None):
    headers = {"Content-Type": "application/json", "Accept": "application/json", "X-SecureAuth": "1"}
    if cookie:
        headers["Cookie"] = "sa_refresh=" + cookie
    request = urllib.request.Request(origin + "/api/v1/auth/" + path, json.dumps(data).encode(), headers)
    try:
        response = urllib.request.build_opener(urllib.request.ProxyHandler({})).open(request, timeout=15)
    except urllib.error.HTTPError as error:
        response = error
    with response:
        response.read()
        return response.status, response.headers

def race(operation, expected):
    with concurrent.futures.ThreadPoolExecutor(2) as pool:
        observed = sorted(pool.map(lambda _: operation()[0], range(2)))
    assert observed == expected, (observed, expected)
    print(observed)

def mail_json(path):
    with urllib.request.build_opener(urllib.request.ProxyHandler({})).open(inbox + path, timeout=5) as response:
        return json.load(response)

race(lambda: call("register", {"name": "Test Member", "email": email, "password": password, "password_confirmation": password}), [201, 422])
for _ in range(30):
    messages = mail_json("/api/v1/search?" + urllib.parse.urlencode({"query":"to:" + email}))["messages"]
    if messages:
        break
    time.sleep(1)
else:
    raise RuntimeError("The verification email did not arrive in Mailpit.")
body = mail_json("/api/v1/message/" + messages[0]["ID"])["HTML"]
code = re.search(r"<strong>(\d{6})</strong>", body)[1]
race(lambda: call("verify-otp", {"email":email,"code":code}), [204, 422])
status, headers = call("login", {"email": email, "password": password})
assert status == 200
jar = http.cookies.SimpleCookie()
for value in headers.get_all("Set-Cookie"):
    jar.load(value)
race(lambda: call("refresh", {}, jar["sa_refresh"].value), [200, 401])
