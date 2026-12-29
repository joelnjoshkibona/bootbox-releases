#!/usr/bin/env python3
"""Bootbox's changes reach a product that is a folder of a larger repository (`git apply` passes over, in silence, a path outside
the folder it runs in), and the help's built files are left to a product that builds its own.
python3 tools/new-product/test/take_test.py"""
import json, os, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, os.path.dirname(HERE))
sys.dont_write_bytecode = True
import new_product as np

FILE = 'api/app/Platform/Modules/ModuleRegistry.php'
PRODUCT = {'name': 'Example Tasks', 'slug': 'example-tasks', 'parts': ['api', 'web', 'phone']}


def git(*args, cwd=np.ROOT, **kw):
    return subprocess.run(['git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', *args], cwd=cwd, check=True, capture_output=True, text=True, **kw).stdout


def expect(true, what):
    if not true:
        sys.exit(f'✗ {what}')


last = git('log', '-1', '--format=%H', '--', FILE).strip()
if not last or subprocess.run(['git', 'rev-parse', '-q', '--verify', f'{last}^'], cwd=np.ROOT, capture_output=True).returncode != 0:
    print('No history here to take a change from: skipped.')
    sys.exit(0)
with tempfile.TemporaryDirectory() as tmp:
    for folder in ('', 'system'):  # at the top of its repository, and in a folder of a larger one
        repo = os.path.join(tmp, folder or 'alone')
        product = os.path.join(repo, folder)
        os.makedirs(product)
        git('init', '-q', '-b', 'main', cwd=repo)
        # the product as it was made from the commit before the change
        for rel in filter(None, git('diff', '--no-renames', '--name-only', f'{last}^', last).split()):
            dst = np.place(rel, tuple(PRODUCT['parts']))
            before = subprocess.run(['git', 'show', f'{last}^:{rel}'], cwd=np.ROOT, capture_output=True)
            if dst is None or before.returncode != 0:
                continue
            os.makedirs(os.path.dirname(os.path.join(product, dst)), exist_ok=True)
            try:
                text = np.rename(before.stdout.decode(), PRODUCT['name'], PRODUCT['slug']).encode()
            except UnicodeDecodeError:
                text = before.stdout
            open(os.path.join(product, dst), 'wb').write(text)
        json.dump(PRODUCT, open(os.path.join(product, 'product.json'), 'w'))
        json.dump({'bootbox_commit': git('rev-parse', f'{last}^').strip()}, open(os.path.join(product, 'kit.json'), 'w'))
        git('add', '-A', cwd=repo)
        git('commit', '-qm', 'start', cwd=repo)
        taken = subprocess.run([sys.executable, os.path.join(HERE, '..', 'new_product.py'), '--take', 'product.json', '--upto', last], cwd=product, capture_output=True, text=True, check=True)
        git('apply', cwd=product, input=taken.stdout)
        want = np.rename(git('show', f'{last}:{FILE}'), PRODUCT['name'], PRODUCT['slug'])
        expect(open(os.path.join(product, FILE), encoding='utf-8').read() == want, f'a change is applied in {folder or "the top"} of the repository')

    # built help: left to a product with the help tool, given to one without
    product = os.path.join(tmp, 'other')
    expect(np.take_built(product, tuple(PRODUCT['parts'])) == {}, 'a product without the help tool takes the built help')
    os.makedirs(os.path.join(product, 'tools', 'help'))
    open(os.path.join(product, 'tools', 'help', 'build.js'), 'w').close()
    expect('api/resources/help/help.json' in np.take_built(product, tuple(PRODUCT['parts'])), 'a product with the help tool builds its own help')
print('✓ Bootbox\'s changes reach a product, in a folder of a larger repository too')
