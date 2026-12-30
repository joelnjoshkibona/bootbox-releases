#!/usr/bin/env python3
"""Start a product from Bootbox.

    python3 tools/new-product/new_product.py --name "Example Tasks" --slug example-tasks --to ../example-tasks \
        [--accent blue|#166445] [--approvals on] [--reports on] [--announcements on] [--phone-releases on] [--app-id com.example.tasks]
        [--calendar off] [--dashboard off] [--invitations off] [--api-keys off] [--offline off] [--view-as off] [--wards on]

    python3 tools/new-product/new_product.py --parts phone --api-url https://api.example.com/api --name "Example Field" ...

a product picks its parts, any set of api (the server), web (the web app) and phone (the phone app); --parts
api,web,phone is the default (--shape full), --shape phone is --parts phone. One part sits at the repository root; two or
more keep Bootbox's folders (api/, web/, phone/), each a project of its own with no code shared between them. Without the api, the
apps are for another server (--api-url): an adapter stub in src/backend/, no API modules to choose, the
phone's data connected or on the phone.

Run with no arguments to be asked each question. It copies the files Git tracks (no vendor, node_modules or local
databases), names the product everywhere Bootbox named itself (the app name, storage keys, package names, the brand
strings in English and Swahili), sets the optional modules in the api's .env.example, the default accent, and writes
product.json with what was chosen and kit.json with the Bootbox commit it started from. Bootbox's own guide is kept,
unrenamed, as the platform guide in docs/bootbox/ (README, guide/), and the product gets its own README.md and CLAUDE.md
(templates/). Each run prints what to do next.

    --take product.json   the patch of Bootbox's changes since the product's bootbox_commit, at its paths and in its words
    --migrate product.json   Bootbox's changes since the product's bootbox_commit merged into the product's working tree,
                          across moved folders (mobile/ to phone/, packages/shared into each app): see migrate()

Plugins (plugins.json, the catalog; any package on Packagist by name):
    --plugins s3,camera                   with a new product: added as it is made
    --add-plugin product.json camera      to a product already made
    --find-plugin "wake lock"             the catalog, then Packagist (--plugin-part api|phone to narrow it)
    --json                                with --add-plugin or --find-plugin: the answer as JSON, for a generator's own screens
A plugin goes into its app's composer.product.json (a phone plugin's service provider under extra.native-plugins), its
settings into .env.example, and its key into product.json; composer.json stays the platform's, so Bootbox's later changes
to it apply.
"""
import argparse, datetime, json, os, re, shutil, subprocess, sys, tempfile, types, urllib.parse, urllib.request

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.abspath(os.path.join(HERE, '..', '..'))
# The six accent presets, exactly the API's (OrganizationSettings::ACCENTS); any #rrggbb is taken too.
ACCENTS = ['teal', 'blue', 'violet', 'rose', 'amber', 'slate']


def valid_accent(v):
    return v in ACCENTS or re.fullmatch(r'#[0-9a-fA-F]{6}', v or '') is not None
ASKED = ['approvals', 'reports', 'announcements', 'phone_releases']
# Core features a product may leave out, not asked: each takes its default unless a flag says (--view-as off, --wards on).
FEATURES = ['calendar', 'dashboard', 'invitations', 'api_keys', 'offline', 'view_as', 'wards']
FEATURES_OFF = ['wards']  # one country's wards: off unless --wards on
SWITCHES = ASKED + FEATURES
TEXT = ('.php', '.json', '.ts', '.vue', '.js', '.mjs', '.md', '.html', '.xml', '.yml', '.yaml', '.css', '.example', '.txt', '.sh', '.py')


def ask(prompt, default=None, check=None):
    while True:
        value = input(f"{prompt}{f' [{default}]' if default else ''}: ").strip() or (default or '')
        if value and (check is None or check(value)):
            return value
        print('  please try again')


# the platform's terms a product may rename: one, many and with its article (src/product/words, lang/product)
TERMS = {'organization': ('organization', 'organizations', 'anOrganization'), 'location': ('location', 'locations', 'aLocation')}


CATALOG = os.path.join(HERE, 'plugins.json')
PACKAGIST = 'https://packagist.org'
PACKAGIST_REPO = 'https://repo.packagist.org'


def catalog():
    """The plugins Bootbox knows: key, part (api or phone), package, version, about, words (to find it by), providers, env."""
    return json.load(open(CATALOG, encoding='utf-8'))['plugins']


def packagist(url):
    """A Packagist answer (its public index: the package names and search words only)."""
    request = urllib.request.Request(url, headers={'User-Agent': 'bootbox-new-product', 'Accept': 'application/json'})
    with urllib.request.urlopen(request, timeout=20) as answer:
        return json.load(answer)


def find_plugins(words, part=None):
    """The catalog's plugins that match every word, then Packagist's packages (a phone search looks for NativePHP plugins)."""
    terms = words.lower().split()
    listed = [dict(p, source='catalog') for p in catalog()
              if (part is None or p['part'] == part) and all(t in ' '.join((p['key'], p['package'], p['about'], p.get('words', ''))).lower() for t in terms)]
    known = {p['package'] for p in catalog()}
    found, error = [], None
    for part_, type_ in (('phone', 'nativephp-plugin'), ('api', None)):
        if part not in (None, part_):
            continue
        query = urllib.parse.urlencode({'q': words, 'per_page': 15, **({'type': type_} if type_ else {})})
        try:
            results = packagist(f'{PACKAGIST}/search.json?{query}').get('results', [])
        except (OSError, ValueError) as e:
            error = f'Packagist could not be searched ({e}); the catalog still answers'
            continue
        for r in results:
            if r['name'] in known or any(x['package'] == r['name'] for x in found) or r.get('abandoned'):
                continue
            found.append({'package': r['name'], 'part': part_, 'about': r.get('description') or '', 'downloads': r.get('downloads', 0), 'url': r.get('url'), 'source': 'packagist'})
    return {'catalog': listed, 'packagist': found, **({'error': error} if error else {})}


def resolve_plugin(spec, part=None):
    """A catalog key, or a package by name (vendor/package) read from Packagist: its part, a version and its providers."""
    for p in catalog():
        if spec in (p['key'], p['package']):
            return dict(p)
    if '/' not in spec:
        sys.exit(f'{spec} is neither a plugin in tools/new-product/plugins.json nor a package (vendor/package): --find-plugin "{spec}" looks for one')
    try:
        versions = packagist(f'{PACKAGIST_REPO}/p2/{spec}.json')['packages'][spec]
    except (OSError, ValueError, KeyError) as e:
        sys.exit(f'{spec} could not be read from Packagist ({e})')
    stable = [v for v in versions if re.fullmatch(r'v?\d+\.\d+(\.\d+)*', v['version'])]
    if not stable:
        sys.exit(f'{spec} has no stable version on Packagist')
    latest = stable[0]  # newest first
    major, minor = re.match(r'v?(\d+)\.(\d+)', latest['version']).groups()
    native = latest.get('type') == 'nativephp-plugin'
    if native and part == 'api':
        sys.exit(f'{spec} is a NativePHP plugin: it belongs to the phone app')
    plugin = {'key': spec, 'part': 'phone' if native else (part or 'api'), 'package': spec, 'version': f'^{major}.{minor}', 'about': latest.get('description') or ''}
    providers = ((latest.get('extra') or {}).get('laravel') or {}).get('providers') or []
    if native and providers:
        plugin['providers'] = providers
    return plugin


def add_plugins(root, product, specs, part=None):
    """
    Each plugin into its app's composer.product.json (a phone plugin's providers under extra.native-plugins), its settings
    into that app's .env.example, and its key into product.json. Answers what was added.
    """
    parts = parts_of(product)
    added = []
    for spec in specs:
        plugin = resolve_plugin(spec, part)
        if plugin['part'] not in parts:
            sys.exit(f"{plugin['package']} is for the {plugin['part']} app, and {product['name']} has no {plugin['part']} app")
        folder = root if len(parts) == 1 else os.path.join(root, PART_DIR[plugin['part']])
        # a package every app already carries: the product's own copy of the platform's composer.json, else Bootbox's
        # beside this tool; with neither (the tool kept apart from both) the check is left to composer
        platform = next((p for p in (os.path.join(folder, 'composer.json'), os.path.join(ROOT, PART_DIR[plugin['part']], 'composer.json')) if os.path.isfile(p)), None)
        if platform is None:
            print(f"(No {plugin['part']} composer.json found: not checked whether every {plugin['part']} app already carries {plugin['package']}.)", file=sys.stderr)
        elif plugin['package'] in json.load(open(platform, encoding='utf-8')).get('require', {}):
            sys.exit(f"{plugin['package']} is already in every {plugin['part']} app (the platform's composer.json): nothing to add")
        file = os.path.join(folder, 'composer.product.json')
        own = json.load(open(file, encoding='utf-8')) if os.path.exists(file) else json.load(open(os.path.join(ROOT, PART_DIR[plugin['part']], 'composer.product.json'), encoding='utf-8'))
        own.setdefault('require', {})[plugin['package']] = plugin['version']
        if plugin.get('providers'):
            listed = own.setdefault('extra', {}).setdefault('native-plugins', [])
            listed += [p for p in plugin['providers'] if p not in listed]
        open(file, 'w', encoding='utf-8').write(json.dumps(own, indent=4, ensure_ascii=False) + '\n')
        env_file = os.path.join(folder, '.env.example')
        if plugin.get('env') and os.path.exists(env_file):
            text = open(env_file, encoding='utf-8').read()
            for key, value in plugin['env'].items():
                line = f'{key}={value}'
                text, n = re.subn(rf'^{re.escape(key)}=.*$', lambda _: line, text, flags=re.M)
                if not n:
                    text = text.rstrip('\n') + f'\n{line}\n'
            open(env_file, 'w', encoding='utf-8').write(text)
        entry = {'key': plugin['key'], 'part': plugin['part'], 'package': plugin['package'], 'version': plugin['version']}
        product['plugins'] = [p for p in product.get('plugins', []) if p['package'] != plugin['package']] + [entry]
        added.append({**entry, 'providers': plugin.get('providers', []), 'env': plugin.get('env', {}),
                      'file': os.path.relpath(file, root), 'next': f"{'' if len(parts) == 1 else 'cd ' + PART_DIR[plugin['part']] + ' && '}composer update {plugin['package']}"})
    json.dump(product, open(os.path.join(root, 'product.json'), 'w'), indent=2)
    return added


