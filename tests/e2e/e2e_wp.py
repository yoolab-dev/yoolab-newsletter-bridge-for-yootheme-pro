"""Newsletter Bridge, end to end over HTTP (WordPress). See README.md here for the lab it needs.

    python3 -I tests/e2e/e2e_wp.py [wordpress|wordpress-php86]

Leaves its forms, pages and subscribers in the lab ("NL ..." and *@nl-e2e.test). Switches AcyMailing off
and on, and gives the container a sendmail that writes to a file.
"""
import concurrent.futures
import html
import json
import re
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

SITE = sys.argv[1] if sys.argv[1:] else 'wordpress'
CLI = ['docker', 'exec', '-i', f"newsletterbridge-lab-wp-cli{SITE.removeprefix('wordpress')}-1", 'wp', '--user=admin']
WEB = f'newsletterbridge-lab-{SITE}-1'
RUN = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'))


def wp(code):
    r = subprocess.run(CLI + ['eval-file', '-'], input='<?php ' + code, capture_output=True, text=True, check=False)
    if r.returncode or '{' not in r.stdout:
        sys.exit(r.stdout + r.stderr)
    return json.loads(r.stdout[r.stdout.index('{'):])


def person(email):
    return wp("global $wpdb; $u = $wpdb->get_row($wpdb->prepare('SELECT id, name, confirmed, source FROM wp_acym_user WHERE email=%s', '" + email + "'), ARRAY_A);"
              "echo json_encode(['user' => $u, 'lists' => $u ? $wpdb->get_results('SELECT list_id, status FROM wp_acym_user_has_list WHERE user_id=' . (int) $u['id'] . ' ORDER BY list_id', ARRAY_A) : []]);")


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
    """AcyMailing sends through PHP mail(), not wp_mail(): give the container a sendmail that keeps the mail, or fails."""
    sh('cat > /usr/local/bin/mail-sink && chmod 755 /usr/local/bin/mail-sink', input='#!/bin/sh\n' + ('cat >> /tmp/php-mail.txt\n' if works else 'cat > /dev/null\nexit 1\n'))


def mails(to):
    return re.findall(r'^To: .*' + re.escape(to), sh('cat /tmp/php-mail.txt 2>/dev/null || true'), re.M)


STARTED = log_mark()
sh('echo "sendmail_path=/usr/local/bin/mail-sink" > /usr/local/etc/php/conf.d/zz-mail-sink.ini; touch /tmp/php-mail.txt; chmod 666 /tmp/php-mail.txt; apachectl graceful 2>/dev/null')
mail_server(True)
# AcyMailing's first-run screen asks for the sender; without one it sends nothing.
wp("foreach (['from_name' => 'Lab', 'from_email' => 'lab@nl-e2e.test', 'replyto_name' => 'Lab', 'replyto_email' => 'lab@nl-e2e.test'] as $k => $v) { $GLOBALS['wpdb']->replace('wp_acym_configuration', ['name' => $k, 'value' => $v]); } echo '{}';")

