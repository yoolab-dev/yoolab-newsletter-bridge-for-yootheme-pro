"""Newsletter Bridge, end to end over HTTP (Joomla), WITHOUT AcyMailing: storage, the editor's settings,
notices, and a form that keeps working. See README.md here for the lab it needs.

    python3 -I tests/e2e/e2e_joomla.py [path of the Bridged Forms repository]

Leaves its form, design and page in the lab ("NL ...").
"""
import html
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

FORMS = os.path.abspath(sys.argv[1]) if sys.argv[1:] else os.path.join(os.path.dirname(os.path.abspath(__file__)), '../../../forms')
WEB, DB, ROOT = 'bfforms-jm-web-1', 'bfforms-jm-db-1', 'http://127.0.0.1:8091'
ADMIN = ROOT + '/administrator/index.php'
SCREEN = ADMIN + '?option=com_ajax&plugin=bfforms&group=system&format=html'
STARTED = RUN = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'))


def db(sql):
    cmd = ['docker', 'exec', '-i', DB, 'mariadb', '-uapp', '-papp-local', '-N', '--raw', 'joomla']
    return subprocess.run(cmd, input=sql, capture_output=True, text=True, check=True).stdout.strip()


class Client:
    def __init__(self):
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

    def go(self, url, data=None, headers=None):
        if isinstance(data, (dict, list)):
            data = urllib.parse.urlencode(data).encode()
        try:
            r = self.op.open(urllib.request.Request(url, data, headers or {}), timeout=40)
        except urllib.error.HTTPError as e:
            r = e
        return r.status, r.geturl(), r.read().decode('utf8', 'replace')


admin, guest = Client(), Client()
token = re.search(r'name="([0-9a-f]{32})" value="1"', admin.go(ADMIN)[2]).group(1)
password = re.search(r'JOOMLA_ADMIN_PASSWORD:\s*(\S+)', open(FORMS + '/dev/joomla/compose.yml', encoding='utf8').read()).group(1)
admin.go(ADMIN, {'username': 'admin', 'passwd': password, 'option': 'com_login', 'task': 'login', token: 1})

check('the dashboard says that AcyMailing is missing', 'Install and activate AcyMailing' in admin.go(ADMIN)[2])
check('and so does the plugin list, once', admin.go(ADMIN + '?option=com_plugins')[2].count('alert-warning">Yoolab Newsletter Bridge: Install and activate AcyMailing') == 1)
check('other screens stay quiet', 'Newsletter Bridge:' not in admin.go(ADMIN + '?option=com_content')[2])
check('visitors are told nothing', 'Newsletter Bridge' not in guest.go(ROOT + '/')[2])

# --- design a form in the builder ---------------------------------------------------------------
page = admin.go(SCREEN)[2]
token = re.search(r'<input type="hidden" name="([0-9a-f]{32})" value="1">', page).group(1)
_, url, editor = admin.go(SCREEN, {'bfforms_title': f'NL contact {RUN}', token: 1})
design = re.search(r'bfforms_design(?:%3D|=)(\d+)', url).group(1)
style = re.search(r'templateStyle=(\d+)', url).group(1)
check('the editor has the two settings', 'newsletter_list' in editor and 'newsletter_name' in editor and 'Activate AcyMailing and create a list' in editor, url)


def module(data=None):
    q = f'{ADMIN}?option=com_ajax&p=module&format=raw&templateStyle={style}'
    if data is None:
        return json.loads(admin.go(f'{q}&id={design}')[2])['content']
    return admin.go(q, json.dumps({'id': design, 'data': {'content': data}}).encode(), {'Content-Type': 'application/json', 'X-XSRF-Token': token})


def canvas(node):
    return node if node.get('type') == 'bfforms_canvas' else next((c for c in map(canvas, node.get('children') or []) if c), None)


def row_of(kind, **props):
    node = {'type': kind, 'props': props} if kind.startswith('bfforms_') else {'type': 'bfforms_input', 'props': {'field_kind': kind, **props}}
    return {'type': 'row', 'children': [{'type': 'column', 'props': {}, 'children': [node]}]}


layout = module()
canvas(layout)['children'] = [
    row_of('text', label='Your name', newsletter_name=True), row_of('email', label='Your email', field_required=True),
    row_of('consent', label='I accept the terms', field_required=True), row_of('consent', label='Send me the newsletter', newsletter_list='acymailing:1'),
]
status, _, body = module(layout)
form = canvas(json.loads(db(f'select content from jl_modules where id={design}')))['props'].get('form_id')
stored = lambda: json.loads(db(f"select settings from jl_newsletterbridge_forms where form='convertforms:{form}'") or 'null')
got = stored()
check('saving stores which box joins which list, and the name field', status == 200 and got and list(got['lists'].values()) == ['acymailing:1'] and len(got['name']) == 1, (status, body, got))
layout = module()
status, _, body = module(layout)
check('saving again changes nothing', stored() == got, (status, body, stored()))

# --- a visitor sends it -------------------------------------------------------------------------
ref = json.dumps({'type': 'fragment', 'children': [row_of('bfforms_form_ref', definition=design)]}, separators=(',', ':')).replace('\\', '\\\\').replace("'", "''")
db("update jl_modules set published=0 where title like 'E2E page%' or title like 'NL page%';"
   "insert into jl_modules (title, note, content, ordering, position, published, module, access, showtitle, params, client_id, language) "
   f"values ('NL page {RUN}', '', '{ref}', 1, 'top', 1, 'mod_yootheme_builder', 1, 0, '{{}}', 0, '*'); insert into jl_modules_menu (moduleid, menuid) values (last_insert_id(), 0);")
page = guest.go(ROOT + '/index.php')[2]
m = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
check('the page shows the form, and no list', bool(m) and 'acymailing' not in page and 'newsletter_list' not in page, page[-300:])
values = []
for tag in re.findall(r'<input[^>]*>', m.group(0)):
    n, v = re.search(r'\bname="([^"]*)"', tag), re.search(r'\bvalue="([^"]*)"', tag)
    if n:
        n, v = html.unescape(n.group(1)), html.unescape(v.group(1)) if v else ''
        text = f'nl{RUN}@nl-e2e.test' if 'type="email"' in tag else 'Ada Lovelace'
        values.append((n, v or '1' if 'type="checkbox"' in tag else text if n.startswith('f[') else v))
time.sleep(4)
status, _, body = guest.go(urllib.parse.urljoin(ROOT, html.unescape(m.group(1))), values, {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'})
check('without AcyMailing the form still works', status == 200 and json.loads(body)['status'] == 'sent', (status, body))

canvas(layout)['children'].pop()
module(layout)
check('removing the box forgets the form', stored() is None, stored())

log = subprocess.run(['docker', 'logs', '--since', STARTED, WEB], capture_output=True, text=True, check=False)
lines = (log.stdout + log.stderr).splitlines()
ours = [x for x in lines if '"newsletterbridge"' in x.replace('\\', '')]
check('the log says why nobody was subscribed, without the address', len(ours) == 1 and 'unavailable' in ours[0] and 'nl-e2e' not in ours[0], ours)
bad = [x for x in lines if re.search(r'PHP (Warning|Fatal|Deprecated|Notice)|listener_error', x)]
check('no PHP warning or failed listener', not bad, bad[-3:])
print('failed:', failed)
sys.exit(1 if failed else 0)