def say_added(added, as_json):
    if as_json:
        print(json.dumps({'added': added}, indent=2))
        return
    for a in added:
        print(f"Added {a['package']} {a['version']} to {a['file']}" + (f" (switched on: {', '.join(a['providers'])})" if a['providers'] else '')
              + (f"; set in .env.example: {', '.join(f'{k}={v}' for k, v in a['env'].items())}" if a['env'] else ''))
    for a in added:
        print(f"Next: {a['next']}")


def parse_term(value):
    """'Depot, Depots, a depot' as the term's three forms, or None."""
    forms = [f.strip() for f in value.split(',')]
    return forms if len(forms) == 3 and all(forms) else None


MODES = ('connected', 'phone', 'sync')
PARTS = ('api', 'web', 'phone')
# each part's folder in Bootbox (and in a product with two or more parts)
PART_DIR = {'api': 'api', 'web': 'web', 'phone': 'phone'}
# the named sets (the first version of product parts): full, and a phone app for another server
SHAPES = {'full': PARTS, 'phone': ('phone',)}
# without the api, a phone app's data is on its server (connected) or on the phone; sync needs a Bootbox API's /sync/*
PHONE_MODES = ('connected', 'phone')
# The end-to-end files the phone app keeps without a Bootbox API (the others start api/ through web/); the web app's
# no-server start test is in tests/shell/, apart from its API suite (tests/e2e/)
PHONE_E2E = ('shell.spec.ts', 'playwright.phone.config.ts', 'start-phone.mjs')
# and what it leaves out besides: the emulator runs build against a local Bootbox API
NO_API_SKIP = ('phone/scripts/emulator-build.sh', 'phone/scripts/emulator-tests.py')
# a part's own README, when the part is the product's only part (the product's README is its own)
PART_README = {'api': 'docs/bootbox/api.md', 'web': 'docs/bootbox/web-app.md', 'phone': 'docs/bootbox/phone-app.md'}


def parts_of(product):
    """A product's parts from its product.json: "parts", or the shape it was made with (the first version of product parts)."""
    if product.get('parts'):
        return tuple(p for p in PARTS if p in product['parts'])
    return SHAPES[product.get('shape') or 'full']


def place(rel, parts):
    """Where a Bootbox file goes in a product with these parts, or None when it has no place there."""
    single = len(parts) == 1
    api = 'api' in parts
    apps = 'web' in parts or 'phone' in parts
    if rel.startswith('tools/new-product/'):
        return None
    for part, folder in PART_DIR.items():
        if not rel.startswith(folder + '/'):
            continue
        if part not in parts:
            return None
        if not api and (rel in NO_API_SKIP or rel.startswith('web/tests/e2e/')
                        or (rel.startswith('phone/ui/tests/e2e/') and os.path.basename(rel) not in PHONE_E2E)):
            return None
        if single:
            return PART_README[part] if rel == f'{folder}/README.md' else rel[len(folder) + 1:]
        return rel
    # Bootbox's own guide and README are the product's platform guide, under docs/bootbox/ (a phone app alone: its page)
    if rel.startswith('docs/guide/'):
        if parts == ('phone',):
            return 'docs/bootbox/guide/10-phone-app.md' if rel == 'docs/guide/10-phone-app.md' else None
        return 'docs/bootbox/' + rel[len('docs/'):]
    if rel == 'README.md':
        return None if parts == ('phone',) else 'docs/bootbox/README.md'
    if rel == 'CLAUDE.md':
        return None
    # Bootbox's license and releases are Bootbox's: the product keeps them beside Bootbox's guide and chooses its own
    # license; NOTICE stays at the root (the Apache License asks a work made from Bootbox to carry it)
    if rel in ('LICENSE', 'CHANGELOG.md'):
        return 'docs/bootbox/' + rel
    if rel == 'NOTICE':
        return rel
    if rel.startswith('tools/release/'):
        return None
    # start.sh runs whichever parts the product has on this machine (it finds them itself): every product has it
    if rel == 'start.sh':
        return rel
    # the checks run on this machine, never on a hosted CI service: each part carries its jobs (its ci.yml) and its own
    # copy of the runner (scripts/ci.py), so it comes with the part. The root's jobs (ci.yml) need more than one part: all
    # three keep them all, the api and the web keep the end-to-end job (laid_out). The root's runner (tools/ci/run.py)
    # runs them and every part's, wherever there is more than one part.
    if rel == 'ci.yml':
        return rel if parts == PARTS or parts == ('api', 'web') else None
    if rel == 'tools/ci/run.py':
        return None if single else rel
    # the guide check comes with every product: with all three parts the root's ci.yml runs it; with fewer, its own job
    # (tools/guide/ci.yml) becomes docs/ci.yml, which the runner reads as it reads a part's (never tools/ci.yml: the root's
    # runner, in tools/ci/, would take tools/ for its home)
    if rel == 'tools/guide/ci.yml':
        return None if parts == PARTS else 'docs/ci.yml'
    if rel == 'tools/guide/check.sh':
        return rel
    if rel == 'tools/guide/paths.py':  # it reads Bootbox's guide; a product's docs/guide/ is its own build guide
        return None
    # the help builder (a module's Help/ articles into the api's help.json) comes with every product that has the api;
    # its own test stays in Bootbox
    if rel == 'tools/help/build.js':
        return rel if api else None
    # the help articles that serve no single module go where the api is, which serves them: a module's own may name them
    if rel.startswith('docs/help/') and single:
        return rel if api else None
    if rel.startswith('tools/') and parts != PARTS:  # Bootbox's other checks (example, help, ci.yml) run on all three parts
        # the convention tests' lists (no product names, one glossary) stay with a product of more than one part
        return rel if (rel == 'tools/product-names.json' or rel.startswith('tools/glossary/')) and not single else None
    return None if single else rel


def laid_out(text, rel, parts):
    """A file's words that name a path, as the product's layout has it: the shared help page's pictures are in the api,
    which is the root of a product that is the api alone."""
    if rel == 'docs/help/index.html' and tuple(parts) == ('api',):
        return text.replace('../../api/resources/help/', '../../resources/help/')
    # the root's jobs, for the api and the web without a phone app: the end-to-end job alone (its guide check is docs/ci.yml)
    if rel == 'ci.yml' and tuple(parts) == ('api', 'web'):
        head, jobs = text.split('\njobs:\n', 1)
        return head + '\njobs:\n' + ''.join(j for j in re.split(r'(?m)^(?=  [\w-]+:$)', jobs) if j.startswith('  e2e:'))
    return text


def unrenamed(rel):
    """The platform guide keeps Bootbox's words (only its paths follow it to docs/bootbox/)."""
    return rel.startswith('docs/guide/') or rel == 'README.md'


# What --take leaves to the product (its own or taken by hand): lock files (install again), pictures and the start's
# animations (binary, the product's own), each part's brand/ folder (its brand.json, mark and what npm run brand draws
# from them), the platform pages (docs/), Bootbox's own README and agent guide, and kit.json (the product's: its
# bootbox_commit moves when a take is committed)
TAKE_SKIP = re.compile(r'(\.lock|package-lock\.json)$|^phone/public/|^phone/resources/animations/|/components/app/brand/(mark|loader)\.ts$|^(api|web|phone)/brand/(?!README\.md$)[^/]+$|(^|/)brand/(mark\.svg|start\.json|loader-[a-z]+\.svg)$|(^|/)composer\.product\.json$|^(api|web|phone)/README\.md$|^docs/|^(README|CLAUDE)\.md$|^kit\.json$')


def laid_out_patch(rel, dst, since, upto, parts, there):
    """The change of a file whose text the product's layout alters, between its two laid-out forms; the whole file when the
    product has none yet (it was made before products with these parts had one)."""
    def at(commit):
        shown = subprocess.run(['git', 'show', f'{commit}:{rel}'], cwd=ROOT, capture_output=True, text=True)
        return laid_out(shown.stdout, rel, parts) if shown.returncode == 0 else None
    old, new = at(since) if there else None, at(upto)
    if old == new:
        return ''
    with tempfile.TemporaryDirectory() as tmp:
        for side, text in (('a', old), ('b', new)):
            if text is not None:
                os.makedirs(os.path.dirname(os.path.join(tmp, side, dst)), exist_ok=True)
                open(os.path.join(tmp, side, dst), 'w', encoding='utf-8').write(text)
        names = [f'{side}/{dst}' if text is not None else '/dev/null' for side, text in (('a', old), ('b', new))]
        patch = subprocess.run(['git', 'diff', '--no-index', '--no-prefix', '--', *names], cwd=tmp, capture_output=True, text=True).stdout
    return re.sub(r'(?m)^diff --git .*$', f'diff --git a/{dst} b/{dst}', patch, count=1)


def take_built(product_dir, parts):
    """The help's built files the product makes itself: it has the help tool and may have articles of its own, so Bootbox's
    built text would never apply. A product without the tool takes them as they are."""
    if not os.path.isfile(os.path.join(product_dir, 'tools', 'help', 'build.js')):
        return {}
    return {rel: place(rel, parts) for rel in ('api/resources/help/help.json', 'phone/ui/src/app/help/articles.json') if place(rel, parts)}


