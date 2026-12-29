#!/usr/bin/env python3
"""Jobs that say `together: true` run at the same time, each with ports of its own, while there is memory; the others run
alone after them; one that fails does not stop the rest. python3 tools/ci/test/together_test.py"""
import os, shutil, subprocess, sys, tempfile

RUN = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'run.py')
tmp = tempfile.mkdtemp(prefix='runner-together-')
repo, seen = os.path.join(tmp, 'work', 'repo'), os.path.join(tmp, 'seen')


def job(name, run, together=True):
    return f'  {name}:\n    name: {name}\n' + ('    together: true\n' if together else '') + f'    steps:\n    - run: |\n        {run}\n'


STEP = 'echo "start {0} $A_PORT" >> "$SEEN"; sleep 2; echo "end {0}" >> "$SEEN"'
JOBS = 'ports:\n  A_PORT: {default: 23417}\njobs:\n' + job('alone', STEP.format('alone'), False) + job('one', STEP.format('one')) + job('two', STEP.format('two')) + job('bad', 'exit 1')


def git(*args):
    subprocess.run(['git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', *args], cwd=repo, check=True, capture_output=True)


def run(memory, **more):
    """The events in order, the output and the exit code, on a machine with this much memory free."""
    if os.path.exists(seen):
        os.remove(seen)
    env = {k: v for k, v in os.environ.items() if k != 'CI_ONE_BY_ONE'} | {'HOME': tmp, 'XDG_CACHE_HOME': tmp, 'CI_RUNS_DIR': os.path.join(tmp, 'runs'), 'SEEN': seen, **more}
    code = f"import sys; sys.path.insert(0, 'tools/ci'); import run; run.free_mb = lambda: {memory}; sys.argv = ['run.py']; sys.exit(run.main())"
    done = subprocess.run([sys.executable, '-c', code], cwd=repo, env=env, capture_output=True, text=True, timeout=60)
    return [line.split() for line in open(seen)], done.stdout + done.stderr, done.returncode


def expect(true, what, events, out):
    if not true:
        sys.exit(f'✗ {what}\n{events}\n{out}')


try:
    os.makedirs(os.path.join(repo, 'tools/ci'))
    shutil.copy2(RUN, os.path.join(repo, 'tools/ci/run.py'))
    open(os.path.join(repo, 'ci.yml'), 'w').write(JOBS)
    git('init', '-q', '-b', 'main')
    git('add', '-A')
    git('commit', '-qm', 'one')

    events, out, code = run(16000)
    said = [e[:2] for e in events]
    expect({e[1] for e in events[:2]} == {'one', 'two'} and all(e[0] == 'start' for e in events[:2]), 'the two did not run at the same time', events, out)
    expect(events[0][2] != events[1][2], 'the two were given the same port', events, out)
    expect(said[-2:] == [['start', 'alone'], ['end', 'alone']], 'the third did not run alone, after them', events, out)
    expect(code == 1 and 'FAILED  bad' in out and out.count('  passed  ') == 3, 'one that failed stopped the rest, or was not said', events, out)
    expect(not os.listdir(os.path.join(tmp, 'test-ports')), 'ports stayed reserved', events, out)
    for memory, more in ((4000, {}), (16000, {'CI_ONE_BY_ONE': '1'})):
        events, out, code = run(memory, **more)
        expect([e[0] for e in events] == ['start', 'end'] * 3, f'they ran at the same time ({memory} MB free, {more})', events, out)
    print('✓ jobs that may run together do while there is memory, each with its own ports, and the others alone')
finally:
    shutil.rmtree(tmp, ignore_errors=True)
