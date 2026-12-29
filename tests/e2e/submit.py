"""Sends the Bridged Forms form of a lab page like a visitor without JavaScript would, and prints "<HTTP status> <answer>".

    python3 -I tests/e2e/submit.py <page address> <email> [plain]      plain = without ticking the newsletter box
    python3 -I tests/e2e/submit.py <page address> --targets <count>    vegeta targets for stress.sh, one address each
"""
import base64
import html
import json
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

page, email = sys.argv[1:3]
if urllib.parse.urlsplit(page).hostname != 'localhost':
    sys.exit('submit: only the lab on localhost')
found = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', urllib.request.urlopen(page, timeout=30).read().decode(), re.S)
if not found:
    sys.exit('submit: no form on the page')
action = urllib.parse.urljoin(page, html.unescape(found.group(1)))


def body(address, newsletter=True):
    values, boxes = [], []
    for tag in re.findall(r'<(?:input|textarea)[^>]*>', found.group(0)):
        name, value = re.search(r'\bname="([^"]*)"', tag), re.search(r'\bvalue="([^"]*)"', tag)
        if name:
            name, value = html.unescape(name.group(1)), html.unescape(value.group(1)) if value else ''
            if 'type="checkbox"' in tag:
                boxes.append((name, value or '1'))
            else:
                values.append((name, (address if 'type="email"' in tag else 'Ada Lovelace') if name.startswith('f[') else value))
    return urllib.parse.urlencode(values + (boxes if newsletter else boxes[:1])).encode()


headers = {'Accept': 'application/json', 'Referer': page, 'Content-Type': 'application/x-www-form-urlencoded'}
time.sleep(4)  # Bridged Forms refuses a form sent within seconds of being rendered
if email == '--targets':
    for i in range(int(sys.argv[3])):
        print(json.dumps({'method': 'POST', 'url': action, 'header': {k: [v] for k, v in headers.items()},
                          'body': base64.b64encode(body(f'load{i}@nl-stress.test')).decode()}))
    sys.exit()
try:
    answer = urllib.request.urlopen(urllib.request.Request(action, body(email, 'plain' not in sys.argv[3:]), headers), timeout=60)
except urllib.error.HTTPError as error:
    answer = error
print(answer.status, answer.read().decode('utf8', 'replace')[:600])
