#!/usr/bin/env python3
"""The checks, run on this machine: never on a hosted CI service (no GitHub Actions; 2026-11-25).

    python3 scripts/ci.py                  in a part (composer run ci, npm run ci): that part's jobs, in its ci.yml
    python3 tools/ci/run.py                at the repository's root: the root's jobs (ci.yml) and every part's
    ... api web                            only these jobs;  --list names them
    ... --changed                          only the jobs the branch's changes touch (before merging); all of them daily
    ... --ref <commit> --base <commit>     another commit; what the change checks compare with (default: the remote's main
                                           branch, origin/HEAD, else origin/main or origin/master)

The jobs are in the nearest ci.yml above this file (the part's, or the repository root's), and in each ci.yml one
folder below it (each part's, read from the root). A job's working-directory is relative to the folder of its ci.yml. A job's `paths` say which files
--changed runs it for: folders or files from its ci.yml's folder, or from the product's root with a leading /. Without
`paths`, every file of its ci.yml's folder (a root job: every file).
This file is the same in every part and at the root: a part taken alone keeps its own.

What runs is the commit (--ref, HEAD by default), never uncommitted changes: commit first. Each job gets a fresh
worktree of it beside the repository, with fresh installs, as a CI machine would; its steps run in order with CI=true
and CI_BASE (the commit the change checks compare with), and the job stops at its first failing step. Jobs run one
after another (the end-to-end ones use fixed ports, moved off any already in use here). A failed job's worktree is
kept for a look; a passed one is removed. Logs: ~/.cache/ci-runs/<repository>/<job>.log.
"""
import argparse, os, socket, subprocess, sys, tempfile, time

try:
    import yaml
except ImportError:
    sys.exit('PyYAML is needed: pip install pyyaml (or apt install python3-yaml)')

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = subprocess.check_output(['git', 'rev-parse', '--show-toplevel'], cwd=HERE, text=True).strip()


def home():
    """The folder whose jobs this runs. The root's runner (tools/ci/run.py): the folder that holds tools/, with or without a
    ci.yml of its own. A part's (scripts/ci.py): the nearest folder above it with a ci.yml. Neither has to be the top of the
    repository: a product may be a folder of a larger one."""
    if HERE.endswith(os.path.join(os.sep, 'tools', 'ci')):
        return os.path.dirname(os.path.dirname(HERE))
    at = HERE
    while True:
        if os.path.isfile(os.path.join(at, 'ci.yml')) or os.path.samefile(at, ROOT):
            return at
        at = os.path.dirname(at)


def product_root():
    """The folder a leading / in a job's `paths` means: Bootbox's or the product's own root, relative to the repository's."""
    at = home()
    if os.path.isfile(os.path.join(os.path.dirname(at), 'tools', 'ci', 'run.py')):  # a part beside the root's runner
        at = os.path.dirname(at)
    return os.path.relpath(at, ROOT)


def in_use(port):
    with socket.socket() as s:
        s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try:
            s.bind(('127.0.0.1', port))
            return False
        except OSError:
            return True


# Reservations shared with the tests' own ports.ts and tools/examples/check.sh: a file per port in ~/.cache/test-ports
# holding the process that took it, so two runs started together never pick the same free port.
RESERVED = os.path.join(os.environ.get('XDG_CACHE_HOME') or os.path.expanduser('~/.cache'), 'test-ports')
held = []


def reserve(port):
    os.makedirs(RESERVED, exist_ok=True)
    path = os.path.join(RESERVED, str(port))
    for _ in range(2):
        try:
            fd = os.open(path, os.O_WRONLY | os.O_CREAT | os.O_EXCL)
        except FileExistsError:
            try:
                owner = int(open(path).read().strip() or 0)
            except (OSError, ValueError):
                continue
            try:
                os.kill(owner, 0)
                return False  # its process still runs
            except PermissionError:
                return False
            except (ProcessLookupError, OverflowError, ValueError):
                try:
                    os.remove(path)  # its process is gone
                except FileNotFoundError:
                    pass
                continue
        os.write(fd, str(os.getpid()).encode())
        os.close(fd)
        held.append(path)
        return True
    return False


def release():
    while held:
        try:
            os.remove(held.pop())
        except FileNotFoundError:
            pass