data = wp(r"""
use Bfforms\Builder\Canvas; use Bfforms\Builder\FormWriters; use Bfforms\WordPress\Definitions\WpDefinitionStore; use YOOtheme\Builder; use function YOOtheme\app;
$run = '""" + RUN + r"""';
$list = (string) $GLOBALS['wpdb']->get_var("SELECT id FROM wp_acym_list WHERE type='standard' ORDER BY id LIMIT 1");
$type = json_decode(json_encode(app(Builder::class)->getType(Canvas::INPUT)), true);
$field = fn($kind, $p) => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $p)];
$out = ['list' => $list, 'options' => $type['fields']['newsletter_list']['options'] ?? null, 'forms' => []];
foreach (app(FormWriters::class)->active() as $w) {
    $id = app(WpDefinitionStore::class)->create("NL {$w->label()} {$run}", $w->provider());
    $layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id));
    Canvas::find($layout)->children = [
        Canvas::row($field('text', ['label' => 'Your name', 'newsletter_name' => true])),
        Canvas::row($field('email', ['label' => 'Your email', 'field_required' => true])),
        Canvas::row($field('consent', ['label' => 'I accept the terms', 'field_required' => true])),
        Canvas::row($field('consent', ['label' => 'Send me the newsletter', 'newsletter_list' => "acymailing:$list"])),
    ];
    $node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
    wp_update_post(['ID' => $id, 'post_content' => wp_slash('<!-- ' . json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->')]);
    $page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => "NL page {$w->provider()} {$run}", 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]);
    $out['forms'][] = ['provider' => $w->provider(), 'error' => Canvas::find($node)->props['sync_error'] ?? Canvas::find($node)->props->sync_error ?? '', 'page' => get_permalink($page)];
}
$w = app(FormWriters::class)->active()[array_key_first(app(FormWriters::class)->active())];
$id = app(WpDefinitionStore::class)->create("NL friend {$run}", $w->provider());
$layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id));
Canvas::find($layout)->children = [
    Canvas::row($field('text', ['label' => 'Your name', 'newsletter_name' => true])),
    Canvas::row($field('email', ['label' => 'Your email (optional)'])),
    Canvas::row($field('email', ['label' => 'Email of a friend we should invite'])),
    Canvas::row($field('consent', ['label' => 'Send me the newsletter', 'newsletter_list' => "acymailing:$list"])),
];
$node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
wp_update_post(['ID' => $id, 'post_content' => wp_slash('<!-- ' . json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->')]);
$out['friend'] = get_permalink(wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => "NL page friend {$run}", 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]));
echo json_encode($out);
""")
check('the Consent field offers the AcyMailing lists', 'acymailing:' + data['list'] in (data['options'] or {}).values(), data)
LIST = data['list']
visits = []
for f in data['forms'] + [{'provider': 'friend', 'error': '', 'page': data['friend']}]:
    page = urllib.request.urlopen(f['page'], timeout=30).read().decode()
    m = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
    check(f"{f['provider']}: the page shows the form, and no list id", bool(m) and not f['error'] and 'newsletter_list' not in page and 'acymailing:' not in page, f)
    visits.append((f['provider'], f['page'], html.unescape(m.group(1)), m.group(0)))
friend = visits.pop()
time.sleep(4)


def submit(visit, email, name, newsletter):
    _, referer, action, form = visit
    emails = [email] if isinstance(email, str) else list(email)
    values, boxes = [], []
    for tag in re.findall(r'<(?:input|textarea)[^>]*>', form):
        n = re.search(r'\bname="([^"]*)"', tag)
        v = re.search(r'\bvalue="([^"]*)"', tag)
        if not n:
            continue
        n, v = html.unescape(n.group(1)), html.unescape(v.group(1)) if v else ''
        if 'type="checkbox"' in tag:
            boxes.append((n, v or '1'))
        elif n.startswith('f['):
            values.append((n, emails.pop(0) if 'type="email"' in tag else name))
        else:
            values.append((n, v))
    values += boxes[:1] + (boxes[1:] if newsletter else [])
    r = urllib.request.Request(action, urllib.parse.urlencode(values).encode(), {'Accept': 'application/json', 'Referer': referer})
    try:
        a = urllib.request.urlopen(r, timeout=60)
    except urllib.error.HTTPError as e:
        a = e
    return a.status, a.read().decode()


for visit in visits:
    p = visit[0]
    email = f'{p}{RUN}@nl-e2e.test'
    status, body = submit(visit, email, 'Ada Lovelace', False)
    check(f'{p}: accepting only the terms subscribes nobody', status == 200 and person(email)['user'] is None, (status, body))
    status, body = submit(visit, email, 'Ada Lovelace', True)
    got = person(email)
    check(f'{p}: ticking the newsletter box subscribes, waiting for confirmation', status == 200 and got['user'] and got['user']['name'] == 'Ada Lovelace'
          and got['user']['confirmed'] == '0' and got['lists'] == [{'list_id': LIST, 'status': '1'}], (status, body, got))
    check(f"{p}: AcyMailing's confirmation email goes out, once", len(mails(email)) == 1, mails(email))

