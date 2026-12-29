#!/usr/bin/env python3
"""A change to the phone app (or to what it asks the API) runs the emulator groups that test it, and a file no group names runs
them all: a part is never left untested in silence. A run that is stopped goes on with the group it was in. python3 tools/ci/test/emulator_groups_test.py"""
import fnmatch, glob, importlib.util, os, sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', '..'))
SCRIPT = os.path.join(ROOT, 'phone', 'scripts', 'emulator-tests.py')
if not os.path.isfile(SCRIPT):
    print('No phone app here: nothing to choose.')
    sys.exit(0)
at = importlib.util.spec_from_file_location('emulator_tests', SCRIPT)
emulator = importlib.util.module_from_spec(at)
at.loader.exec_module(emulator)
spec = emulator.load()
every = list(spec['groups'])
bad = []


def expect(files, want):
    got = emulator.groups_for(files, spec)[0]
    if got != want:
        bad.append(f'{files}: {got}, not {want}')


# one part: only its groups
expect(['phone/ui/src/app/lock/LockView.vue'], ['sign-in'])
expect(['phone/ui/src/modules/users/screens/Users.vue'], ['users'])
expect(['api/app/Modules/Kernel/Users/Users/Services/UsersEditService.php'], ['account', 'users'])
expect(['phone/ui/tests/e2e/lock.spec.ts'], ['sign-in'])
expect(['tools/examples/tasks/phone/screens/TasksPage.vue'], ['modules', 'on-the-phone', 'sync'])
# shared code, or a part no group names yet: every group
expect(['phone/ui/src/components/ui/Sheet.vue'], every)
expect(['phone/ui/package-lock.json'], every)
expect(['phone/ui/src/modules/a-new-part/module.ts'], every)
expect(['phone/ui/src/app/lock/LockView.vue', 'phone/composer.lock'], every)
# what the phone's screens never show: none
expect(['web/src/main.ts', 'tools/examples/quotes/example-quotes.spec.ts', 'docs/guide/8-tests.md', 'phone/README.md', 'phone/ui/tests/unit/lock.spec.ts', 'api/app/Modules/Kernel/Users/Users/Tests/UsersTest.php'], [])

# every connected, on-the-phone and sync spec has a group, or is said to have none
for name in sorted(n for n in os.listdir(emulator.E2E) if n.endswith('.spec.ts')):
    if not any(fnmatch.fnmatchcase(name, s) for g in spec['groups'].values() for s in g['specs']) and f'phone/ui/tests/e2e/{name}' not in spec['quiet'] and name != 'sync.spec.ts':
        bad.append(f'{name} is in no group of emulator-groups.yml, nor quiet')
# a path that is gone would leave its group out unnoticed (a product may leave out modules of the API: only Bootbox has them all)
bootbox = os.path.isdir(os.path.join(ROOT, 'tools', 'examples'))
for path in [p for g in spec['groups'].values() for p in g['paths']] + spec['shared'] + spec['quiet']:
    if (path.startswith('phone') or bootbox) and not glob.glob(os.path.join(ROOT, path)):
        bad.append(f'{path} is named in emulator-groups.yml and is not here')

# a run that is stopped goes on where it was: only the group it was in runs again, in an app built again; a failure is never kept
import tempfile
with tempfile.TemporaryDirectory() as tmp:
    progress, calls = os.path.join(tmp, 'progress.json'), []

    def pretend(mode, names, built=False):
        calls.append((tuple(names), built))
        if names == ['b'] and len(calls) == 2:
            raise KeyboardInterrupt  # a merge's checks came first
        return {n: 'failed' if n == 'c' else 'passed' for n in names}
    emulator.run_mode = pretend
    parts = [['a'], ['b'], ['c'], ['a', 'd']]
    try:
        emulator.run_in_parts('connected', parts, progress)
    except KeyboardInterrupt:
        pass
    got = emulator.run_in_parts('connected', parts, progress)
    if calls != [(('a',), False), (('b',), True), (('b',), False), (('c',), True), (('d',), True)]:
        bad.append(f'a stopped run did not go on where it was: {calls}')
    if got != {'a': 'passed', 'b': 'passed', 'c': 'failed', 'd': 'passed'} or ('connected', 'c') in emulator.passed_before(progress):
        bad.append(f'the results of a run in two parts are wrong: {got}')

print('\n'.join('✗ ' + b for b in bad) or '✓ a phone change runs the emulator groups that test it')
sys.exit(1 if bad else 0)