def free_ports(ports):
    """Each declared port variable (a ci.yml's `ports`), moved up by 100 until it and its offsets are reserved for this run
    and free here. A variable already set is used as it is."""
    chosen = {}
    for var, how in ports.items():
        if os.environ.get(var):
            chosen[var] = os.environ[var]
            continue
        port, offsets = int(how['default']), [int(o) for o in how.get('offsets', [0])]
        while True:
            got = [p for p in (port + o for o in offsets) if reserve(p)]
            if len(got) == len(offsets) and not any(in_use(port + o) for o in offsets):
                break
            for p in got:
                held.remove(os.path.join(RESERVED, str(p)))
                os.remove(os.path.join(RESERVED, str(p)))
            port += 100
        if port != int(how['default']):
            print(f'   {var}={port} ({how["default"]} is in use here)', flush=True)
        chosen[var] = str(port)
    return chosen


def specs(ref):
    """Every ci.yml of the commit this runner reads, as (its folder relative to the root, its contents)."""
    folder = os.path.relpath(home(), ROOT)
    folder = '' if folder == '.' else folder + '/'
    tree = subprocess.check_output(['git', 'ls-tree', '-r', '--name-only', ref, '--', folder or '.'], cwd=ROOT, text=True).split()
    found = []
    for path in sorted(tree):
        rest = path[len(folder):]
        if rest == 'ci.yml' or (rest.count('/') == 1 and rest.endswith('/ci.yml')):
            text = subprocess.check_output(['git', 'show', f'{ref}:{path}'], cwd=ROOT, text=True)
            found.append((os.path.dirname(path), yaml.safe_load(text) or {}))
    return found


def touches(folder, job, files):
    """Whether a changed file is one this job checks (its `paths`, its ci.yml, or the runner it starts with)."""
    own = [f'{folder}/ci.yml'.lstrip('/'), os.path.relpath(os.path.abspath(__file__), ROOT)]
    if any(f in own for f in files):
        return True
    for path in job.get('paths') or ['.']:
        at = os.path.normpath(os.path.join(product_root(), path.strip('/')) if path.startswith('/') else os.path.join(folder, path))
        if at in ('', '.') and files or any(f == at or f.startswith(at + '/') for f in files):
            return True
    return False


# --changed leaves out a file whose change is only whitespace or comments: it cannot change what a job checks, unless the
# job reads the comments themselves (`comments: true` in its ci.yml, as the convention tests do). Code is compared without
# its comments by its own language's tools: PHP's tokenizer, TypeScript's printer (TypeScript, JavaScript and a .vue file's
# scripts); Python, shell and YAML lose only whole comment lines, as their indentation means something. Any other file, or
# a tool that is not there, counts every change.
STRIP_TS = r"""
const ts = require(process.argv[1]); const src = require('fs').readFileSync(0, 'utf8');
const kind = process.argv[2] === 'tsx' ? ts.ScriptKind.TSX : ts.ScriptKind.TS;
const file = ts.createSourceFile('x.' + process.argv[2], src, ts.ScriptTarget.Latest, false, kind);
if (file.parseDiagnostics.length) process.exit(3);
process.stdout.write(ts.createPrinter({ removeComments: true }).printFile(file));
"""
STRIP_PHP = r"""
$out = [];
foreach (token_get_all(stream_get_contents(STDIN)) as $t) {
    if (is_array($t) && in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) continue;
    $out[] = is_array($t) ? $t[1] : $t;
}
echo implode(' ', $out);
"""


COMPARED = ('php', 'ts', 'tsx', 'js', 'mjs', 'cjs', 'vue', 'py', 'sh', 'yml', 'yaml')


def typescript():
    """The TypeScript package of the web or the phone interface, when it is installed here."""
    for part in ['web', 'phone/ui', 'ui', '.']:
        found = os.path.join(home(), part, 'node_modules', 'typescript')
        if os.path.isdir(found):
            return found
    return None