def take(product_file, upto):
    """The patch of Bootbox's changes since the product's bootbox_commit, at the product's own paths and in its words."""
    product = json.load(open(product_file))
    since = since_commit(json.load(open(os.path.join(os.path.dirname(os.path.abspath(product_file)), 'kit.json'))))
    parts = parts_of(product)
    here = os.path.dirname(os.path.abspath(product_file))
    # `git apply` reads a patch's paths from the top of the repository and passes over, in silence, those outside the folder
    # it runs in: a product in a folder of a larger repository gets its paths from that top
    folder = subprocess.run(['git', 'rev-parse', '--show-prefix'], cwd=here, capture_output=True, text=True).stdout.strip()
    built, left = take_built(here, parts), []
    changed = subprocess.check_output(['git', 'diff', '--no-renames', '--name-only', since, upto], cwd=ROOT, text=True).split()
    out = []
    for rel in changed:
        dst = place(rel, parts)
        if dst is None or TAKE_SKIP.search(rel):
            continue
        if rel in built:
            left.append(dst)
            continue
        if rel == 'ci.yml' and tuple(parts) != PARTS:
            there = os.path.exists(os.path.join(here, dst))
            out.append(rename(laid_out_patch(rel, folder + dst, since, upto, parts, there), product['name'], product['slug']))
            continue
        # --binary: a picture (the api's help shots) travels whole; its encoded bytes are never renamed
        patch = subprocess.check_output(['git', 'diff', '--no-renames', '--binary', since, upto, '--', rel], cwd=ROOT, text=True)
        patch = patch.replace(f'a/{rel}', f'a/{folder}{dst}').replace(f'b/{rel}', f'b/{folder}{dst}')
        out.append(patch if 'GIT binary patch' in patch else rename(patch, product['name'], product['slug']))
    sys.stdout.write(''.join(out))
    if left:
        print(f'Left out, because this product builds them: {", ".join(left)}. After applying, run: node tools/help/build.js', file=sys.stderr)


# ---- --migrate: a three-way merge of Bootbox's changes into a product, across moved folders

# the shared package's modules, and where each app keeps them now (a product's own code imports them from there)
SHARED_IMPORTS = {'api': '@/app/lib/api', 'native': '@/app/lib/native', 'payload': '@/app/lib/payload', 'notifications': '@/modules/notifications/api'}
# Bootbox's PHP that moved to the kit's words: a product's own code that names it is rewritten, in either escape
RENAMED = [
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)People(?=\\|/)'), r'\1Core\2Users'),  # glossary: allow (the old name)
    (re.compile(r'(Modules(?:\\{1,2}|/))Kernel(\\{1,2}|/)Tenancy(?=\\|/)'), r'\1Kernel\2Organizations'),  # glossary: allow (the old name)
    (re.compile(r'\bTenantRules\b'), 'OrganizationRules'),  # glossary: allow (the old name)
    # modules moved to their tier: Kernel is sign-in, access, the organization and what every module uses
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Access(\\{1,2}|/)Permissions(?![A-Za-z0-9_])'), r'\1Kernel\2Access\3Permissions'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Access(\\{1,2}|/)Roles(?![A-Za-z0-9_])'), r'\1Kernel\2Access\3Roles'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Content(\\{1,2}|/)Help(?![A-Za-z0-9_])'), r'\1Kernel\2Content\3Help'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Content(\\{1,2}|/)Media(?![A-Za-z0-9_])'), r'\1Kernel\2Content\3Media'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Content(\\{1,2}|/)Menus(?![A-Za-z0-9_])'), r'\1Kernel\2Content\3Menus'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Content(\\{1,2}|/)Statuses(?![A-Za-z0-9_])'), r'\1Kernel\2Content\3Statuses'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Messages(\\{1,2}|/)Notifications(?![A-Za-z0-9_])'), r'\1Kernel\2Messages\3Notifications'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Messages(\\{1,2}|/)NotificationActions(?![A-Za-z0-9_])'), r'\1Kernel\2Messages\3NotificationActions'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Messages(\\{1,2}|/)NotificationMappings(?![A-Za-z0-9_])'), r'\1Kernel\2Messages\3NotificationMappings'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Messages(\\{1,2}|/)NotificationSubscriptions(?![A-Za-z0-9_])'), r'\1Kernel\2Messages\3NotificationSubscriptions'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Places(\\{1,2}|/)Countries(?![A-Za-z0-9_])'), r'\1Kernel\2Places\3Countries'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Places(\\{1,2}|/)LocationClosures(?![A-Za-z0-9_])'), r'\1Kernel\2Places\3LocationClosures'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Places(\\{1,2}|/)LocationTypes(?![A-Za-z0-9_])'), r'\1Kernel\2Places\3LocationTypes'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Places(\\{1,2}|/)Locations(?![A-Za-z0-9_])'), r'\1Kernel\2Places\3Locations'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Users(\\{1,2}|/)Users(?![A-Za-z0-9_])'), r'\1Kernel\2Users\3Users'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Users(\\{1,2}|/)UserLocations(?![A-Za-z0-9_])'), r'\1Kernel\2Users\3UserLocations'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Users(\\{1,2}|/)UserDeviceTokens(?![A-Za-z0-9_])'), r'\1Kernel\2Users\3UserDeviceTokens'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Kernel(\\{1,2}|/)Access(\\{1,2}|/)ActingAs(?![A-Za-z0-9_])'), r'\1Core\2Approvals\3ActingAs'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Kernel(\\{1,2}|/)Access(\\{1,2}|/)ApiKeys(?![A-Za-z0-9_])'), r'\1Core\2Access\3ApiKeys'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Kernel(\\{1,2}|/)Access(\\{1,2}|/)ViewAs(?![A-Za-z0-9_])'), r'\1Core\2Access\3ViewAs'),
    (re.compile(r'(Modules(?:\\{1,2}|/))Kernel(\\{1,2}|/)System(\\{1,2}|/)Sync(?![A-Za-z0-9_])'), r'\1Core\2Offline\3Sync'),
    # a notification's deliveries and a user's preferences are every notification's, not approvals' alone
    (re.compile(r'(Modules(?:\\{1,2}|/))Core(\\{1,2}|/)Approvals(\\{1,2}|/)Requests(\\{1,2}|/)(NotificationDeliveriesModel|UserNotificationPreferencesModel)(?![A-Za-z0-9_])'), r'\1Kernel\2Messages\3Notifications\4\5'),
]
# old paths a product's own files may still name after the move (reported, not rewritten: a script's meaning is its own),
# and the API names the web app no longer calls
OLD_PATHS = re.compile(r'packages/shared|@bootbox/shared|resources/spa|(?<![\w-])mobile/(?!api|splash)|(?:roles|reports)/catalogue|locations/[^/\s]+/people|people_count|view-as/people')  # glossary: allow


def git(*args, cwd=ROOT, text=True, check=True, **kw):
    return subprocess.run(['git', *args], cwd=cwd, capture_output=True, text=text, check=check, **kw)


def bootbox_record(kit, commit):
    """Bootbox's kit.json as a product keeps it: the commit it follows, and the release that commit is, if it is one."""
    kit = {k: v for k, v in kit.items() if k != 'version'}
    kit['bootbox_commit'] = commit
    released = git('tag', '--points-at', commit, '--list', 'v*', check=False).stdout.split()
    finals = [t for t in released if re.match(r'^v\d+\.\d+\.\d+$', t)]
    if finals:
        kit['bootbox_version'] = finals[-1][1:]
    else:
        kit.pop('bootbox_version', None)
    return kit


def since_commit(kit):
    """The Bootbox commit a product follows, in this checkout: its bootbox_commit if this checkout has it, else the commit
    its release's tag names here (a checkout of the releases alone, or the other way round, holds other commits)."""
    commit, version = kit.get('bootbox_commit'), kit.get('bootbox_version')
    if commit and git('cat-file', '-e', f'{commit}^{{commit}}', check=False).returncode == 0:
        return git('rev-parse', f'{commit}^{{commit}}').stdout.strip()  # a tag's id (kit.json written before it was peeled): its commit
    if version:
        tagged = git('rev-parse', '--verify', '--quiet', f'v{version}^{{commit}}', check=False).stdout.strip()
        if tagged:
            return tagged
    sys.exit(f"This Bootbox checkout has neither the product's commit {commit} nor its release"
             f"{' v' + version if version else ''}: fetch Bootbox's history and tags, or run from the checkout it came from.")


def generator_at(commit):
    """The generator as it was at a commit (its place() and words lay out the products it made), or this one."""
    try:
        source = git('show', f'{commit}:tools/new-product/new_product.py').stdout
    except subprocess.CalledProcessError:
        return sys.modules[__name__]
    mod = types.ModuleType('new_product_at_' + commit[:8])
    mod.__file__ = os.path.abspath(__file__)
    exec(compile(source, f'new_product.py@{commit[:8]}', 'exec'), mod.__dict__)
    return mod


def lay_out(commit, gen, parts, name, slug, into, paths=()):
    """Bootbox at a commit, as that commit's generator laid a product out, written under `into`; its paths (product-relative)."""
    export = tempfile.mkdtemp(prefix='bootbox-export-')
    try:
        tar = subprocess.run(['git', 'archive', commit], cwd=ROOT, capture_output=True, check=True).stdout
        subprocess.run(['tar', '-x', '-C', export], input=tar, check=True)
        text_ext = getattr(gen, 'TEXT', TEXT)
        out = []
        for rel in git('ls-tree', '-r', '--name-only', commit).stdout.split('\n'):
            if not rel:
                continue
            dst = gen.place(rel, parts)
            # as --take (what either generator leaves to the product, so both sides agree), but the platform pages under
            # docs/ and each part's README (its Commands) follow Bootbox here: the product's copies are Bootbox's
            skip = gen.TAKE_SKIP.search(rel) and not (rel.startswith('docs/') or rel.endswith('README.md'))
            if dst is None or skip or migrate_skips(dst, parts):
                continue
            for old, new in paths:  # a product's own name for a Bootbox folder
                if dst == new or dst.startswith(new + '/'):
                    dst = old + dst[len(new):]
            src, target = os.path.join(export, rel), os.path.join(into, dst)
            if os.path.islink(src) or not os.path.isfile(src):
                continue
            os.makedirs(os.path.dirname(target), exist_ok=True)
            if gen.unrenamed(rel):
                open(target, 'w', encoding='utf-8').write(gen.platform_paths(open(src, encoding='utf-8').read(), rel))
            elif rel.endswith(text_ext) and rel != 'api/composer.json' or os.path.basename(rel).startswith('.env'):
                text = gen.rename(open(src, encoding='utf-8').read(), name, slug)
                # a generator from before laid_out() had no such paths to follow
                open(target, 'w', encoding='utf-8').write(gen.laid_out(text, rel, parts) if hasattr(gen, 'laid_out') else text)
            else:
                shutil.copyfile(src, target)
            shutil.copymode(src, target)
            out.append(dst)
        return out
    finally:
        shutil.rmtree(export, ignore_errors=True)


