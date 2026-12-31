"""Newsletter Bridge, end to end over HTTP (Joomla): first with AcyMailing switched off (storage, the editor's
settings, notices, a form that keeps working), then with it on. See README.md here for the lab it needs.

    python3 -I tests/e2e/e2e_joomla.py [joomla|joomla54|joomla-php85]

Leaves its form, design, page and subscribers in the lab ("NL ..." and *@nl-e2e.test). Switches AcyMailing
off and on, and gives the container a sendmail that writes to a file.
"""
import concurrent.futures
import html
import http.cookiejar
import json
import os
import re
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

SITE = sys.argv[1] if sys.argv[1:] else 'joomla'
DATABASE, PORT = {'joomla': ('joomla6', 8831), 'joomla54': ('joomla54', 8832), 'joomla-php85': ('joomla85', 8834)}[SITE]
WEB, DB, ROOT = f'newsletterbridge-lab-{SITE}-1', 'newsletterbridge-lab-db-1', f'http://localhost:{PORT}'
ADMIN = ROOT + '/administrator/index.php'
SCREEN = ADMIN + '?option=com_ajax&plugin=bfforms&group=system&format=html'
RUN = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'))


def db(sql):
    cmd = ['docker', 'exec', '-i', DB, 'mariadb', '-uroot', '-plab-local', '-N', '--raw', DATABASE]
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


def acymailing(on):
    db(f"update jl_extensions set enabled={int(on)} where element='com_acym'")


def sh(cmd, *args, **kw):
    return subprocess.run(['docker', 'exec', '-i', WEB, 'sh', '-c', cmd, *args], capture_output=True, text=True, check=True, **kw).stdout


def log_mark():
    """Writes a line of its own into the site's log."""
    line = f'e2e-{int(time.time())}-{secrets.token_hex(8)}'
    sh('echo "$0" >/proc/1/fd/2', line)
    return line


def log(start):
    """What was logged since that line. Docker collects the output with a delay: a second line, written now, shows that nothing is missing."""
    end = log_mark()
    for _ in range(200):
        text = subprocess.run(['docker', 'logs', '--since', start.split('-')[1], WEB], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=True).stdout
        if start in text and end in text:
            return text.split(start, 1)[1].split(end, 1)[0]
        time.sleep(0.05)
    sys.exit('the log does not show the lines written into it')


def mail_server(works):
    sh('cat > /usr/local/bin/mail-sink && chmod 755 /usr/local/bin/mail-sink', input='#!/bin/sh\n' + ('cat >> /tmp/php-mail.txt\n' if works else 'cat > /dev/null\nexit 1\n'))


def mails(to):
    return len(re.findall(r'^To: .*' + re.escape(to), sh('cat /tmp/php-mail.txt'), re.M))


def person(email):
    """name, confirmed, then "list:status" for each list; [] when AcyMailing does not know the address."""
    row = db(f"select u.name, u.confirmed, group_concat(concat(l.list_id, ':', l.status)) from jl_acym_user u left join jl_acym_user_has_list l on l.user_id=u.id where u.email='{email}' group by u.id")
    return row.split('\t') if row else []


STARTED = log_mark()
sh('echo "sendmail_path=/usr/local/bin/mail-sink" > /usr/local/etc/php/conf.d/zz-mail-sink.ini; touch /tmp/php-mail.txt; chmod 666 /tmp/php-mail.txt; apachectl graceful 2>/dev/null')
mail_server(True)
acymailing(False)
admin, guest = Client(), Client()
token = re.search(r'name="([0-9a-f]{32})" value="1"', admin.go(ADMIN)[2]).group(1)
admin.go(ADMIN, {'username': 'admin', 'passwd': 'yootheme-local-123', 'option': 'com_login', 'task': 'login', token: 1})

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
form_id = canvas(json.loads(db(f'select content from jl_modules where id={design}')))['props'].get('form_id')
stored = lambda: json.loads(db(f"select settings from jl_newsletterbridge_forms where form='convertforms:{form_id}'") or 'null')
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


def visit():
    page = guest.go(ROOT + '/index.php')[2]
    form = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
    time.sleep(4)  # Bridged Forms refuses a form sent within seconds of being rendered
    return page, form


