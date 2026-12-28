"""Newsletter Bridge on the static copy of a WordPress site. See README.md here for the lab it needs.

    LAB=nbtmp python3 -I tests/e2e/e2e_wp_static.py <exporter repository> [Bridged Forms repository]

Exports the site with Bifrost, serves it with `wrangler dev` and signs visitors up: while WordPress
answers (forwarded), while it is stopped (queued) and when it is back (replayed). Nothing is deployed.
It stops and starts the lab's web container. Use a throwaway site: it installs the exporter's connector,
publishes pages and leaves them there.
"""
import html
import http.client
import json
import os
import re
import shutil
import signal
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
EXPORTER = os.path.abspath(sys.argv[1])
FORMS = os.path.abspath(sys.argv[2]) if sys.argv[2:] else os.path.join(HERE, '../../../forms')
LAB = os.environ['LAB']  # no default: never the shared lab by accident
CLI = ['docker', 'compose', '-p', LAB, '-f', FORMS + '/dev/wordpress/compose.yml', 'run', '--rm', '-T', 'cli', 'wp', '--user=admin']
WEB, ORIGIN, PORT = LAB + '-web-1', 'http://127.0.0.1:8092', 8336
SITE = f'http://127.0.0.1:{PORT}'
CPUS = ['taskset', '-c', '0-7']
RUN = STARTED = str(int(time.time()))
# Next to Bridged Forms' own modules, so YOOtheme loads it. The add-on is that repository's test helper.
PROBE = '/var/www/html/wp-content/plugins/yoolab-bridged-forms-for-yootheme-pro/modules/event-probe'
failed = 0
os.umask(0o077)
for s in (signal.SIGINT, signal.SIGTERM):
    signal.signal(s, signal.default_int_handler)  # always clean up below


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:700]}'), flush=True)


def cli(*args, **kw):
    r = subprocess.run(CLI + list(args), capture_output=True, text=True, check=False, **kw)
    if r.returncode:
        sys.exit(r.stdout + r.stderr)
    return r.stdout


def wp(code):
    out = cli('eval-file', '-', input='<?php ' + code)
    return json.loads(out[out.index('{'):])


def sh(cmd, **kw):
    return subprocess.run(['docker', 'exec', '-i', WEB, 'sh', '-c', cmd], capture_output=True, text=True, check=True, **kw).stdout


def person(email):
    return wp("global $wpdb; $u = $wpdb->get_row($wpdb->prepare(\"SELECT id, name, confirmed FROM {$wpdb->prefix}acym_user WHERE email=%s\", '" + email + "'), ARRAY_A);"
              "echo json_encode(['user' => $u, 'lists' => $u ? $wpdb->get_results(\"SELECT list_id, status FROM {$wpdb->prefix}acym_user_has_list WHERE user_id=\" . (int) $u['id'], ARRAY_A) : []]);")


def subscribed(email):
    p = person(email)
    return bool(p['user']) and p['user']['name'] == 'Ada Lovelace' and p['user']['confirmed'] == '0' and p['lists'] == [{'list_id': LIST, 'status': '1'}]


def mails(email):
    return len(re.findall(r'^To: .*' + re.escape(email), sh('cat /tmp/php-mail.txt 2>/dev/null || true'), re.M))


def heard(email):
    """What an add-on is told about this visitor: one replay flag per event."""
    lines = sh(f'cat {PROBE}/events.jsonl 2>/dev/null || true').splitlines()
    return [e['replay'] for e in map(json.loads, lines) if e['event'] == 'submitted' and email in e['values'].values()]


def up(url, seconds=40):
    end = time.time() + seconds
    while time.time() < end:
        try:
            return urllib.request.urlopen(url, timeout=5).status == 200
        except (OSError, http.client.HTTPException):
            time.sleep(0.5)
    return False


sh('printf "#!/bin/sh\\ncat >> /tmp/php-mail.txt\\n" > /usr/local/bin/mail-sink; chmod 755 /usr/local/bin/mail-sink;'
   'echo "sendmail_path=/usr/local/bin/mail-sink" > /usr/local/etc/php/conf.d/zz-mail-sink.ini; touch /tmp/php-mail.txt;'
   'chmod 666 /tmp/php-mail.txt; apachectl graceful 2>/dev/null')