# what --migrate leaves out of both sides: the product's own (its README, agent guide and records) and what --take
# leaves (lock files, the mark and what each app's brand step makes from it), but not the platform pages under docs/
# or a part's README (its Commands), which follow Bootbox
# the product's record of which of its files are Bootbox's (its paths, one a line): the wording tests read only these
FILE_LIST = 'bootbox-files.txt'


def write_file_list(product_dir, files, parts):
    """The same files at creation and at each migration: lock files and the brand files each app makes are left out."""
    skip = {'README.md', 'CLAUDE.md', 'kit.json', 'product.json', FILE_LIST}
    own_words = re.compile(r'(^|/)(lang/product/|src/product/(words/|(languages|settings)\.json$))')  # the product's terms, its languages and its web address, written by the generator from its answers
    open(os.path.join(product_dir, FILE_LIST), 'w', encoding='utf-8').write(''.join(f'{x}\n' for x in sorted(set(files) - skip) if not own_words.search(x) and not migrate_skips(x, parts)))


def switch_defaults(commit):
    """{MODULE_X: 'true'|'false'}: each switch's default in Bootbox's config/modules.php at a commit."""
    text = git('show', f'{commit}:api/config/modules.php', check=False).stdout or ''
    return dict(re.findall(r"env\('(MODULE_\w+)', (true|false)\)", text))


def changed_defaults(since, upto):
    """The switches whose default changed between two Bootbox commits: a product whose .env does not set one changes with it."""
    old, new = switch_defaults(since), switch_defaults(upto)
    word = lambda v: 'on' if v == 'true' else 'off'
    return [f'{k} is now {word(v)} by default (was {word(old[k])})' for k, v in new.items() if k in old and old[k] != v]


def migrate_skips(rel, parts=PARTS):
    """rel is a product's path (the phone app at mobile/ or phone/, or at the root when it is the only part)."""
    if rel in ('README.md', 'CLAUDE.md', 'kit.json', 'product.json', FILE_LIST):
        return True
    phone = '' if tuple(parts) == ('phone',) else '(?:phone|mobile)/'
    return bool(re.search(rf'(\.lock|package-lock\.json)$|^{phone}(public|resources/animations)/|/components/app/brand/(mark|loader)\.ts$'
                          r'|^(?:(?:api|web|phone|mobile)/)?brand/(?!README\.md$)[^/]+$', rel))


def at_own(rel, paths):
    """A product's path at its own name for a Bootbox folder (--path OLD=NEW)."""
    for old, new in paths:
        if rel == new or rel.startswith(new + '/'):
            return old + rel[len(new):]
    return rel


def generate(commit, product, into, paths=()):
    """
    The product as a commit's own generator makes it, from the answers product.json records, written under `into`:
    (its paths, the ones of them that are Bootbox's), the second as the made product's bootbox-files.txt lists them
    (None from a generator before the list). None when that generator can't make it (it asks something product.json
    does not answer).
    """
    tree = tempfile.mkdtemp(prefix='bootbox-at-')
    out = os.path.join(tempfile.mkdtemp(prefix='bootbox-made-'), 'product')
    try:
        git('worktree', 'add', '-q', '--detach', tree, commit)
        args = ['--name', product['name'], '--slug', product['slug'], '--to', out, '--parts', ','.join(parts_of(product))]
        for key, flag in (('accent', '--accent'), ('app_id', '--app-id'), ('data_mode', '--data-mode'), ('api_url', '--api-url')):
            if product.get(key):
                args += [flag, product[key]]
        for k, on in (product.get('modules') or {}).items():
            args += ['--' + k.replace('_', '-'), 'on' if on else 'off']
        made = subprocess.run([sys.executable, 'tools/new-product/new_product.py', *args], cwd=tree, capture_output=True, text=True, stdin=subprocess.DEVNULL)
        if made.returncode != 0 or not os.path.isdir(out):
            return None
        # Bootbox's files, as that generator listed them: what it writes for the product after the copy (its records,
        # agents and guide builder, its words, an adapter's stub) is the product's own from its first commit
        listed = os.path.join(out, FILE_LIST)
        bootbox = {at_own(x, paths) for x in open(listed, encoding='utf-8').read().split('\n') if x} if os.path.isfile(listed) else None
        files = []
        for d, dirs, names in os.walk(out):
            dirs[:] = [x for x in dirs if x != '.git']
            for n in names:
                rel = os.path.relpath(os.path.join(d, n), out)
                if migrate_skips(rel, parts_of(product)):
                    continue
                dst = at_own(rel, paths)
                os.makedirs(os.path.dirname(os.path.join(into, dst)) or into, exist_ok=True)
                shutil.copy2(os.path.join(d, n), os.path.join(into, dst), follow_symlinks=False)
                files.append(dst)
        return files, bootbox
    finally:
        git('worktree', 'remove', '--force', tree, check=False)
        shutil.rmtree(tree, ignore_errors=True)
        shutil.rmtree(os.path.dirname(out), ignore_errors=True)


