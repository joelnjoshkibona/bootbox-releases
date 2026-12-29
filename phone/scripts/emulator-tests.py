#!/usr/bin/env python3
"""The phone app's tests on the emulator, by group (ui/tests/e2e/emulator-groups.yml says which specs and which files are whose):

    python3 scripts/emulator-tests.py                 every group
    ... sign-in users                                 only these groups;  --list names them
    ... --changed [--base <commit>]                   only the groups the branch's changes touch (default base: the remote's
                                                      main branch); a shared file runs them all, a change of comments none
    ... --failed                                      only the spec files that failed the last time they ran
    ... --plan                                        with any of these: print the groups and stop

The app is built once per data mode and its groups run one after another (one emulator holds one app). A failure never ends
the run: the other specs and modes still run, and the summary names each group. What failed is kept in
~/.cache/bootbox-emulator until it passes, for --failed. Like the other checks, --changed compares commits: commit first.

EMULATOR_PROGRESS names a file that keeps what has passed, for a run that may be stopped (the full run, tools/ci/full.py):
the groups then run one by one in the app built once, and the same command started again leaves out what passed.
"""
import argparse, fnmatch, glob, json, os, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
sys.dont_write_bytecode = True  # no __pycache__ beside the scripts
import ci  # the checks' runner (scripts/ci.py): the main branch, and what is only a comment
import yaml

PHONE = os.path.dirname(HERE)
E2E = os.path.join(PHONE, 'ui', 'tests', 'e2e')
MODES = ['connected', 'phone', 'sync']


def git(*args):
    return subprocess.check_output(['git', *args], cwd=PHONE, text=True).strip()


def load():
    with open(os.path.join(E2E, 'emulator-groups.yml')) as f:
        return yaml.safe_load(f)


def specs_of(group):
    """The group's spec files that are here."""
    return sorted({os.path.basename(p) for name in group['specs'] for p in glob.glob(os.path.join(E2E, name))})


def under(path, places):
    """Whether the file is one of these places, or in one of them."""
    return any(path == p or path.startswith(p + '/') or fnmatch.fnmatchcase(path, p) or fnmatch.fnmatchcase(path, p + '/*') for p in places)


def groups_for(files, spec):
    """The groups these changed files run (paths from the product's root, the phone app's folder as phone/), and why all of them."""
    groups, chosen = spec['groups'], set()
    for f in files:
        name = os.path.basename(f)
        if f.startswith('phone/ui/tests/e2e/') and name.endswith('.spec.ts'):
            own = {k for k, g in groups.items() if any(fnmatch.fnmatchcase(name, s) for s in g['specs'])}
            if own or under(f, spec['quiet']):
                chosen |= own
                continue
        if f.endswith('.md') or '/Tests/' in f or under(f, spec['quiet']):
            continue
        own = {k for k, g in groups.items() if under(f, g['paths'])}
        if own:
            chosen |= own
        elif under(f, spec['shared']):
            return list(groups), f
    return [k for k in groups if k in chosen], None


def changed_files(base):
    """The branch's changed files, without those whose change is only comments or layout."""
    root, product = git('rev-parse', '--show-toplevel'), os.path.dirname(PHONE)
    out = []
    listed = subprocess.check_output(['git', 'diff', '--name-only', '--no-renames', '-z', f'{base}...HEAD'], cwd=root, text=True)
    for f in filter(None, listed.split('\0')):
        if ci.only_comments(f, base, 'HEAD'):
            continue
        full = os.path.join(root, f)
        inside = os.path.relpath(full, PHONE)
        out.append(os.path.relpath(full, product) if inside.startswith('..') else os.path.join('phone', inside))
    return out


def kept():
    """Where the failures are kept: one file per repository, shared by its worktrees."""
    folder = os.path.join(os.environ.get('XDG_CACHE_HOME') or os.path.expanduser('~/.cache'), 'bootbox-emulator')
    os.makedirs(folder, exist_ok=True)
    common = os.path.realpath(os.path.join(PHONE, git('rev-parse', '--git-common-dir')))
    return os.path.join(folder, 'failed-' + common.strip('/').replace('/', '-') + '.json')


def failures():
    try:
        with open(kept()) as f:
            return {(mode, name) for mode, name in json.load(f)}
    except (OSError, ValueError):
        return set()


def results(report):
    """Each spec file of a Playwright JSON report: passed, failed or skipped."""
    out = {}

    def walk(suite):
        for s in suite.get('specs', []):
            states = [t.get('status') for t in s.get('tests', [])]
            now = 'failed' if not s.get('ok') else 'skipped' if states and all(x == 'skipped' for x in states) else 'passed'
            name, order = os.path.basename(s['file']), ['skipped', 'passed', 'failed']
            out[name] = max(out.get(name, 'skipped'), now, key=order.index)
        for inner in suite.get('suites', []):
            walk(inner)
    for suite in report.get('suites', []):
        walk(suite)
    return out


