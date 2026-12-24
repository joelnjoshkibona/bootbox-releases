#!/usr/bin/env python3
"""
The plugin picker keeps its word: every catalog entry is whole, and a product made with plugins (and given one more
later) has them in its own files only: composer.product.json, .env.example and product.json, never composer.json.
Catalog plugins only, so it needs no network.
"""
import json, os, re, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
problems = []


def check(ok, what):
    if not ok:
        problems.append(what)


catalog = json.load(open(os.path.join(HERE, 'plugins.json'), encoding='utf-8'))['plugins']
keys = [p['key'] for p in catalog]
check(len(keys) == len(set(keys)), 'plugins.json: a key is repeated')
for p in catalog:
    where = f"plugins.json {p.get('key')}"
    check(all(p.get(k) for k in ('key', 'part', 'package', 'version', 'about', 'words')), f'{where}: needs key, part, package, version, about and words')
    check(p.get('part') in ('api', 'phone'), f'{where}: part is api or phone')
    check(re.fullmatch(r'[a-z0-9][a-z0-9_.-]*/[a-z0-9][a-z0-9_.-]*', p.get('package', '')) is not None, f'{where}: package is vendor/package')
    check(re.fullmatch(r'\^\d+\.\d+', p.get('version', '')) is not None, f'{where}: version is ^MAJOR.MINOR')
    check(p.get('part') != 'phone' or bool(p.get('providers')), f'{where}: a phone plugin names its service provider')
    carried = json.load(open(os.path.join(ROOT, p.get('part', 'api'), 'composer.json'), encoding='utf-8')).get('require', {})
    check(p.get('package') not in carried, f'{where}: every {p.get("part")} app already carries it (move it to retired)')
retired = json.load(open(os.path.join(HERE, 'plugins.json'), encoding='utf-8')).get('retired', [])
check(not {r['key'] for r in retired} & set(keys), 'plugins.json: a retired plugin is still offered')

out = tempfile.mkdtemp(prefix='bootbox-plugins-')
to = os.path.join(out, 'example-field')
cmd = [sys.executable, os.path.join(HERE, 'new_product.py')]
made = subprocess.run(cmd + ['--name', 'Example Field', '--slug', 'example-field', '--to', to, '--accent', 'teal', '--app-id', 'com.example.field',
                             '--data-mode', 'connected', '--approvals', 'off', '--reports', 'on', '--announcements', 'on', '--phone-releases', 'on',
                             '--plugins', 's3,geo-location'], cwd=ROOT, capture_output=True, text=True, stdin=subprocess.DEVNULL)
check(made.returncode == 0, f'new_product.py --plugins failed: {made.stderr[-400:]}')
if made.returncode == 0:
    added = subprocess.run(cmd + ['--add-plugin', os.path.join(to, 'product.json'), 'camera', '--json'], cwd=ROOT, capture_output=True, text=True)
    check(added.returncode == 0 and json.loads(added.stdout or '{}').get('added', [{}])[0].get('package') == 'nativephp/mobile-camera', f'--add-plugin camera failed: {added.stderr[-400:]}')
    read = lambda *p: json.load(open(os.path.join(to, *p), encoding='utf-8'))
    api, phone = read('api', 'composer.product.json'), read('phone', 'composer.product.json')
    check(api['require'] == {'league/flysystem-aws-s3-v3': '^3.0'}, f"api/composer.product.json requires {api['require']}")
    check(phone['require'] == {'blutrixx/nativephp-geo-location': '^1.2', 'nativephp/mobile-camera': '^1.1'}, f"phone/composer.product.json requires {phone['require']}")
    check(phone['extra']['native-plugins'] == ['Blutrixx\\GeoLocation\\GeoLocationServiceProvider', 'Native\\Mobile\\Providers\\CameraServiceProvider'], f"phone's native-plugins are {phone['extra']['native-plugins']}")
    check(re.search(r'^MEDIA_DISK=s3$', open(os.path.join(to, 'api', '.env.example')).read(), re.M) is not None, 'api/.env.example: MEDIA_DISK=s3')
    check(re.search(r'^APP_LOCATION_TRAIL=true$', open(os.path.join(to, 'phone', '.env.example')).read(), re.M) is not None, 'phone/.env.example: APP_LOCATION_TRAIL=true')
    check([p['key'] for p in read('product.json').get('plugins', [])] == ['s3', 'geo-location', 'camera'], 'product.json records the three plugins')
    for app, own in (('api', api), ('phone', phone)):
        platform = read(app, 'composer.json')
        check(not set(own['require']) & set(platform['require']), f'{app}/composer.json requires a plugin: it belongs in composer.product.json')
        check(platform['extra']['merge-plugin']['include'] == ['composer.product.json'], f'{app}/composer.json merges composer.product.json')
    # the phone's deep link scheme: one word from the slug, in product.json and both apps' settings
    check(read('product.json').get('scheme') == 'examplefield', f"product.json scheme is {read('product.json').get('scheme')!r}")
    for app, key in (('phone', 'NATIVEPHP_DEEPLINK_SCHEME'), ('api', 'PHONE_SIGN_IN_SCHEME')):
        check(re.search(rf'^{key}=examplefield$', open(os.path.join(to, app, '.env.example')).read(), re.M) is not None, f'{app}/.env.example: {key}=examplefield')
    twice = subprocess.run(cmd + ['--add-plugin', os.path.join(to, 'product.json'), 'nativephp/mobile-browser'], cwd=ROOT, capture_output=True, text=True)
    check(twice.returncode != 0 and 'already in every phone app' in twice.stderr, '--add-plugin refuses a package every phone app carries')
    found = subprocess.run(cmd + ['--find-plugin', 'wake lock', '--plugin-part', 'phone', '--json'], cwd=ROOT, capture_output=True, text=True)
    check(found.returncode == 0 and [p['key'] for p in json.loads(found.stdout or '{}').get('catalog', [])] == ['screen'], '--find-plugin "wake lock" finds the catalog\'s screen plugin')
subprocess.run(['rm', '-rf', out])

if problems:
    sys.exit('The plugin picker:\n- ' + '\n- '.join(problems))
print(f'✓ The plugin picker: {len(catalog)} catalog plugins, each whole; a product gets them in its own files only')