def migrate(product_file, upto, paths, dry_run):
    """
    Bootbox's changes since the product's bootbox_commit, merged into the product's working tree, as one change for its
    owner to read and commit. Bootbox's tree at that commit is laid out the way that commit's generator made products
    (the base), Bootbox at `upto` the way this one does (the target), and the product is the third side: Git's merge,
    with rename and folder-rename detection, moves Bootbox's files with their changes and the product's own files in a
    moved folder with them (mobile/resources/spa/src/modules/X becomes phone/ui/src/modules/X), and keeps the product's
    edits. Then the product's own imports of the old shared package are rewritten, and what it could not do is reported.
    """
    product_dir = os.path.dirname(os.path.abspath(product_file))
    product = json.load(open(product_file))
    kit_path = os.path.join(product_dir, 'kit.json')
    kit = json.load(open(kit_path))
    since = since_commit(kit)
    # the commit a tag names, never the tag's own object (kit.json records the commit the product follows)
    upto_sha = git('rev-parse', '--verify', '--quiet', f'{upto}^{{commit}}', check=False).stdout.strip()
    if not upto_sha:
        sys.exit(f'{upto} is not a commit of this Bootbox checkout')
    parts = parts_of(product)
    name, slug = product['name'], product['slug']
    # the product may be a folder of a larger repository (a phone app kept inside another product's): every Git command
    # below runs in its folder, so it reads, checks and stages that folder alone
    if git('rev-parse', '--is-inside-work-tree', cwd=product_dir, check=False).stdout.strip() != 'true':
        sys.exit(f'{product_dir} is not in a Git repository')
    if not dry_run and git('status', '--porcelain', '--untracked-files=no', '--', '.', cwd=product_dir).stdout.strip():
        sys.exit('The product has changes that are not committed: commit or stash them first (the merge is written over its working tree)')

    # a product kept inside this one (its own product.json and kit.json) is migrated on its own: left out of this merge
    tracked = [x for x in git('ls-files', '-z', cwd=product_dir).stdout.split('\0') if x]
    marks = set(tracked)
    nested = sorted({os.path.dirname(x) + '/' for x in marks if '/' in x and os.path.basename(x) == 'product.json'
                     and os.path.dirname(x) + '/kit.json' in marks})
    tracked = [x for x in tracked if not x.startswith(tuple(nested))]

    work = tempfile.mkdtemp(prefix='bootbox-migrate-')
    try:
        g = lambda *a, **kw: git(*a, cwd=work, **kw)
        g('init', '-q')
        for k, v in (('user.name', 'migrate'), ('user.email', 'migrate@localhost'), ('commit.gpgsign', 'false'), ('core.autocrlf', 'false')):
            g('config', k, v)

        def snapshot(fill, message):
            g('rm', '-rq', '--ignore-unmatch', '.')
            for entry in os.listdir(work):
                if entry != '.git':
                    p = os.path.join(work, entry)
                    shutil.rmtree(p) if os.path.isdir(p) and not os.path.islink(p) else os.remove(p)
            fill()
            g('add', '-A', '-f')
            g('commit', '-q', '--allow-empty', '--no-verify', '-m', message)
            return g('rev-parse', 'HEAD').stdout.strip()

        # each side as its own commit's generator makes this product; Bootbox's files alone where it can't
        how = []

        def side(commit, gen, ps, into):
            """(the side's paths, the ones of them that are Bootbox's)"""
            made = generate(commit, product, into, ps)
            how.append('generated' if made is not None else 'laid out')
            if made is None:
                files = lay_out(commit, gen, parts, name, slug, into, ps)
                return files, files  # Bootbox's files alone
            files, bootbox = made
            if bootbox is None:  # a generator before the list: Bootbox's files are the ones its tree places
                placed = (gen.place(x, parts) for x in git('ls-tree', '-r', '--name-only', commit).stdout.split('\n') if x)
                bootbox = {at_own(x, ps) for x in placed if x}
            return files, [x for x in files if x in bootbox]

        records = {}  # what the product's records were made as: both sides say the same, so the product's own always stay

        def base_side():
            _files, bootbox = side(since, generator_at(since), paths, work)
            for x in set(product_records()) - set(bootbox):
                if os.path.isfile(os.path.join(work, x)):
                    records[x] = open(os.path.join(work, x), encoding='utf-8').read()
        base = snapshot(base_side, f'Bootbox {since[:8]}')
        g('checkout', '-q', '-b', 'target')
        target_files, target_bootbox = set(), set()

        def target_side():
            files, bootbox = side(upto_sha, sys.modules[__name__], (), work)
            target_files.update(files)
            target_bootbox.update(bootbox)
            for x, text in records.items():
                os.makedirs(os.path.dirname(os.path.join(work, x)), exist_ok=True)
                open(os.path.join(work, x), 'w', encoding='utf-8').write(text)
            target_files.update(records)
        snapshot(target_side, f'Bootbox {upto_sha[:8]}')
        g('checkout', '-q', '-b', 'product', base)

        def copy_product():
            for rel in tracked:
                src = os.path.join(product_dir, rel)
                if os.path.isfile(src) or os.path.islink(src):
                    os.makedirs(os.path.dirname(os.path.join(work, rel)), exist_ok=True)
                    shutil.copy2(src, os.path.join(work, rel), follow_symlinks=False)
        snapshot(copy_product, 'the product')
        base_files = set(x for x in g('ls-tree', '-r', '--name-only', base).stdout.split('\n') if x)

        merged = g('-c', 'merge.directoryRenames=true', '-c', 'merge.renames=true', '-c', 'merge.renameLimit=0', '-c', 'diff.renameLimit=0',
                   'merge', '--no-commit', '--no-ff', 'target', check=False)
        conflicts = [x for x in g('diff', '--name-only', '--diff-filter=U').stdout.split('\n') if x]
        if merged.returncode not in (0, 1) or (merged.returncode == 1 and not conflicts):
            sys.exit(f'The merge stopped ({merged.returncode}): ' + (merged.stderr or merged.stdout).strip()[-2000:])
        # a settings example (.env.example) is merged key by key: Bootbox's file, with each value the product set kept
        # (the generator sets the product's app id, mode and modules there, beside lines Bootbox changes)
        for x in list(conflicts):
            if not os.path.basename(x).startswith('.env'):
                continue
            side = lambda stage: g('show', f':{stage}:{x}', check=False).stdout
            base_text, ours, theirs = side(1), side(2), side(3)
            if not ours or not theirs:
                continue
            values = lambda t: dict(m.groups() for m in re.finditer(r'^([A-Z][A-Z0-9_]*)=(.*)$', t, re.M))
            was, kept = values(base_text), values(ours)
            changed = {k: v for k, v in kept.items() if was.get(k) != v}
            merged_text = re.sub(r'^([A-Z][A-Z0-9_]*)=(.*)$', lambda m: f'{m.group(1)}={changed[m.group(1)]}' if m.group(1) in changed else m.group(0), theirs, flags=re.M)
            missing_keys = [k for k in changed if not re.search(rf'^{k}=', theirs, re.M) and k not in was]
            if missing_keys:  # the product's own keys go at the end
                merged_text = merged_text.rstrip('\n') + '\n' + ''.join(f'{k}={changed[k]}\n' for k in missing_keys)
            open(os.path.join(work, x), 'w', encoding='utf-8').write(merged_text)
        # identical files (a folder's .gitignore) pair up differently on each side: settled when no marker is left
        for x in list(conflicts):
            p = os.path.join(work, x)
            if os.path.isfile(p) and b'<<<<<<<' not in open(p, 'rb').read():
                g('add', '--', x)
                conflicts.remove(x)

        # a file Bootbox deleted that the product never changed goes (identical files can pair up with another's move)
        for x in g('ls-files').stdout.split('\n'):
            if x and x in base_files and x not in target_files and x not in conflicts and os.path.isfile(os.path.join(work, x)) \
                    and g('rev-parse', f'{base}:{x}').stdout == g('hash-object', x).stdout:
                g('rm', '-q', '--', x)
        # the product's mark moved from the root's brand/ into each app's own (its brand step paints that app alone)
        brand_moves = []
        apps = [d for d in ('web', 'phone') if f'{d}/brand/README.md' in target_files]
        for x in g('ls-files', 'brand').stdout.split('\n'):
            name_ = x[len('brand/'):]
            if not x or x in target_files or not apps or not re.fullmatch(r'mark\.svg|start\.json|loader-[a-z]+\.svg', name_):
                continue
            for d in apps:
                if name_ == 'start.json' and d != 'phone':
                    continue
                os.makedirs(os.path.join(work, d, 'brand'), exist_ok=True)
                shutil.copy2(os.path.join(work, x), os.path.join(work, d, 'brand', name_))
                brand_moves.append(f'{x} → {d}/brand/{name_}')
            g('rm', '-q', '--', x)
        # the phone's splash (start.json) once sat in every product's brand/: a product without the phone app has no use for it
        if 'phone' not in parts and 'brand/start.json' in set(g('ls-files', 'brand').stdout.split('\n')):
            g('rm', '-q', '--', 'brand/start.json')
            brand_moves.append('brand/start.json removed (the phone app\'s splash; this product has no phone app)')

        # each part's brand/ is the product's own (its brand.json, and what npm run brand draws there), so neither side
        # brings it: a product from before the folder held the brand gets it here, brand.json with its accent from
        # product.json and Bootbox's drawn files until its brand step redraws them, and its old drawn files go
        have = set(g('ls-files').stdout.split('\n'))
        for x in sorted(git('ls-tree', '-r', '--name-only', upto_sha, '--', 'api/brand', 'web/brand', 'phone/brand').stdout.split('\n')):
            if not x or x.endswith('README.md') or not re.search(r'/brand/(brand\.json|brand\.css|boot\.json|splash\.json|mark\.ts|loader\.ts)$', x):
                continue
            rel = place(x, parts)
            if rel is None or rel in have:
                continue
            for old, new in paths:
                if rel == new or rel.startswith(new + '/'):
                    rel = old + rel[len(new):]
            os.makedirs(os.path.dirname(os.path.join(work, rel)) or work, exist_ok=True)
            text = git('show', f'{upto_sha}:{x}').stdout
            if x.endswith('/brand.json'):
                text = json.dumps({**json.loads(text), **({'accent': product['accent']} if product.get('accent') else {})}, indent=2) + '\n'
            open(os.path.join(work, rel), 'w', encoding='utf-8').write(text)
            g('add', '-f', '--', rel)
            brand_moves.append(f'{rel} added' + (" (its accent from product.json)" if x.endswith('/brand.json') else ''))
        for x in sorted(have):
            if re.search(r'(^|/)(src|ui/src|resources/spa/src)/components/app/brand/(mark|loader)\.ts$', x) and x not in target_files:
                g('rm', '-q', '-f', '--', x)
                brand_moves.append(f'{x} removed (now in the app\'s brand/)')

        # the phone app's deep link scheme, one word in the phone's and the API's settings: product.json's, or for a product
        # from before it the slug without hyphens; a value the product set itself is kept (Bootbox's own word is not)
        def at_work(x):
            rel = place(x, parts)
            if rel is None:
                return None
            for old, new in paths:
                if rel == new or rel.startswith(new + '/'):
                    rel = old + rel[len(new):]
            return rel
        settings_moves = []
        if 'phone' in parts and not product.get('scheme'):
            product['scheme'] = scheme_of(slug)
            product_rel = os.path.relpath(product_file, product_dir)
            open(os.path.join(work, product_rel), 'w').write(json.dumps(product, indent=2))
            g('add', '--', product_rel)
            settings_moves.append(f"product.json: scheme {product['scheme']} (the slug without hyphens)")
        for part, values in scheme_settings(parts, product.get('scheme', '')).items():
            rel = at_work(f'{PART_DIR[part]}/.env.example')
            p = os.path.join(work, rel) if rel else None
            if not p or not os.path.isfile(p):
                continue
            text = open(p, encoding='utf-8').read()
            current = {k: (m.group(1) if (m := re.search(rf'^{k}=(.*)$', text, re.M)) else None) for k in values}
            wanted = {k: v for k, v in values.items() if current[k] in (None, '', 'bootbox') and current[k] != v}
            if wanted:
                open(p, 'w', encoding='utf-8').write(with_settings(text, wanted))
                g('add', '--', rel)
                settings_moves += [f'{rel}: {k}={v}' for k, v in wanted.items()]
        # a plugin the platform now carries leaves the product's own composer.product.json (and product.json), or the app
        # would require it twice
        for part in ('api', 'phone'):
            rel = at_work(f'{PART_DIR[part]}/composer.product.json')
            p = os.path.join(work, rel) if rel else None
            if not p or not os.path.isfile(p):
                continue
            ours_ = json.loads(git('show', f'{upto_sha}:{PART_DIR[part]}/composer.json').stdout)
            platform = set(ours_.get('require', {})) | set(ours_.get('require-dev', {}))
            own = json.load(open(p, encoding='utf-8'))
            gone = [pkg for pkg in own.get('require', {}) if pkg in platform]
            if not gone:
                continue
            providers = {prov for pl in json.load(open(os.path.join(ROOT, 'tools', 'new-product', 'plugins.json'))).get('retired', [])
                         if pl['package'] in gone for prov in pl.get('providers', [])}
            for pkg in gone:
                del own['require'][pkg]
            if own.get('extra', {}).get('native-plugins'):
                own['extra']['native-plugins'] = [x for x in own['extra']['native-plugins'] if x not in providers]
            open(p, 'w', encoding='utf-8').write(json.dumps(own, indent=4, ensure_ascii=False) + '\n')
            g('add', '--', rel)
            settings_moves += [f'{rel}: {pkg} removed (the platform now carries it)' for pkg in gone]
            if product.get('plugins'):
                product['plugins'] = [x for x in product['plugins'] if x['package'] not in gone]
                product_rel = os.path.relpath(product_file, product_dir)
                open(os.path.join(work, product_rel), 'w').write(json.dumps(product, indent=2))
                g('add', '--', product_rel)

        # the product's own code: imports of the old shared package point at each app's copy
        rewritten, leftovers = [], []
        for rel in g('ls-files').stdout.split('\n'):
            p = os.path.join(work, rel)
            if not rel or rel in target_files or rel in conflicts or not rel.endswith(TEXT) or not os.path.isfile(p):
                continue
            try:
                text = open(p, encoding='utf-8').read()
            except UnicodeDecodeError:
                continue
            new = re.sub(r"@bootbox/shared/(api|native|payload|notifications)\b", lambda m: SHARED_IMPORTS[m.group(1)], text)
            for old, to in RENAMED:
                new = old.sub(to, new)
            if new != text:
                open(p, 'w', encoding='utf-8').write(new)
                rewritten.append(rel)
            for i, line in enumerate(new.splitlines(), 1):
                if OLD_PATHS.search(line):
                    leftovers.append(f'{rel}:{i}: {line.strip()[:120]}')
        kit_rel = os.path.relpath(kit_path, product_dir)
        # Bootbox's kit record at the target (the kit version, its decisions, the generator's contract), as the generator
        # writes it: the product's own keys kept, its name and the commit it now follows
        try:
            ours = json.loads(git('show', f'{upto_sha}:kit.json').stdout)
        except (subprocess.CalledProcessError, ValueError):
            ours = {}
        kit = bootbox_record({**kit, **ours, 'name': kit.get('name', slug)}, upto_sha)
        open(os.path.join(work, kit_rel), 'w').write(json.dumps(kit, indent=2))
        # Bootbox's files at the target (never what the generator writes for the product), at the product's own paths (a
        # folder it renamed keeps its name)
        def ours_path(x):
            for old, new in paths:
                if x == new or x.startswith(new + '/'):
                    return old + x[len(new):]
            return x
        write_file_list(os.path.join(work, os.path.dirname(kit_rel)), [ours_path(x) for x in target_bootbox], parts)
        g('add', '-A')
        moves = g('diff', '--cached', '-M', '--name-status', 'HEAD').stdout.split('\n')
        migrations = [] if 'api' not in parts else [x for x in git('diff', '--name-only', '--diff-filter=A', since, upto_sha, '--', 'api/app/Modules', 'api/database').stdout.split('\n')
                                                      if re.search(r'/[Mm]igrations/.*\.php$', x)]

        if not dry_run:
            # the merge's tree over the product's working tree: gone paths deleted, the rest written (the conflicted with markers)
            now = set(x for x in g('ls-files').stdout.split('\n') if x)
            before = tracked
            for rel in before:
                if rel not in now and os.path.lexists(os.path.join(product_dir, rel)):
                    os.remove(os.path.join(product_dir, rel))
            for rel in now:
                src, dst = os.path.join(work, rel), os.path.join(product_dir, rel)
                if os.path.lexists(src):
                    os.makedirs(os.path.dirname(dst), exist_ok=True)
                    if os.path.lexists(dst):
                        os.remove(dst)
                    shutil.copy2(src, dst, follow_symlinks=False)
            # only the paths the merge wrote or removed are staged: the product's untracked files stay its own
            git('add', '-A', '-f', '--pathspec-from-file=-', '--pathspec-file-nul', cwd=product_dir, input='\0'.join(sorted(now | set(before))))
            for d, _, files in sorted(os.walk(product_dir), reverse=True):  # folders the move left empty
                if d != product_dir and not (os.path.relpath(d, product_dir) + '/').startswith(tuple(nested)) and '.git' not in os.path.relpath(d, product_dir).split(os.sep) and not files and not os.listdir(d):
                    os.rmdir(d)

        line = lambda x: print('  ' + x)
        print(f"{'Would merge' if dry_run else 'Merged'} Bootbox {since[:8]} → {upto_sha[:8]} into {product_dir} ({', '.join(parts)}; "
              f"each side {' and '.join(dict.fromkeys(how))} from product.json)")
        print('README.md and CLAUDE.md are the product\'s own: compare them with a product made now (tools/new-product/templates/).')
        if nested:
            print(f"Left alone: {', '.join(nested)} (a product of its own: migrate it with its own product.json)")
        renamed = [m for m in moves if m.startswith('R')]
        print(f"\n{len([m for m in moves if m])} paths change, {len(renamed)} of them moved; " + ('nothing is written (--dry-run).' if dry_run else 'staged, not committed: read `git diff --cached -M --stat`, then commit.'))
        if conflicts:
            print(f'\nConflicts ({len(conflicts)}): resolve each before committing (a product edit and a Bootbox change met, or one side deleted the file):')
            [line(x) for x in conflicts]
        # git's markers are longer than seven characters where two renames met in one file: find them by any length
        marked = []
        for rel in sorted(set(g('ls-files').stdout.split('\n')) - {''}):
            p = os.path.join(work, rel)
            if rel.endswith(TEXT) and os.path.isfile(p) and re.search(rb'^(<{7,}|>{7,})( |$)', open(p, 'rb').read(), re.M):
                marked.append(rel)
        if marked:
            print(f'\nFiles that hold conflict markers ({len(marked)}; a marker may be longer than seven characters, search with ^<<<<<<<+ ):')
            [line(x) for x in marked]
        if brand_moves:
            print(f'\nThe product\'s brand files ({len(brand_moves)}); then run each app\'s brand step (npm run brand):')
            [line(x) for x in brand_moves]
        if settings_moves:
            print(f'\nThe product\'s settings ({len(settings_moves)}; copy a .env.example change into each .env, and build the phone app again for its scheme):')
            [line(x) for x in settings_moves]
        if rewritten:
            print(f'\nThe product\'s own imports of the shared package and of Bootbox\'s renamed PHP now point at the new names ({len(rewritten)} files):')
            [line(x) for x in rewritten]
        if leftovers:
            print(f'\nOld paths still named in the product\'s own files ({len(leftovers)}): check each by hand:')
            [line(x) for x in leftovers[:60]]
            if len(leftovers) > 60:
                line(f'… and {len(leftovers) - 60} more')
        if migrations:
            print(f'\nNew database migrations ({len(migrations)}): a server that runs no migrations needs each by hand:')
            [line(x) for x in migrations]
        defaults = changed_defaults(since, upto_sha) if 'api' in parts else []
        if defaults:
            print(f'\nSwitches whose default changed ({len(defaults)}): a product whose api/.env does not set one changes with it; set it to keep what it had:')
            [line(x) for x in defaults]
        print('\nThen: reinstall each app with npm install and composer update (the lock files are the product\'s and are not merged, so npm ci\n'
              'and composer install refuse a lock behind the merged package.json and composer.json), commit the new locks, and run\n'
              'each part\'s checks (its README\'s Commands).')
        return 1 if conflicts else 0
    finally:
        shutil.rmtree(work, ignore_errors=True)


