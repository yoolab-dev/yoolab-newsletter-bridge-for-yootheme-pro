"""Newsletter Bridge on a WordPress network of two sites. See README.md here for the lab it needs.

    LAB=nbtmp python3 -I tests/e2e/e2e_wp_multisite.py [path of the Bridged Forms repository]

Use a throwaway network: it ends by DELETING this plugin from it, to check what the uninstall leaves.
"""
import html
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
LAB = os.environ['LAB']  # no default: never the shared lab by accident
WEB, ROOT = LAB + '-web-1', 'http://127.0.0.1:8092'
SITES = {'main': ROOT + '/', 'two': ROOT + '/two/'}
PLUGIN = 'yoolab-newsletter-bridge-for-yootheme-pro'
RUN = STARTED = str(int(time.time()))
failed = 0


def check(name, ok, detail=''):
    global failed
    failed += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else f'  {str(detail)[:600]}'), flush=True)


def cli(site, *args, **kw):
    cmd = ['docker', 'compose', '-p', LAB, '-f', FORMS + '/dev/wordpress/compose.yml', 'run', '--rm', '-T', 'cli', 'wp', '--user=admin', '--url=' + SITES[site]]
    r = subprocess.run(cmd + list(args), capture_output=True, text=True, check=False, **kw)
    if r.returncode:
        sys.exit(r.stdout + r.stderr[-2000:])
    return r.stdout


def wp(site, code):
    out = cli(site, 'eval-file', '-', input='<?php ' + code)
    return json.loads(out[out.index('{"'):])


def person(site, email):
    return wp(site, "global $wpdb; $u = $wpdb->get_row($wpdb->prepare(\"SELECT id, confirmed FROM {$wpdb->prefix}acym_user WHERE email=%s\", '" + email + "'), ARRAY_A);"
              "echo json_encode(['user' => $u, 'lists' => $u ? $wpdb->get_col(\"SELECT list_id FROM {$wpdb->prefix}acym_user_has_list WHERE status=1 AND user_id=\" . (int) $u['id']) : []]);")


def stored(site):
    return wp(site, "echo json_encode(['forms' => get_option('newsletterbridge_forms', null), 'timers' => (int) $GLOBALS['wpdb']->get_var(\"SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%newsletterbridge%'\")]);")


subprocess.run(['docker', 'exec', WEB, 'sh', '-c', 'printf "#!/bin/sh\\ncat >> /tmp/php-mail.txt\\n" > /usr/local/bin/mail-sink; chmod 755 /usr/local/bin/mail-sink;'
                'echo "sendmail_path=/usr/local/bin/mail-sink" > /usr/local/etc/php/conf.d/zz-mail-sink.ini; touch /tmp/php-mail.txt; chmod 666 /tmp/php-mail.txt; apachectl graceful 2>/dev/null'], check=True)
# AcyMailing creates the tables of every site only when Network Admin activates it; WP-CLI has to say it is that screen.
wp('main', "require_once ABSPATH . 'wp-admin/includes/plugin.php'; deactivate_plugins('acymailing/index.php', false, true); define('WP_NETWORK_ADMIN', true);"
           "$r = activate_plugin('acymailing/index.php', '', true); echo json_encode(['ok' => $r === null]);")