visit, email = visits[0], f'{visits[0][0]}{RUN}@nl-e2e.test'
submit(visit, email, 'Mallory', True)
got = person(email)
check('signing up again at once keeps the name and sends no second email', got['user']['name'] == 'Ada Lovelace' and len(mails(email)) == 1, (got, len(mails(email))))
rows = wp("echo json_encode(['r' => $GLOBALS['wpdb']->get_col(\"SELECT CONCAT(option_name, option_value) FROM wp_options WHERE option_name LIKE '%newsletterbridge%'\")]);")['r']
check('the plugin stores no address', len(rows) > 1 and not any('nl-e2e' in x for x in rows), rows)
wp("$GLOBALS['wpdb']->query(\"DELETE FROM wp_options WHERE option_name LIKE '\\_transient%newsletterbridge%'\"); wp_cache_flush(); echo '{}';")
submit(visit, email, 'Mallory', True)
check('later it sends the confirmation again', len(mails(email)) == 2, len(mails(email)))
wp(f"$GLOBALS['wpdb']->query(\"UPDATE wp_acym_user SET confirmed=1 WHERE email='{email}'\"); $GLOBALS['wpdb']->query(\"UPDATE wp_acym_user_has_list SET status=0 WHERE user_id={int(got['user']['id'])}\"); echo '{{}}';")
status, body = submit(visit, email, 'Mallory', True)
got = person(email)
check('a stranger cannot re-subscribe someone who left', status == 200 and got['lists'] == [{'list_id': LIST, 'status': '0'}] and got['user']['name'] == 'Ada Lovelace', (status, body, got))

# --- what a stranger could try ------------------------------------------------------------------
FORGET = "$GLOBALS['wpdb']->query(\"DELETE FROM wp_options WHERE option_name LIKE '%\\_newsletterbridge\\_%' OR option_name LIKE '%bfforms\\_rl%'\"); wp_cache_flush(); echo '{}';"
wp(FORGET)
invited = f'invited{RUN}@nl-e2e.test'
status, body = submit(friend, ['', invited], 'Mallory', True)
check("an empty first address never signs up another field's address", status == 200 and person(invited)['user'] is None and not mails(invited), (status, body, person(invited)))

left = f'left{RUN}@nl-e2e.test'
submit(visit, left, 'Ada Lovelace', True)
wp(f"$GLOBALS['wpdb']->query(\"UPDATE wp_acym_user_has_list SET status=0 WHERE user_id=(SELECT id FROM wp_acym_user WHERE email='{left}')\"); echo '{{}}';")
wp(FORGET)
submit(visit, left, 'Mallory', True)
got = person(left)
check('nor someone who left before confirming, and they get no email', got['lists'] == [{'list_id': LIST, 'status': '0'}] and len(mails(left)) == 1, (got, len(mails(left))))

for i, text in enumerate(('Win 1000 EUR at http://evil.example/x', 'Look: evil.example', 'Hi {subscriber:email}', 'Ada\r\nBcc: x@evil.example')):
    victim = f'victim{i}{RUN}@nl-e2e.test'
    status, body = submit(visit, victim, text, True)
    sent = [m for m in re.split(r'(?m)^To: ', sh('cat /tmp/php-mail.txt')) if m.startswith((victim, f'<{victim}')) or victim in m.split('\n')[0]]
    check(f"a stranger's text never travels in the confirmation email ({i})", status == 200 and person(victim)['user'] and len(sent) == 1 and 'evil' not in sent[0] and '1000 EUR' not in sent[0], (status, body, sent[:1]))
wp(FORGET)
long = f'long{RUN}@nl-e2e.test'
status, body = submit(visit, long, 'Ada ' * 100, True)
check('a very long name is cut, not a reason to lose the subscriber', status == 200 and person(long)['user'] is not None, (status, body))

twice = f'twice{RUN}@nl-e2e.test'
with concurrent.futures.ThreadPoolExecutor(8) as pool:
    answers = list(pool.map(lambda _: submit(visit, twice, 'Ada Lovelace', True)[0], range(8)))
check('eight clicks at once: one subscriber, one email', set(answers) == {200} and len(person(twice)['lists']) == 1 and len(mails(twice)) == 1, (answers, person(twice), len(mails(twice))))
wp(FORGET)
with concurrent.futures.ThreadPoolExecutor(8) as pool:
    answers = list(pool.map(lambda _: submit(visit, twice, 'Ada Lovelace', True)[0], range(8)))
check('and later, eight at once: one more email', len(mails(twice)) == 2, (answers, len(mails(twice))))
wp(FORGET)