def tagged(text, parts):
    """A template's lines tagged [[api]], [[web,phone]]…: kept (untagged) when the product has one of those parts."""
    def keep(m):
        return m.group(2) if set(m.group(1).split(',')) & set(parts) else ''
    return re.sub(r'^\[\[([a-z,]+)\]\](.*\n)', keep, text, flags=re.M)


# Code identifiers keep Bootbox's name: a product's name is words ("Example Tasks"), not a PHP namespace, a composer
# package or a Kotlin package. Order matters: the longer forms first.
# bootbox-files.txt: the list this tool writes under that name, which the product's wording tests look for
KEEP = ['bootbox:module', 'bootbox-terms: allow', 'bootbox-files.txt', 'Bootbox\\\\', 'Bootbox\\', 'bootbox/', 'com.bootbox.']
# A class or file name with Bootbox inside it (SpeaksInBootboxTermsTest, BootboxMessagingService) is an identifier too:
# a product's name has spaces, so renaming it there breaks the code (a PHP class, a service a manifest names).
GLUED = re.compile(r'\b\w*(?:\wBootbox|Bootbox(?=[A-Z0-9_]))\w*')


def keep_identifiers(text):
    glued = []

    def hold(m):
        glued.append(m.group(0))
        return f'\0GLUED{len(glued) - 1}\0'

    text = GLUED.sub(hold, text)
    for i, token in enumerate(KEEP):
        text = text.replace(token, f'\0KEEP{i}\0')
    return text, glued


def restore_identifiers(text, glued=()):
    for i, token in enumerate(KEEP):
        text = text.replace(f'\0KEEP{i}\0', token)
    for i, token in enumerate(glued):
        text = text.replace(f'\0GLUED{i}\0', token)
    return text


def broken_identifiers(root, name):
    """Files where the product's name landed inside an identifier (a namespace, a package): the copy must not be used."""
    bad = re.compile(re.escape(name) + r'\\|' + re.escape(name) + r'(?=[A-Z][a-z])|[a-z]' + re.escape(name) + r'|com\.' + re.escape(name.lower()) + r'\.|' + re.escape(name.lower().replace(' ', '-')) + r'/devserver')
    hits = []
    for dirpath, dirs, names in os.walk(root):
        dirs[:] = [d for d in dirs if d not in ('.git', 'vendor', 'node_modules')]
        for n in names:
            if n.endswith(('.php', '.json', '.kt')):
                p = os.path.join(dirpath, n)
                if bad.search(open(p, encoding='utf-8', errors='ignore').read()):
                    hits.append(os.path.relpath(p, root))
    return hits


def rename(text, name, slug):
    """Bootbox's words become the product's, exactly as the copy was made (code identifiers keep Bootbox's name)."""
    under = slug.replace('-', '_')
    text, glued = keep_identifiers(text)
    text = text.replace('Bootbox', name).replace('bootbox_', under + '_').replace('bootbox', slug)
    return platform_paths(restore_identifiers(text, glued))


def platform_paths(text, moved_from=None):
    """Bootbox's guide moves to docs/bootbox/ in a product: mentions follow it, and the moved files' relative links too."""
    if moved_from == 'README.md':  # docs/bootbox/README.md: its guide is beside it
        text = text.replace('](docs/guide/', '](guide/')
    elif moved_from:  # docs/guide/* → docs/bootbox/guide/*: one folder deeper
        text = text.replace('](../../', '](../../../')
    return re.sub(r'(?<![\w])docs/guide/', 'docs/bootbox/guide/', text)


def on(value):
    return str(value).lower() in ('on', 'yes', 'true', '1')


def parse_parts(value):
    parts = tuple(p for p in PARTS if p in [v.strip() for v in value.split(',')])
    return parts if parts and all(v.strip() in PARTS for v in value.split(',')) else None


def commands_table(part):
    """The Commands section of a part's README in Bootbox, for the README of a product that is that part alone: one
    table, kept with the part's runner (each part's convention test holds the two together)."""
    text = open(os.path.join(ROOT, PART_DIR[part], 'README.md'), encoding='utf-8').read()
    found = re.search(r'^## Commands\n.*?(?=^## )', text, re.M | re.S)
    if not found:
        sys.exit(f'{PART_DIR[part]}/README.md has no Commands section')
    return found.group(0).rstrip().replace('docs/guide/', 'docs/bootbox/guide/')


def product_records():
    """The records under docs/ a new product starts with (and the guide's page made from them): from then on its own."""
    records = os.path.join(HERE, 'templates', 'records')
    found = [os.path.relpath(os.path.join(d, f), records) for d, _, files in os.walk(os.path.join(records, 'docs')) for f in files]
    return [*found, 'docs/guide/index.html']