def send(form, email, name='Ada Lovelace', newsletter=True, terms=True):
    values, boxes = [], []
    for tag in re.findall(r'<input[^>]*>', form.group(0)):
        n, v = re.search(r'\bname="([^"]*)"', tag), re.search(r'\bvalue="([^"]*)"', tag)
        if n:
            n, v = html.unescape(n.group(1)), html.unescape(v.group(1)) if v else ''
            if 'type="checkbox"' in tag:
                boxes.append((n, v or '1'))
            else:
                values.append((n, (email if 'type="email"' in tag else name) if n.startswith('f[') else v))
    values += boxes[:1] * terms + boxes[1:] * newsletter
    status, _, body = guest.go(urllib.parse.urljoin(ROOT, html.unescape(form.group(1))), values, {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'})
    try:
        return status, json.loads(body)['status'], body
    except ValueError:
        return status, 'no JSON', body


page, form = visit()
check('the page shows the form, and no list', bool(form) and 'acymailing' not in page and 'newsletter_list' not in page, page[-300:])
answer = send(form, f'nl{RUN}@nl-e2e.test')
check('without AcyMailing the form still works', answer[:2] == (200, 'sent'), answer)

canvas(layout)['children'].pop()
module(layout)
check('removing the box forgets the form', stored() is None, stored())

# --- with AcyMailing ----------------------------------------------------------------------------
acymailing(True)
check('nothing to announce when all is set', 'Newsletter Bridge:' not in admin.go(ADMIN)[2])
XML = '/var/www/html/plugins/system/bfforms/bfforms.xml'
forms_version = re.search(r'<version>(.+?)</version>', sh(f'cat {XML}')).group(1)
sh(f"sed -i 's#<version>{forms_version}<#<version>0.7.0<#' {XML}")
check('the admin is told that Bridged Forms 0.7.0 is too old', 'Update Yoolab Bridged Forms to 0.7.1' in admin.go(ADMIN)[2])
sh(f"sed -i 's#<version>0.7.0<#<version>{forms_version}<#' {XML}")
LIST = db("select id from jl_acym_list where type='standard' and active=1 order by id limit 1")
editor = admin.go(url)[2]
check('the editor offers the AcyMailing lists', f'acymailing:{LIST}' in editor and 'Activate AcyMailing and create a list' not in editor, url)
layout = module()
canvas(layout)['children'].append(row_of('consent', label='Send me the newsletter', newsletter_list=f'acymailing:{LIST}'))
module(layout)
check('the box is linked to the list again', list((stored() or {'lists': {}})['lists'].values()) == [f'acymailing:{LIST}'], stored())
email, plain, refused, gone, nomail = (f'{x}{RUN}@nl-e2e.test' for x in ('ada', 'plain', 'refused', 'gone', 'nomail'))
form = visit()[1]
answer = send(form, plain, newsletter=False)
check('accepting only the terms subscribes nobody', answer[:2] == (200, 'sent') and not person(plain), (answer, person(plain)))
answer = send(form, refused, terms=False)
check('a refused form subscribes nobody', answer[0] == 422 and not person(refused), (answer, person(refused)))
answer = send(form, email)
check('ticking the newsletter box subscribes, waiting for confirmation', answer[:2] == (200, 'sent') and person(email) == ['Ada Lovelace', '0', f'{LIST}:1'], (answer, person(email)))
check("AcyMailing's confirmation email goes out, once", mails(email) == 1, mails(email))
send(form, email, 'Mallory')
check('signing up again at once keeps the name and sends no second email', person(email)[0] == 'Ada Lovelace' and mails(email) == 1, (person(email), mails(email)))
kept = sh('grep -rlE "nl-e2e" /var/www/html/cache /var/www/html/administrator/cache || true') + db("select settings from jl_newsletterbridge_forms where settings like '%nl-e2e%'")
check('the plugin stores no address', not kept, kept)
sh('rm -rf /var/www/html/cache/newsletterbridge /var/www/html/administrator/cache/newsletterbridge')
send(form, email, 'Mallory')
check('later it sends the confirmation again', mails(email) == 2, mails(email))
link = re.findall(r'https?://[^\s"<>]*confirm[^\s"<>]*', sh('cat /tmp/php-mail.txt').replace('=\n', '').replace('=3D', '='))
status = guest.go(html.unescape(link[-1]))[0] if link else 0
check("the link in the email confirms the subscriber", status == 200 and person(email)[1] == '1', (link[-1:], status, person(email)))
db(f"update jl_acym_user_has_list set status=0 where user_id=(select id from jl_acym_user where email='{email}')")
answer = send(form, email, 'Mallory')
check('a stranger cannot re-subscribe someone who left', answer[:2] == (200, 'sent') and person(email) == ['Ada Lovelace', '1', f'{LIST}:0'], (answer, person(email)))
# --- what a stranger could try ------------------------------------------------------------------
def forget():
    """The site's memory of recent emails and of the form's rate limit."""
    sh('cd /var/www/html && rm -rf cache/newsletterbridge administrator/cache/newsletterbridge')
    db('delete from jl_bfforms_limits')


forget()
left, victim, long, twice = (f'{x}{RUN}@nl-e2e.test' for x in ('left', 'victim', 'long', 'twice'))
send(form, left)
db(f"update jl_acym_user_has_list set status=0 where user_id=(select id from jl_acym_user where email='{left}')")
forget()
send(form, left, 'Mallory')
check('nor someone who left before confirming, and they get no email', person(left) == ['Ada Lovelace', '0', f'{LIST}:0'] and mails(left) == 1, (person(left), mails(left)))
send(form, victim, 'Win a prize at http://evil.example/x')
check("a stranger's text never travels in the confirmation email", mails(victim) == 1 and 'evil' not in sh('cat /tmp/php-mail.txt').split(victim, 1)[1] and 'evil' not in person(victim)[0], person(victim))
send(form, long, 'Ada ' * 100)
check('a very long name is cut, not a reason to lose the subscriber', bool(person(long)))
with concurrent.futures.ThreadPoolExecutor(8) as pool:
    answers = list(pool.map(lambda _: send(form, twice), range(6)))
check('six clicks at once: one subscriber, one email', {a[:2] for a in answers} == {(200, 'sent')} and person(twice)[2] == f'{LIST}:1' and mails(twice) == 1, ([a[:2] for a in answers], [a[2][:500] for a in answers if a[1] != 'sent'][:1], person(twice), mails(twice)))
forget()
with concurrent.futures.ThreadPoolExecutor(8) as pool:
    answers = list(pool.map(lambda _: send(form, twice), range(6)))
check('and later, six at once: one more email', mails(twice) == 2, ([a[:2] for a in answers], mails(twice)))
forget()

settings = db(f"select settings from jl_newsletterbridge_forms where form='convertforms:{form_id}'")
db(f"update jl_newsletterbridge_forms set settings=replace(settings, 'acymailing:{LIST}', 'acymailing:99999') where form='convertforms:{form_id}'")
answer = send(form, gone)
check('a list deleted later creates and mails nobody', answer[:2] == (200, 'sent') and not person(gone) and not mails(gone), (answer, person(gone)))
db(f"update jl_newsletterbridge_forms set settings='{settings}' where form='convertforms:{form_id}'")
mail_server(False)
answer = send(form, nomail)
check('a confirmation email that cannot go out does not reach the visitor', answer[:2] == (200, 'sent') and person(nomail), (answer, person(nomail)))
mail_server(True)

lines = log(STARTED).splitlines()
ours = [x for x in lines if '"newsletterbridge"' in x.replace('\\', '')]
check('the log has outcomes and no address', all(any(o in x for x in ours) for o in ('unavailable', 'created', 'unchanged', 'refused', 'list_missing', 'confirmation_failed')) and not any('nl-e2e' in x for x in ours), ours[-6:])
check('no other log line has an address either', not any('nl-e2e' in x for x in lines), [x for x in lines if 'nl-e2e' in x][:3])
# A warning or an error of any code counts: the plugin may have called the other code wrongly. A deprecation or a notice
# counts when it is about this plugin; those of other code (only the sites on the newest PHP report them) are printed
# as notes by run.sh ("silent").
bad = [x for x in lines if 'listener_error' in x or re.search(r'PHP (Warning|Fatal|Parse)', x)
       or (re.search(r'PHP (Deprecated|Notice)', x) and re.search(r'newsletter-?bridge', x, re.I))]
check('no PHP warning, nothing from PHP about the plugin, no failed listener', not bad, bad[-3:])
print('page', ROOT + '/index.php')
print('failed:', failed)
sys.exit(1 if failed else 0)