gone = wp("$w = $GLOBALS['wpdb']; $w->insert('wp_acym_list', ['name' => 'NL temporary', 'active' => 1, 'visible' => 1, 'cms_user_id' => 1, 'access' => '', 'description' => '', 'type' => 'standard']); echo json_encode(['id' => $w->insert_id]);")['id']
key = wp("$all = get_option('newsletterbridge_forms'); echo json_encode(['k' => array_key_last(array_filter($all, fn($k) => str_starts_with($k, '" + visits[1][0] + ":'), ARRAY_FILTER_USE_KEY))]);")['k']
swap = "$all = get_option('newsletterbridge_forms'); $f = array_key_first($all['%s']['lists']); $all['%s']['lists'][$f] = 'acymailing:%s'; update_option('newsletterbridge_forms', $all, false); echo '{}';"
wp(swap % (key, key, gone) + f"$GLOBALS['wpdb']->delete('wp_acym_list', ['id' => {int(gone)}]);")
status, body = submit(visits[1], f'gone{RUN}@nl-e2e.test', 'Ada Lovelace', True)
check('a list deleted later creates and mails nobody', status == 200 and person(f'gone{RUN}@nl-e2e.test')['user'] is None and not mails(f'gone{RUN}@nl-e2e.test'), (status, body))
wp(swap % (key, key, LIST))

mail_server(False)
status, body = submit(visits[1], f'nomail{RUN}@nl-e2e.test', 'Ada Lovelace', True)
check('a confirmation email that cannot go out does not reach the visitor', status == 200 and json.loads(body)['status'] == 'sent', (status, body))
mail_server(True)

NOTICE = "require_once ABSPATH . 'wp-admin/includes/admin.php'; set_current_screen('%s'); ob_start(); do_action('admin_notices'); echo json_encode(['n' => ob_get_clean()]);"
check('nothing to announce when all is set', 'Newsletter Bridge' not in wp(NOTICE % 'plugins')['n'])
SENDER = "$GLOBALS['wpdb']->update('wp_acym_configuration', ['value' => '%s'], ['name' => 'from_email']); echo '{}';"
wp(SENDER % '')
check('the admin is told that AcyMailing has no sender', 'no sender address' in wp(NOTICE % 'plugins')['n'])
wp(SENDER % 'lab@nl-e2e.test')
MAIN = '/var/www/html/wp-content/plugins/yoolab-bridged-forms-for-yootheme-pro/yoolab-bridged-forms-for-yootheme-pro.php'
forms_version = re.search(r'Version: (\S+)', sh(f'cat {MAIN}')).group(1)
sh(f"sed -i 's/Version: {forms_version}/Version: 0.7.0/' {MAIN}")
check('the admin is told that Bridged Forms 0.7.0 is too old', 'Update Yoolab Bridged Forms to 0.7.1' in wp(NOTICE % 'plugins')['n'])
sh(f"sed -i 's/Version: 0.7.0/Version: {forms_version}/' {MAIN}")

subprocess.run(CLI + ['plugin', 'deactivate', 'acymailing'], capture_output=True, check=True)
check('the admin is told that AcyMailing is off, on two screens only', 'activate AcyMailing' in wp(NOTICE % 'dashboard')['n'] and 'Newsletter Bridge' not in wp(NOTICE % 'edit-post')['n'])
status, body = submit(visit, f'off{RUN}@nl-e2e.test', 'Ada Lovelace', True)
check('with AcyMailing switched off the form still works', status == 200 and json.loads(body)['status'] == 'sent', (status, body))
subprocess.run(CLI + ['plugin', 'activate', 'acymailing'], capture_output=True, check=True)
check('and nobody is subscribed', person(f'off{RUN}@nl-e2e.test')['user'] is None)

logged = log(STARTED).splitlines()
lines = [x for x in logged if '"newsletterbridge"' in x.replace(chr(92), '')]
check('the log has outcomes and no address', all(any(o in x for x in lines) for o in ('created', 'refused', 'confirmation_failed', 'list_missing', 'unavailable')) and not any('nl-e2e' in x for x in lines), lines[-3:])
check('no other log line has an address either', not any('nl-e2e' in x for x in logged), [x for x in logged if 'nl-e2e' in x][:3])
# A warning or an error of any code counts: the plugin may have called the other code wrongly. A deprecation or a notice
# counts when it is about this plugin; those of other code (only the sites on the newest PHP report them) are printed
# as notes by run.sh ("silent").
bad = [x for x in logged if 'listener_error' in x or re.search(r'PHP (Warning|Fatal|Parse)', x)
       or (re.search(r'PHP (Deprecated|Notice)', x) and re.search(r'newsletter-?bridge', x, re.I))]
check('no PHP warning, nothing from PHP about the plugin, no failed listener', not bad, bad[-3:])
for v in visits:
    print('page', v[1])
print('failed:', failed)
sys.exit(1 if failed else 0)