def write_records(to, values):
    """The product's own records, from its first commit: the plan, the tracker, the decision log, the build guide (its
    chapters and its builder) and the four agents that write the guide, the help and the tests and review each step."""
    records = os.path.join(HERE, 'templates', 'records')
    for base, _dirs, files in os.walk(records):
        for f in files:
            rel = os.path.relpath(os.path.join(base, f), records)
            text = open(os.path.join(base, f), encoding='utf-8').read()
            os.makedirs(os.path.dirname(os.path.join(to, rel)), exist_ok=True)
            open(os.path.join(to, rel), 'w', encoding='utf-8').write(text if rel.endswith('.py') else fill(text, values))
    subprocess.run([sys.executable, 'tools/guide/build.py'], cwd=to, check=True, stdout=subprocess.DEVNULL)


def fill(text, values):
    for k, v in values.items():
        text = text.replace('{{' + k + '}}', str(v))
    return text


def set_env(path, values):
    """Set KEY=value lines in a .env.example (each key is already there)."""
    text = open(path).read()
    for key, value in values.items():
        text = re.sub(rf'^{key}=.*$', lambda _: f'{key}={value}', text, flags=re.M)
    open(path, 'w').write(text)


SCHEME = re.compile(r'[a-z][a-z0-9+.-]*')


def scheme_of(slug):
    """The phone app's deep link scheme from the product's slug: a URL scheme, so lowercase with no hyphen (as the app id)."""
    return re.sub(r'[^a-z0-9]', '', slug.lower())


def valid_scheme(value):
    return bool(SCHEME.fullmatch(value or '')) and value not in ('http', 'https', 'javascript', 'data', 'file')


def scheme_settings(parts, scheme):
    """
    The deep link scheme in each part's settings: one word, the phone's NATIVEPHP_DEEPLINK_SCHEME (built into the app) and
    the API's PHONE_SIGN_IN_SCHEME (where it sends a sign-in back). An API without the phone app names none.
    """
    out = {}
    if 'phone' in parts:
        out['phone'] = {'NATIVEPHP_DEEPLINK_SCHEME': scheme}
    if 'api' in parts:
        out['api'] = {'PHONE_SIGN_IN_SCHEME': scheme if 'phone' in parts else ''}
    return out


def with_settings(text, values):
    """A .env.example with these KEY=value lines set: an existing line (or a commented-out one) is replaced, else added."""
    for key, value in values.items():
        text, n = re.subn(rf'^#? ?{re.escape(key)}=.*$', lambda _: f'{key}={value}', text, count=1, flags=re.M)
        if not n:
            text = text.rstrip('\n') + f'\n{key}={value}\n'
    return text