def without_comments(path, text):
    """The file's code without comments or layout, or None when it cannot be told apart (then every change counts)."""
    import re
    ext = path.rsplit('.', 1)[-1].lower() if '.' in path else ''
    try:
        if ext == 'php':
            done = subprocess.run(['php', '-r', STRIP_PHP], input=text, capture_output=True, text=True, timeout=30)
            return done.stdout if done.returncode == 0 else None
        if ext in ('ts', 'tsx', 'js', 'mjs', 'cjs', 'vue'):
            ts = typescript()
            if not ts:
                return None
            def printed(src, kind):
                done = subprocess.run(['node', '-e', STRIP_TS, ts, kind], input=src, capture_output=True, text=True, timeout=30)
                return done.stdout if done.returncode == 0 else None
            if ext != 'vue':
                return printed(text, 'tsx' if ext == 'tsx' else 'ts')
            # a .vue file: its scripts printed, the rest without HTML comments and with its spaces evened out
            parts, rest = [], text
            for m in re.finditer(r'(<script\b[^>]*>)(.*?)(</script>)', text, re.S):
                code = printed(m.group(2), 'ts')
                if code is None:
                    return None
                parts.append(m.group(1) + code)
            rest = re.sub(r'<script\b[^>]*>.*?</script>', '', text, flags=re.S)
            rest = re.sub(r'<!--.*?-->', '', rest, flags=re.S)
            return '\n'.join(parts) + '\n' + ' '.join(rest.split())
        if ext in ('py', 'sh', 'yml', 'yaml'):
            lines = [line.rstrip() for line in text.split('\n')]
            return '\n'.join(line for line in lines if line.strip() and not line.lstrip().startswith('#'))
    except (OSError, subprocess.SubprocessError):
        return None
    return None


def only_comments(path, base, ref):
    """Whether the file's change between the two commits is only whitespace or comments."""
    if path.rsplit('.', 1)[-1].lower() not in COMPARED:  # any other file (a picture, a lock file) counts every change
        return False

    def at(commit):
        done = subprocess.run(['git', 'show', f'{commit}:{path}'], cwd=ROOT, capture_output=True, text=True, errors='replace')
        return done.stdout if done.returncode == 0 else None
    before, after = at(base), at(ref)
    if before is None or after is None:  # added or deleted
        return False
    old, new = without_comments(path, before), without_comments(path, after)
    return old is not None and old == new


def main_branch():
    """The remote's main branch, whatever it is called: origin/HEAD, else origin/main or origin/master; None when there is none."""
    head = subprocess.run(['git', 'symbolic-ref', '-q', '--short', 'refs/remotes/origin/HEAD'], cwd=ROOT, capture_output=True, text=True).stdout.strip()
    for name in [head, 'origin/main', 'origin/master']:
        if name and subprocess.run(['git', 'rev-parse', '--verify', '--quiet', f'{name}^{{commit}}'], cwd=ROOT, capture_output=True).returncode == 0:
            return name
    return None