visits = {}
for site in SITES:
    data = wp(site, r"""
use Bfforms\Builder\Canvas; use Bfforms\Builder\FormWriters; use Bfforms\WordPress\Definitions\WpDefinitionStore; use YOOtheme\Builder; use function YOOtheme\app;
global $wpdb; $p = $wpdb->prefix; $name = '""" + f'NL {site} {RUN}' + r"""';
foreach (['from_name' => 'Lab', 'from_email' => 'lab@nl-e2e.test', 'replyto_name' => 'Lab', 'replyto_email' => 'lab@nl-e2e.test'] as $k => $v) { $wpdb->replace("{$p}acym_configuration", ['name' => $k, 'value' => $v]); }
// Two fresh sites would give their lists the same id, and a mix-up would not show.
if (get_current_blog_id() > 1) { $wpdb->insert("{$p}acym_list", ['name' => 'x', 'active' => 1, 'visible' => 1, 'cms_user_id' => 1, 'access' => '', 'description' => '', 'type' => 'standard']); $wpdb->delete("{$p}acym_list", ['id' => $wpdb->insert_id]); }
$wpdb->insert("{$p}acym_list", ['name' => $name, 'active' => 1, 'visible' => 1, 'cms_user_id' => 1, 'access' => '', 'description' => '', 'type' => 'standard']);
$list = $wpdb->insert_id;
$field = fn($kind, $props) => (object) ['type' => Canvas::INPUT, 'props' => (object) (['field_kind' => $kind] + $props)];
$w = current(app(FormWriters::class)->active());
$id = app(WpDefinitionStore::class)->create($name, $w->provider());
$layout = json_decode((string) app(Bfforms\Builder\DefinitionStore::class)->layout((string) $id));
Canvas::find($layout)->children = [Canvas::row($field('email', ['label' => 'Your email', 'field_required' => true])), Canvas::row($field('consent', ['label' => 'Send me the newsletter', 'newsletter_list' => "acymailing:$list"]))];
$node = app(Builder::class)->withParams(['context' => 'save'])->load(json_encode($layout));
wp_update_post(['ID' => $id, 'post_content' => wp_slash('<!-- ' . json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->')]);
$page = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => $name, 'post_content' => wp_slash('<!-- ' . json_encode(['type' => 'layout', 'children' => [['type' => 'section', 'props' => new stdClass(), 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [['type' => Canvas::REF, 'props' => ['definition' => (string) $id]]]]]]]]]]) . ' -->')]);
$type = json_decode(json_encode(app(Builder::class)->getType(Canvas::INPUT)), true);
echo json_encode(['list' => (string) $list, 'options' => array_keys($type['fields']['newsletter_list']['options']), 'page' => get_permalink($page)]);
""")
    visits[site] = data
    others = [o for o in data['options'] if f'{RUN}' in o]
    check(f'{site}: the editor offers the lists of this site only', others == [f"NL {site} {RUN} (#{data['list']})"], data['options'])

time.sleep(1)
for site, other in (('main', 'two'), ('two', 'main')):
    page = urllib.request.urlopen(visits[site]['page'], timeout=30).read().decode()
    m = re.search(r'<form[^>]*action="([^"]*bfforms[^"]*)".*?</form>', page, re.S)
    email, values = f'{site}{RUN}@nl-e2e.test', []
    for tag in re.findall(r'<input[^>]*>', m.group(0)):
        n, v = re.search(r'\bname="([^"]*)"', tag), re.search(r'\bvalue="([^"]*)"', tag)
        if n:
            v = html.unescape(v.group(1)) if v else ''
            values.append((html.unescape(n.group(1)), v or '1' if 'type="checkbox"' in tag else email if 'type="email"' in tag else v))
    time.sleep(4)
    request = urllib.request.Request(html.unescape(m.group(1)), urllib.parse.urlencode(values).encode(), {'Accept': 'application/json', 'Referer': visits[site]['page']})
    try:
        r = urllib.request.urlopen(request, timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    here, there = person(site, email), person(other, email)
    check(f'{site}: the visitor joins the list of this site, and nothing on the other', r.status == 200 and here['user'] and here['lists'] == [visits[site]['list']] and there['user'] is None, (r.status, here, there))
    mails = subprocess.run(['docker', 'exec', WEB, 'grep', '-c', '^To: .*' + email, '/tmp/php-mail.txt'], capture_output=True, text=True, check=False).stdout.strip()
    check(f'{site}: one confirmation email', mails == '1', mails)

kept = {s: stored(s) for s in SITES}
check('each site keeps its own settings', all(kept[s]['forms'] and visits[s]['list'] in json.dumps(kept[s]['forms']) for s in SITES) and kept['main']['forms'] != kept['two']['forms'], kept)

log = subprocess.run(['docker', 'logs', '--since', STARTED, WEB], capture_output=True, text=True, check=False)
bad = [x for x in (log.stdout + log.stderr).splitlines() if re.search(r'PHP (Warning|Fatal|Deprecated|Notice)|listener_error|database error', x)]
check('no PHP warning, database error or failed listener', not bad, bad[-3:])

cli('main', 'plugin', 'deactivate', PLUGIN, '--network')
cli('main', 'plugin', 'uninstall', PLUGIN)
left = {s: stored(s) for s in SITES}
check('deleting the plugin removes its data from both sites', all(v == {'forms': None, 'timers': 0} for v in left.values()), left)
check('and keeps the subscribers', all(person(s, f'{s}{RUN}@nl-e2e.test')['user'] for s in SITES))
print('failed:', failed)
sys.exit(1 if failed else 0)