def main():
    p = argparse.ArgumentParser(description='Start a product from Bootbox')
    p.add_argument('--name'); p.add_argument('--slug'); p.add_argument('--to')
    p.add_argument('--accent'); p.add_argument('--app-id')
    p.add_argument('--scheme', help='the phone app\'s deep link scheme, the same word in the phone\'s and the API\'s settings (default: the slug without hyphens)')
    p.add_argument('--mark', metavar='SVG', help='the product\'s mark (one SVG drawn in currentColor), copied to each app\'s brand/mark.svg; without it the product starts with Bootbox\'s box')
    for term in TERMS:
        p.add_argument('--' + term, metavar='ONE,MANY,WITH_ARTICLE', help=f'what the product calls {"an" if term[0] in "aeiou" else "a"} {term}, e.g. "Depot, Depots, a depot"; left out, the platform\'s word')
    p.add_argument('--address', metavar='HOST', help="the web address users open it at, shown before an organization's address: claims.example.com (default: the one the app is opened at)")
    p.add_argument('--languages', metavar='CODES', help='the languages it offers, its main one first, comma-separated: en or sw,en (default: every one Bootbox has)')
    p.add_argument('--data-mode', choices=MODES, help='the phone app\'s data mode')
    p.add_argument('--parts', help='api, web and/or phone, comma-separated; one part sits at the root')
    p.add_argument('--shape', choices=tuple(SHAPES), help='full: --parts api,web,phone; phone: --parts phone')
    p.add_argument('--api-url', help='a product without the api: its server\'s API (https://…/api)')
    p.add_argument('--update-url', help='a phone app without the api: its update feed (APP_UPDATE_FEED), optional')
    for s in SWITCHES:
        p.add_argument('--' + s.replace('_', '-'))
    p.add_argument('--rename', metavar='PRODUCT_JSON', help='read a patch (or any text) on stdin and print it with the product\'s name, to take Bootbox\'s later changes')
    p.add_argument('--take', metavar='PRODUCT_JSON', help='print the patch of Bootbox\'s changes since the product\'s bootbox_commit, at its own paths and in its words')
    p.add_argument('--upto', default='main', help='with --take or --migrate: the Bootbox commit to go up to (main)')
    p.add_argument('--migrate', metavar='PRODUCT_JSON', help='merge Bootbox\'s changes since the product\'s bootbox_commit into its working tree, across moved folders, and report what is left')
    p.add_argument('--path', action='append', default=[], metavar='OLD=NEW', help='with --migrate: the product keeps Bootbox\'s folder NEW under the name OLD (e.g. MOBILE_APP=mobile)')
    p.add_argument('--dry-run', action='store_true', help='with --migrate: report only, write nothing')
    p.add_argument('--plugins', metavar='KEYS', help='with a new product: plugins to add, comma-separated (keys of tools/new-product/plugins.json, or vendor/package)')
    p.add_argument('--add-plugin', nargs=2, metavar=('PRODUCT_JSON', 'KEYS'), help='add plugins to a product already made (comma-separated keys or vendor/package)')
    p.add_argument('--find-plugin', metavar='WORDS', help='look for a plugin: the catalog, then Packagist')
    p.add_argument('--plugin-part', choices=('api', 'phone'), help='with --find-plugin or a package by name: the app it is for')
    p.add_argument('--json', action='store_true', help='with --add-plugin or --find-plugin: answer as JSON')
    a = p.parse_args()
    if a.find_plugin:
        found = find_plugins(a.find_plugin, a.plugin_part)
        if a.json:
            print(json.dumps(found, indent=2))
            return
        for x in found['catalog']:
            print(f"{x['key']:<14} {x['part']:<6} {x['package']}  {x['about']}")
        for x in found['packagist']:
            print(f"{x['package']:<40} {x['part']:<6} {x['about'][:70]} ({x['downloads']} downloads)")
        if found.get('error'):
            print(found['error'], file=sys.stderr)
        if not found['catalog'] and not found['packagist']:
            print('Nothing found.')
        return
    if a.add_plugin:
        product_file, keys = a.add_plugin
        product = json.load(open(product_file))
        say_added(add_plugins(os.path.dirname(os.path.abspath(product_file)), product, [k.strip() for k in keys.split(',') if k.strip()], a.plugin_part), a.json)
        return
    if a.migrate:
        pairs = [tuple(x.split('=', 1)) for x in a.path]
        if any(len(x) != 2 or not all(x) for x in pairs):
            sys.exit('--path is OLD=NEW, e.g. MOBILE_APP=mobile')
        sys.exit(migrate(a.migrate, a.upto, [(o.strip('/'), n.strip('/')) for o, n in pairs], a.dry_run))
    if a.take:
        take(a.take, a.upto)
        return
    if a.rename:
        product = json.load(open(a.rename))
        sys.stdout.write(rename(sys.stdin.read(), product['name'], product['slug']))
        return

    # asked only when run by hand: a caller that names the product (a build, a script) gets every part unless it says
    if a.parts:
        parts = parse_parts(a.parts)
        if parts is None:
            sys.exit(f'--parts is a comma-separated set of {", ".join(PARTS)} (got {a.parts!r})')
    elif a.shape:
        parts = SHAPES[a.shape]
    elif a.name:
        parts = PARTS
    else:
        parts = parse_parts(ask('Parts (api = the server, web = the web app, phone = the phone app; comma-separated)', 'api,web,phone', parse_parts))
    api, web, phone = ('api' in parts), ('web' in parts), ('phone' in parts)
    single = len(parts) == 1
    if not api and any(getattr(a, s) is not None for s in SWITCHES):
        sys.exit('A product without the api has no API modules to switch on or off: leave out --' + ', --'.join(s.replace('_', '-') for s in SWITCHES))
    if not api and a.data_mode == 'sync':
        sys.exit('A phone app without the api keeps its data connected or on the phone: sync needs a Bootbox API')
    api_url = (a.api_url or ask('Its server\'s API (https://…/api)', None, lambda v: re.match(r'https?://', v))) if not api else None
    if api_url is not None and not re.match(r'https?://', api_url):
        sys.exit(f'--api-url is the server\'s API address, https://…/api (got {api_url!r})')
    name = a.name or ask('Product name (e.g. Example Tasks)')
    slug = a.slug or ask('Slug (lower-case, dashes)', re.sub(r'[^a-z0-9]+', '-', name.lower()).strip('-'), lambda v: re.fullmatch(r'[a-z][a-z0-9-]*', v))
    to = os.path.abspath(a.to or ask('Folder to create', os.path.join(os.path.dirname(ROOT), slug)))
    accent = a.accent or ask('Default accent (' + ', '.join(ACCENTS) + ', or a color like #166445)', 'blue', valid_accent)
    if not valid_accent(accent):
        sys.exit(f'--accent must be one of {", ".join(ACCENTS)} or a color like #166445 (got {accent!r})')
    accent = accent.lower()
    app_id = (a.app_id or ask('Phone app id', 'com.example.' + slug.replace('-', ''))) if phone else None
    scheme = (a.scheme or scheme_of(slug)) if phone else None
    if scheme is not None and not valid_scheme(scheme):
        sys.exit(f'--scheme is a URL scheme: lowercase letters, digits, + - or ., starting with a letter, never http(s) (got {scheme!r})')
    data_mode = None
    if phone and not api:
        data_mode = a.data_mode or ask('Phone data mode (connected = its server; phone = on the phone)', 'connected', lambda v: v in PHONE_MODES)
    elif phone:
        data_mode = a.data_mode or ask('Phone data mode (connected = the API; phone = on the phone, no server; sync = works offline, syncs)', 'connected', lambda v: v in MODES)
    if data_mode == 'sync' and a.offline is not None and not on(a.offline):
        sys.exit('The phone app\'s sync mode is the Offline feature: it cannot be switched off')
    switches = {s: on(getattr(a, s) if getattr(a, s) is not None else (('off' if s in FEATURES_OFF else 'on') if s in FEATURES else ask(f'{s.replace("_", " ").title()} on? (on/off)', 'off' if s == 'approvals' else 'on'))) for s in SWITCHES} if api else {}
    terms = {}  # asked only when run by hand; Enter keeps the platform's word
    for term in TERMS:
        value = getattr(a, term)
        if value is None and not a.name:
            article = 'an' if term[0] in 'aeiou' else 'a'
            value = input(f'What it calls {article} {term}: one, many, with its article, e.g. "Depot, Depots, a depot" [Enter keeps {term.title()}]: ').strip() or None
        if value:
            forms = parse_term(value)
            if forms is None:
                sys.exit(f'--{term} is its three forms, comma-separated: one, many, with its article (got {value!r})')
            terms.update(zip(TERMS[term], forms))
    if a.address and not re.fullmatch(r'[a-z0-9.-]+(:\d+)?', a.address):
        sys.exit(f'--address is a host name without https:// or a path (got {a.address!r})')
    languages = [c.strip() for c in (a.languages or '').split(',') if c.strip()]
    have = {f.split('/')[2] for f in subprocess.check_output(['git', 'ls-files', 'api/lang/*/language.json'], cwd=ROOT, text=True).split()}
    if set(languages) - have or len(set(languages)) != len(languages):
        sys.exit(f'--languages names each language once, of {", ".join(sorted(have))} (got {a.languages!r}); another one is added afterwards (docs/guide/4-translations.md)')
    if os.path.exists(to) and os.listdir(to):
        sys.exit(f'{to} exists and is not empty')
    plugin_specs = [k.strip() for k in (a.plugins or '').split(',') if k.strip()]
    for spec in plugin_specs:  # known before anything is copied
        resolve_plugin(spec, a.plugin_part)

    files = subprocess.check_output(['git', 'ls-files'], cwd=ROOT, text=True).split('\n')
    commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT, text=True).strip()
    placed = []
    for rel in filter(None, files):
        place_ = place(rel, parts)
        if place_ is None:
            continue
        placed.append(place_)
        src, dst = os.path.join(ROOT, rel), os.path.join(to, place_)
        os.makedirs(os.path.dirname(dst), exist_ok=True)
        env = os.path.basename(rel).startswith('.env')
        if unrenamed(rel):
            open(dst, 'w', encoding='utf-8').write(platform_paths(open(src, encoding='utf-8').read(), rel))
        elif rel.endswith(TEXT) and rel != 'api/composer.json' or env:  # composer.json keeps its name: its lock hash covers it
            text = laid_out(rename(open(src, encoding='utf-8').read(), name, slug), rel, parts)  # the generator command, PHP namespaces, package names keep Bootbox's
            if env:
                text = re.sub(r'^APP_NAME=.*$', f'APP_NAME="{name}"', text, flags=re.M)
            open(dst, 'w', encoding='utf-8').write(text)
            shutil.copymode(src, dst)  # a script stays executable
        else:
            shutil.copy2(src, dst)

    def at(part, *path):
        """A file of a part in the product: at the root when it is the only part."""
        return os.path.join(to, *(() if single else (PART_DIR[part],)), *path)

    def write(path, text):
        os.makedirs(os.path.dirname(path), exist_ok=True)
        open(path, 'w', encoding='utf-8').write(text)

    fills = {'name': name, 'api_url': api_url or ''}
    # the settings each part reads; nothing else Bootbox owns is edited after the copy, so Bootbox's later changes apply (--take)
    if api:
        set_env(at('api', '.env.example'), {**{f'MODULE_{s.upper()}': 'true' if switches[s] else 'false' for s in SWITCHES}, **({} if web else {'APP_HEADLESS': 'true'})})
    if phone:
        set_env(at('phone', '.env.example'), {'APP_DATA_MODE': data_mode, 'NATIVEPHP_APP_ID': app_id,  # an Android id has no hyphen: never the renamed slug
                                              **({'BOOTBOX_API_URL': api_url} if not api else {}), **({'APP_UPDATE_FEED': a.update_url} if a.update_url else {})})
    if web and not api:
        set_env(at('web', '.env.example'), {'VITE_API_URL': api_url})
    for part, values in scheme_settings(parts, scheme or '').items():
        write(at(part, '.env.example'), with_settings(open(at(part, '.env.example')).read(), values))
    # the product's default accent, the same in each part's own brand/brand.json (the API's for a new organization, each
    # app's for its first paint); npm run brand in each app then paints its tokens into brand/brand.css and the boot curtain
    for part in parts:
        brand_json = at(part, 'brand', 'brand.json')
        current = json.load(open(brand_json)) if os.path.isfile(brand_json) else {}
        write(brand_json, json.dumps({**current, 'accent': accent}, indent=2) + '\n')
    for part, src_dir in (('web', 'src'), ('phone', 'ui/src')):
        if part in parts:
            if not api:  # the adapter to the other server starts as a stub
                write(at(part, src_dir, 'backend/index.ts'), fill(open(os.path.join(HERE, 'templates', part, 'backend.ts'), encoding='utf-8').read(), fills))

    if terms:  # its English words; its Swahili is the developer's to add (Swahili left out keeps the platform's)
        words = json.dumps({'terms': terms, 'messages': {}}, indent=2, ensure_ascii=False) + '\n'
        if api:
            write(at('api', 'lang', 'product', 'en.json'), words)
        for part, src_dir in (('web', 'src'), ('phone', 'ui/src')):
            if part in parts:
                write(at(part, src_dir, 'product', 'words', 'en.json'), words)

    if languages:  # the same list in each part
        for part, path in (('api', ('lang', 'product')), ('web', ('src', 'product')), ('phone', ('ui', 'src', 'product'))):
            if part in parts:
                write(at(part, *path, 'languages.json'), json.dumps(languages) + '\n')

    if a.address:
        for part, path in (('web', ('src', 'product')), ('phone', ('ui', 'src', 'product'))):
            if part in parts:
                write(at(part, *path, 'settings.json'), json.dumps({'address': a.address}, indent=2) + '\n')

    if a.mark:
        for part in ('web', 'phone'):
            if part in parts:
                shutil.copy2(a.mark, at(part, 'brand', 'mark.svg'))

    product = {'name': name, 'slug': slug, 'parts': list(parts)}
    product.update({'shape': s for s, set_ in SHAPES.items() if set_ == parts})
    product['accent'] = accent
    product.update({'app_id': app_id, 'scheme': scheme, 'data_mode': data_mode} if phone else {})
    product.update({'modules': switches} if api else {'api_url': api_url})
    json.dump(product, open(os.path.join(to, 'product.json'), 'w'), indent=2)
    added = add_plugins(to, product, plugin_specs, a.plugin_part) if plugin_specs else []
    kit = json.load(open(os.path.join(ROOT, 'kit.json')))
    kit = bootbox_record({**kit, 'name': slug}, commit)
    json.dump(kit, open(os.path.join(to, 'kit.json'), 'w'), indent=2)
    write_file_list(to, placed, parts)  # Bootbox's files as copied; what the generator writes after (the product's words) is its own

    module_dirs = ', '.join(f'`{d}`' for part, d in (('api', 'api/app/Modules/Custom/'), ('web', 'web/src/modules/'), ('phone', 'phone/ui/src/modules/')) if part in parts)
    own = {**fills, 'commit': commit[:12], 'kit_version': kit.get('kit_version', ''), 'data_mode': data_mode or '', 'module_dirs': module_dirs, 'commands': commands_table(parts[0]) if single else ''}
    own.update({'PRODUCT_NAME': name, 'date': datetime.date.today().isoformat()})  # the kit's templates say PRODUCT_NAME
    own['flow'] = fill(open(os.path.join(HERE, 'templates', 'flow.md'), encoding='utf-8').read(), own)
    for template in ('README.md', 'CLAUDE.md'):
        text = open(os.path.join(HERE, 'templates', *((parts[0],) if single else ()), template), encoding='utf-8').read()
        write(os.path.join(to, template), tagged(fill(text, own), parts))
    write_records(to, own)

    broken = broken_identifiers(to, name)
    if broken:
        sys.exit('The product name landed inside code identifiers in: ' + ', '.join(broken))

    subprocess.call(['git', 'init', '-q', '-b', 'main'], cwd=to)
    print(f'\n{name} is ready in {to} ({", ".join(parts)}).')
    print('Next:')
    if api:
        cd = '' if single else 'cd api && '
        print(f'  {cd}composer install && cp .env.example .env && php artisan key:generate')
        print('  php artisan db:migrate --fresh && php artisan db:seed && php artisan test')
    if web:
        print(f'  {"" if single else "cd web && "}npm ci && npm run dev' + ('' if api else f'   (VITE_API_URL={api_url})'))
    if phone:
        cd = '' if single else 'cd phone && '
        print(f'  {cd}npm run setup && npm run check && npm run test:shell')
    print('Run it: ./start.sh from the root (' + ', '.join(w for part, w in (('api', 'the api with its queue, scheduler and logs'), ('web', 'the web app'), ('phone', "the phone's screens in a browser")) if part in parts) + '; Ctrl+C stops all)')
    if added:
        say_added(added, False)
    if web or phone:
        print('Then draw its icons and paint its default accent: npm run brand in ' + ' and in '.join(('the web app' if p == 'web' else 'the phone app') for p in parts if p in ('web', 'phone')) + ' (after npm ci there, and before its unit tests: one checks the accent)')
    if not api:
        print(f'Then teach the adapter its server ({api_url}): src/backend/index.ts in each app; its modules are written by hand')
    else:
        where = ' and in '.join(d for part, d in (('web', 'web/'), ('phone', 'phone/')) if part in parts)
        print('Add a module: php artisan bootbox:module Tasks --group=Work' + (' --sync' if data_mode == 'sync' else '')
              + (f', then npm run make:module -- tasks in {where}' if where else '') + ' (docs/bootbox/guide/new-module.md)')


if __name__ == '__main__':
    main()
