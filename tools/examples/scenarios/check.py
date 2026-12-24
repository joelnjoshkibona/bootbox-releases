#!/usr/bin/env python3
"""The example product's list of changes (tools/examples/scenarios.json) is whole and true:

- the audit's 72 changes, each once and in order: api 01-28, web 01-25, phone 01-19;
- a clean change names a test that exists (its file holds the test's name), a gap says why;
- every scenario test in the example (`api NN`, `web NN`, `phone NN`) is one the list names.

    python3 tools/examples/scenarios/check.py
"""
import json, os, re, sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..', '..'))
COUNTS = {'api': 28, 'web': 25, 'phone': 19}
EXAMPLE_TESTS = ['tools/examples/scenarios/api/Tests/ScenariosApiTest.php', 'tools/examples/scenarios/web/tests/scenarios.spec.ts', 'tools/examples/scenarios/phone-scenarios.spec.ts']

doc = json.load(open(os.path.join(ROOT, 'tools/examples/scenarios.json')))
problems = []
want = [f'{part} {n:02d}' for part, count in COUNTS.items() for n in range(1, count + 1)]
ids = [c.get('id') for c in doc['changes']]
if ids != want:
    problems.append(f'the changes must be {want[0]} … {want[-1]}, each once and in order; missing {sorted(set(want) - set(ids))}, extra {sorted(set(ids) - set(want))}')
named = set()
for c in doc['changes']:
    where = c.get('id')
    if not c.get('change'):
        problems.append(f'{where}: says no change')
    if c.get('status') == 'gap':
        if not c.get('why'):
            problems.append(f'{where}: a gap says why')
    elif c.get('status') == 'clean':
        check = c.get('check') or {}
        path = os.path.join(ROOT, check.get('file', ''))
        if not check.get('file') or not os.path.isfile(path):
            problems.append(f"{where}: its check's file {check.get('file')!r} does not exist")
        elif not check.get('test') or check['test'] not in open(path, encoding='utf8').read():
            problems.append(f"{where}: {check.get('file')} has no test {check.get('test')!r}")
        else:
            named.add((check['file'], check['test']))
        if not c.get('how'):
            problems.append(f'{where}: says how it is made')
    else:
        problems.append(f"{where}: status is clean or gap, not {c.get('status')!r}")

# a scenario test nobody lists is a change the list forgot
for file in EXAMPLE_TESTS:
    text = open(os.path.join(ROOT, file), encoding='utf8').read()
    for found in re.findall(r"function (test_(?:api|web|phone)_\d\d_)|it\('((?:web|phone) \d\d:)", text):
        name = found[0] or found[1]
        if (file, name) not in named:
            problems.append(f'{file}: the test {name!r} is in no change of the list')

if problems:
    print('✗ tools/examples/scenarios.json:\n  ' + '\n  '.join(problems))
    sys.exit(1)
gaps = [c['id'] for c in doc['changes'] if c['status'] == 'gap']
print(f"✓ The example product's {len(ids)} changes: {len(ids) - len(gaps)} made without editing the platform, each with its test; {len(gaps)} known gaps ({', '.join(gaps)})")