sh('mkdir -p ' + PROBE + ' && chown www-data ' + PROBE)
subprocess.run(['docker', 'cp', '-q', FORMS + '/tests/e2e/event-probe/bootstrap.php', f'{WEB}:{PROBE}/bootstrap.php'], check=True)
subprocess.run(['docker', 'cp', '-q', EXPORTER + '/connectors/wordpress/static-export-connector', WEB + ':/var/www/html/wp-content/plugins/'], check=True)
cli('plugin', 'activate', 'static-export-connector')
wp("foreach (['from_name' => 'Lab', 'from_email' => 'lab@nl-e2e.test', 'replyto_name' => 'Lab', 'replyto_email' => 'lab@nl-e2e.test'] as $k => $v) { $GLOBALS['wpdb']->replace($GLOBALS['wpdb']->prefix . 'acym_configuration', ['name' => $k, 'value' => $v]); } echo '{}';")

data = wp(r"""
use Bfforms\Builder\Canvas; use Bfforms\Builder\FormWriters; use Bfforms\WordPress\Definitions\WpDefinitionStore; use YOOtheme\Builder; use function YOOtheme\app;
global $wpdb; $run = '""" + RUN + r"""';
$list = (string) $wpdb->get_var("SELECT id FROM {$wpdb->prefix}acym_list WHERE type='standard' ORDER BY id LIMIT 1");
$field = fn($kind, $p) => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $p)];
$forms = [];
foreach (app(FormWriters::class)->active() as $w) {
    $id = app(WpDefinitionStore::class)->create("NL static {$w->label()} {$run}", $w->provider());
    $layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id));
    Canvas::find($layout)->children = [
        Canvas::row($field('text', ['label' => 'Your name', 'newsletter_name' => true])),
        Canvas::row($field('email', ['label' => 'Your email', 'field_required' => true])),
        Canvas::row($field('consent', ['label' => 'I accept the terms', 'field_required' => true])),
        Canvas::row($field('consent', ['label' => 'Send me the newsletter', 'newsletter_list' => "acymailing:$list"])),
    ];
    $node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
    wp_update_post(['ID' => $id, 'post_content' => wp_slash('<!-- ' . json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->')]);
    $slug = "nl-static-{$w->provider()}-{$run}";
    wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug, 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]);
    $forms[$w->provider()] = $slug;
}
echo json_encode(['list' => $list, 'forms' => $forms]);
""")
LIST = data['list']


def fields(form, email, newsletter=True, terms=True):
    values, boxes = [], []
    for tag in re.findall(r'<(?:input|textarea)[^>]*>', form):
        n, v = re.search(r'\bname="([^"]*)"', tag), re.search(r'\bvalue="([^"]*)"', tag)
        if not n:
            continue
        n, v = html.unescape(n.group(1)), html.unescape(v.group(1)) if v else ''
        if 'type="checkbox"' in tag:
            boxes.append((n, v or '1'))
        else:
            values.append((n, (email if 'type="email"' in tag else 'Ada Lovelace') if n.startswith('f[') else v))
    return values + boxes[:1] * terms + boxes[1:] * newsletter