def run_mode(mode, names, built=False):
    """Runs these spec files in the app built for the mode (built: already on the emulator); each one's result (a spec with none did
    not run: failed)."""
    with tempfile.TemporaryDirectory() as tmp:
        report = os.path.join(tmp, 'report.json')
        env = {**os.environ, 'E2E_DATA_MODE': mode, 'PLAYWRIGHT_JSON_OUTPUT_NAME': report, **({'E2E_SKIP_BUILD': '1'} if built else {})}
        # a name is a pattern for Playwright: whole names only (help.spec.ts, never a longer one that ends in it)
        code = subprocess.call(['npx', 'playwright', 'test', '-c', 'tests/e2e/playwright.emulator.config.ts', '--reporter=list,json',
                                *('/' + n.replace('.', r'\.') + '$' for n in names)], cwd=os.path.join(PHONE, 'ui'), env=env)
        try:
            with open(report) as f:
                got = results(json.load(f))
        except (OSError, ValueError):
            got = {}
    out = {n: got.get(n, 'failed') for n in names}
    if code != 0 and 'failed' not in out.values():  # it stopped outside a test
        out = {n: 'failed' for n in names}
    return out


def passed_before(path):
    """{(mode, spec): result} of a run that was stopped: what need not run again."""
    try:
        with open(path) as f:
            return {(mode, name): result for mode, name, result in json.load(f)}
    except (OSError, ValueError, TypeError):
        return {}


def run_in_parts(mode, parts, path):
    """The mode's groups one by one, in the app built once, each kept in the file as soon as it has run; those kept are left out."""
    done, out, built = passed_before(path), {}, False
    for names in parts:
        out.update({n: done[(mode, n)] for n in names if (mode, n) in done})
        left = [n for n in names if n not in out]
        if not left:
            continue
        got = run_mode(mode, left, built)
        built = True
        out.update(got)
        done.update({(mode, n): r for n, r in got.items() if r != 'failed'})
        with open(path + '.new', 'w') as f:
            json.dump(sorted([m, n, r] for (m, n), r in done.items()), f)
        os.replace(path + '.new', path)
    return out


def main():
    p = argparse.ArgumentParser(description='The phone app\'s tests on the emulator, by group')
    p.add_argument('groups', nargs='*')
    p.add_argument('--changed', action='store_true')
    p.add_argument('--base')
    p.add_argument('--failed', action='store_true')
    p.add_argument('--list', action='store_true')
    p.add_argument('--plan', action='store_true')
    a = p.parse_args()
    spec = load()
    groups = spec['groups']
    if a.list:
        for key, g in groups.items():
            print(f'{key:14} {g["name"]} ({g["mode"]})')
        return 0
    if sum(map(bool, [a.groups, a.changed, a.failed])) > 1:
        sys.exit('Name the groups, or say --changed, or --failed: one of them')
    unknown = [g for g in a.groups if g not in groups]
    if unknown:
        sys.exit(f'No such group: {", ".join(unknown)} (--list names them)')

    chosen = a.groups or list(groups)
    if a.changed:
        base = a.base or os.environ.get('CI_BASE') or ci.main_branch()
        if not base:
            print('No main branch of a remote to compare with: every group runs.', file=sys.stderr)
        else:
            files = changed_files(base)
            chosen, shared = groups_for(files, spec)
            why = f' ({shared} is shared by all)' if shared else ''
            print(f'{len(files)} files changed since {base}. Groups: {", ".join(chosen) or "none"}{why}.', file=sys.stderr)
    # every spec to run, by mode; a spec in two groups of one mode runs once
    todo = {m: [] for m in MODES}
    if a.failed:
        for mode, name in sorted(failures()):
            if os.path.exists(os.path.join(E2E, name)):
                todo[mode].append(name)
            else:
                print(f'{name} failed last time and is not here: install the example modules first.', file=sys.stderr)
        chosen = [k for k, g in groups.items() if set(specs_of(g)) & set(todo[g['mode']])] if any(todo.values()) else []
    else:
        for key in chosen:
            here = specs_of(groups[key])
            if not here and not a.plan:
                print(f'{key}: its specs are not here (the example modules bring them).', file=sys.stderr)
            todo[groups[key]['mode']] += [n for n in here if n not in todo[groups[key]['mode']]]
    if a.plan:
        print(' '.join(chosen))
        return 0
    if not any(todo.values()):
        print('Nothing to run on the emulator.')
        return 2 if a.groups or (a.failed and failures()) else 0

    got, before = {}, failures()
    for mode in MODES:
        if not todo[mode]:
            continue
        print(f'\n== on the emulator ({mode}): {" ".join(n.replace(".spec.ts", "") for n in todo[mode])}', flush=True)
        started = time.time()
        progress = os.environ.get('EMULATOR_PROGRESS')
        parts = [[n for n in specs_of(groups[k]) if n in todo[mode]] for k in chosen if groups[k]['mode'] == mode]
        ran = run_in_parts(mode, parts, progress) if progress else run_mode(mode, todo[mode])
        got.update({(mode, n): r for n, r in ran.items()})
        print(f'   {mode}: {(time.time() - started) / 60:.1f} min', flush=True)
        # kept after each mode, so a run that is stopped has still said what failed
        failed = {k for k, r in got.items() if r == 'failed'} | {k for k in before if k not in got}
        with open(kept(), 'w') as f:
            json.dump(sorted(failed), f)

    print('\nOn the emulator')
    for key in chosen:
        mine = {n: got[(groups[key]['mode'], n)] for n in specs_of(groups[key]) if (groups[key]['mode'], n) in got}
        if mine:
            bad = [n for n, r in mine.items() if r == 'failed']
            word = 'FAILED ' if bad else 'skipped' if all(r == 'skipped' for r in mine.values()) else 'passed '
            print(f'  {word} {key}{": " + ", ".join(bad) if bad else ""}')
    if 'failed' in got.values():
        print('Run only those again, after the fix: the same command with --failed.')
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