def main():
    p = argparse.ArgumentParser(description='Run the checks here (the jobs in ci.yml)')
    p.add_argument('jobs', nargs='*', help='only these jobs (default: all)')
    p.add_argument('--ref', default='HEAD', help='the commit to check (default: HEAD)')
    p.add_argument('--base', help="what the change checks compare with (default: the remote's main branch)")
    p.add_argument('--changed', action='store_true', help='only the jobs that check what changed since --base')
    p.add_argument('--list', action='store_true', help='list the jobs and stop')
    a = p.parse_args()

    ref = subprocess.run(['git', 'rev-parse', '--verify', '--quiet', f'{a.ref}^{{commit}}'], cwd=ROOT, capture_output=True, text=True).stdout.strip()
    if not ref:
        sys.exit(f'No commit {a.ref} here: the checks run a commit, never uncommitted files (commit first)')
    named = a.base or main_branch()
    found = subprocess.run(['git', 'rev-parse', '--verify', '--quiet', f'{named}^{{commit}}'], cwd=ROOT, capture_output=True, text=True) if named else None
    base = (found.stdout.strip() if found else '') or ref  # a repository not pushed yet has no main branch to compare with
    if base == ref and a.base:
        sys.exit(f'No commit {a.base} here: give --base a branch or commit that exists')
    if base == ref:
        print('Note: no main branch of a remote here (origin/HEAD, origin/main, origin/master); the change checks compare the commit with itself.', flush=True)
    jobs, ports = {}, {}
    for folder, spec in specs(ref):
        ports.update(spec.get('ports') or {})
        for key, job in (spec.get('jobs') or {}).items():
            if key in jobs:
                sys.exit(f'The job "{key}" is in two ci.yml files ({jobs[key][0] or "the root"} and {folder or "the root"}): rename one')
            jobs[key] = (folder, job)
    if not jobs:
        sys.exit(f'No ci.yml with jobs in {a.ref} ({ref[:10]}) here: commit it first')
    if a.list:
        for key, (folder, job) in jobs.items():
            print(f'{key:14} {job.get("name", key)}{f"  ({folder}/ci.yml)" if folder else ""}')
        return 0
    unknown = [j for j in a.jobs if j not in jobs]
    if unknown:
        sys.exit(f'No such job: {", ".join(unknown)} (--list names them)')
    if a.changed and a.jobs:
        sys.exit('Name the jobs or say --changed, not both')
    if a.changed:
        # -z: a name with a space or an accent arrives as it is; --no-renames: a moved file counts in both places
        files = [f for f in subprocess.check_output(['git', 'diff', '--name-only', '--no-renames', '-z', f'{base}...{ref}'], cwd=ROOT, text=True).split('\0') if f]
        quiet = [f for f in files if only_comments(f, base, ref)]
        if quiet:
            print(f'Only whitespace or comments changed in {len(quiet)} of them: {", ".join(quiet[:5])}{" …" if len(quiet) > 5 else ""}.', flush=True)
        loud = [f for f in files if f not in quiet]
        a.jobs = [key for key, (folder, job) in jobs.items() if touches(folder, job, files if job.get('comments') else loud)]
        if base == ref:  # nothing to compare with: what changed is unknown, so every job runs, never none
            a.jobs = list(jobs)
            print('With nothing to compare with, --changed runs every job.', flush=True)
        print(f'{len(files)} files changed. Runs: {", ".join(a.jobs) or "nothing"}. Left for the full run: {", ".join(k for k in jobs if k not in a.jobs) or "nothing"}.', flush=True)
        if not a.jobs:
            return 0
    if subprocess.run(['git', 'status', '--porcelain'], cwd=ROOT, capture_output=True, text=True).stdout.strip() and a.ref == 'HEAD':
        print('Note: uncommitted changes are not checked; this runs the last commit.', flush=True)

    logs = os.path.expanduser(f'~/.cache/ci-runs/{os.path.basename(ROOT)}')
    os.makedirs(logs, exist_ok=True)
    print(f'{os.path.basename(ROOT)} at {ref[:10]}, changes since {base[:10]}; logs in {logs}', flush=True)
    results = []
    for key, (folder, job) in jobs.items():
        if a.jobs and key not in a.jobs:
            continue
        wt = tempfile.mkdtemp(prefix=f'.ci-{key}-', dir=os.path.dirname(ROOT))
        os.rmdir(wt)
        subprocess.check_call(['git', 'worktree', 'add', '-q', '--detach', wt, ref], cwd=ROOT)
        env = {**os.environ, 'CI': 'true', 'CI_BASE': base, 'HEADLESS': 'true', **free_ports(ports),
               **{k: str(v) for k, v in (job.get('env') or {}).items()}}
        started, failed = time.time(), None
        print(f'\n== {key}: {job.get("name", key)}', flush=True)
        with open(os.path.join(logs, f'{key}.log'), 'w') as log:
            for step in job['steps']:
                label = step.get('name') or step['run'].strip().splitlines()[0]
                cwd = os.path.join(wt, folder, step.get('working-directory', job.get('working-directory', '.')))
                log.write(f'\n######## {label}\n')
                log.flush()
                t = time.time()
                rc = subprocess.call(['bash', '-eo', 'pipefail', '-c', step['run']], cwd=cwd, stdout=log, stderr=subprocess.STDOUT,
                                     env={**env, **{k: str(v) for k, v in (step.get('env') or {}).items()}})
                print(f'   {"ok  " if rc == 0 else "FAIL"} {label} ({time.time() - t:.0f}s)', flush=True)
                if rc != 0:
                    failed = label
                    break
        if failed is None:
            subprocess.call(['git', 'worktree', 'remove', '--force', wt], cwd=ROOT)
        else:
            print(f'   the log: {logs}/{key}.log; the worktree is kept: {wt} (git worktree remove --force it after)', flush=True)
        release()
        results.append((key, failed, time.time() - started))

    print('\nSummary')
    for key, failed, secs in results:
        print(f'  {"passed" if failed is None else "FAILED"}  {key} ({secs / 60:.1f} min){f": {failed}" if failed else ""}')
    ok = all(f is None for _, f, _ in results)
    print('All green.' if ok else 'Not green.')
    return 0 if ok else 1


if __name__ == '__main__':
    try:
        sys.exit(main())
    finally:
        release()