def post(provider, *args, **kw):
    # As a browser does: the Worker looks the form up on the page the visitor came from.
    referer, values = f"{SITE}/{data['forms'][provider]}/", fields(*args, **kw)
    request = urllib.request.Request(SITE + '/_forms/bfforms', urllib.parse.urlencode(values).encode(),
                                     {'Referer': referer, 'Origin': SITE, 'Accept': 'application/json'})
    try:
        r = urllib.request.urlopen(request, timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.read().decode('utf8', 'replace')


tmp = tempfile.mkdtemp(prefix='nl-static.')
out = os.path.join(tmp, 'out')
worker = None
try:
    subprocess.run([*CPUS, 'go', 'build', '-o', tmp + '/exporter', './cmd/exporter'], cwd=EXPORTER + '/engine', check=True)
    token, forward = (cli('static-export', c, 'generate').strip().splitlines()[-1] for c in ('token', 'forward-secret'))
    r = subprocess.run([*CPUS, tmp + '/exporter', 'export', '--origin', ORIGIN, '--public-url', SITE, '--out', out,
                        '--worker-dir', EXPORTER + '/worker', '--pagefind-bin', 'none'],
                       env={**os.environ, 'EXPORTER_TOKEN': token}, capture_output=True, text=True, check=False)
    check('the export passes its gates', r.returncode == 0, r.stdout[-500:] + r.stderr[-500:])
    files = [os.path.join(d, f) for d, _, names in os.walk(out + '/site') for f in names]
    check('the static site names no list and holds no secret', not any(s in open(f, 'rb').read() for f in files for s in (b'acymailing:', b'newsletter_list', token.encode(), forward.encode())))
    pages = {}
    for provider, slug in data['forms'].items():
        path = next(p for p in (f'{out}/site/{slug}/index.html', f'{out}/site/{slug}.html') if os.path.exists(p))
        m = re.search(r'<form[^>]*data-bfforms-canvas.*?</form>', open(path, encoding='utf8').read(), re.S)
        check(f'{provider}: the form posts to the Worker', bool(m) and 'action="/_forms/bfforms"' in m.group(0), path)
        pages[provider] = m.group(0)

    with open(out + '/.dev.vars', 'w', encoding='utf8') as f:
        f.write(f'ORIGIN_URL="{ORIGIN}"\nFORWARD_SECRET="{forward}"\n')
    log = open(tmp + '/worker.log', 'w+', encoding='utf8')
    worker = subprocess.Popen([*CPUS, EXPORTER + '/worker/node_modules/.bin/wrangler', 'dev', '--config', 'wrangler.jsonc', '--ip', '127.0.0.1',
                               '--port', str(PORT), '--inspector-port', '0', '--local', '--persist-to', '.wrangler/state', '--test-scheduled'],
                              cwd=out, env={**os.environ, 'WRANGLER_SEND_METRICS': 'false', 'CI': '1'}, stdout=log, stderr=log, start_new_session=True)
    check('the static site is served', up(SITE + '/'), open(tmp + '/worker.log', encoding='utf8').read()[-600:])
    time.sleep(4)

    # --- WordPress answers ----------------------------------------------------------------------
    for provider, form in pages.items():
        live, plain, refused = (f'{x}.{provider}{RUN}@nl-e2e.test' for x in ('live', 'plain', 'refused'))
        status, body = post(provider, form, live)
        check(f'{provider}: ticking the box on the static page subscribes, once', status == 200 and subscribed(live) and mails(live) == 1 and heard(live) == [False], (status, body, person(live), mails(live), heard(live)))
        status, body = post(provider, form, plain, newsletter=False)
        check(f'{provider}: leaving it empty subscribes nobody', status == 200 and person(plain)['user'] is None and heard(plain) == [False], (status, body, heard(plain)))
        status, body = post(provider, form, refused, terms=False)
        check(f'{provider}: a refused form subscribes nobody', status == 422 and person(refused)['user'] is None and heard(refused) == [], (status, body, heard(refused)))

    # --- WordPress is stopped, then back --------------------------------------------------------
    late, quiet = ({p: f'{x}.{p}{RUN}@nl-e2e.test' for p in pages} for x in ('late', 'quiet'))
    subprocess.run(['docker', 'stop', '-t', '3', WEB], capture_output=True, check=True)
    try:
        for provider, form in pages.items():
            answers = post(provider, form, late[provider]), post(provider, form, quiet[provider], newsletter=False)
            check(f'{provider}: the form is accepted while WordPress is down', [a[0] for a in answers] == [200, 200], answers)
    finally:
        subprocess.run(['docker', 'start', WEB], capture_output=True, check=True)
    check('WordPress is back, and nobody was subscribed meanwhile', up(ORIGIN + '/') and not any(person(e)['user'] for e in late.values()))
    cron = SITE + '/__scheduled?cron=*/5+*+*+*+*'
    for _ in range(2):
        urllib.request.urlopen(cron, timeout=60).read()
    for provider in pages:
        e = late[provider]
        check(f'{provider}: the queued sign-up is delivered, once', subscribed(e) and mails(e) == 1 and heard(e) == [True], (person(e), mails(e), heard(e)))
        check(f'{provider}: and the queued form without the box subscribes nobody', person(quiet[provider])['user'] is None and heard(quiet[provider]) == [True], heard(quiet[provider]))

    text = open(tmp + '/worker.log', encoding='utf8').read()
    check('the Worker log holds no secret and no address', not any(s in text for s in (forward, token, 'nl-e2e')))
    log = subprocess.run(['docker', 'logs', '--since', STARTED, WEB], capture_output=True, text=True, check=False)
    lines = (log.stdout + log.stderr).splitlines()
    bad = [x for x in lines if re.search(r'PHP (Warning|Fatal|Deprecated|Notice)|listener_error', x)]
    check('no PHP warning or failed listener, and no address in the log', not bad and not any('nl-e2e' in x for x in lines), bad[-3:])
except KeyboardInterrupt:
    pass
finally:
    if worker:
        os.killpg(worker.pid, signal.SIGTERM)
        worker.wait(15)
    shutil.rmtree(tmp)
    sh('rm -rf ' + PROBE)

print('failed:', failed)
sys.exit(1 if failed else 0)
