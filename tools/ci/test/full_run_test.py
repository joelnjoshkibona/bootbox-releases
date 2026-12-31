#!/usr/bin/env python3
"""The full run never holds up a merge: when --changed starts, the full run stops its step, waits, does it again, and goes
on after a failure, whose log it keeps. A stopped step leaves no server running. It also stops, and does the step again, when memory runs short, and goes on with the newest code when main moves. python3 tools/ci/test/full_run_test.py"""
import os, shutil, subprocess, sys, tempfile, time

HERE = os.path.dirname(os.path.abspath(__file__))
tmp = tempfile.mkdtemp(prefix='full-run-')
repo, seen = os.path.join(tmp, 'work', 'repo'), os.path.join(tmp, 'seen')
env = {**os.environ, 'HOME': tmp, 'CI_RUNS_DIR': os.path.join(tmp, 'runs'), 'SEEN': seen, 'SERVERS': os.path.join(tmp, 'servers'), 'ANDROID_HOME': '', 'ANDROID_SDK_ROOT': ''}
JOBS = '''jobs:
  slow:
    paths: [slow]
    steps:
    - run: setsid sleep 7654 & echo $! >> "$SERVERS"; echo slow-start >> "$SEEN"; sleep 4; echo slow-end >> "$SEEN"
  broken:
    paths: [broken]
    steps:
    - run: echo why-it-failed; false
  last:
    paths: [last]
    steps:
    - run: echo last-start >> "$SEEN"; sleep 1; echo last-end >> "$SEEN"
'''


def git(*args, cwd=repo):
    subprocess.run(['git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', *args], cwd=cwd, check=True, capture_output=True)


def lines():
    return open(seen).read().split() if os.path.exists(seen) else []


full = None
try:
    os.makedirs(os.path.join(repo, 'tools/ci'))
    for name in ('run.py', 'full.py'):
        shutil.copy2(os.path.join(HERE, '..', name), os.path.join(repo, 'tools/ci', name))
    open(os.path.join(repo, 'ci.yml'), 'w').write(JOBS)
    git('init', '-q', '-b', 'main')
    git('add', '-A')
    git('commit', '-qm', 'one')
    git('update-ref', 'refs/remotes/origin/main', 'HEAD')
    git('checkout', '-qb', 'change')
    open(os.path.join(repo, 'last'), 'w').write('x')
    git('add', '-A')
    git('commit', '-qm', 'two')
    # a small machine still runs these tiny steps
    code = "import sys; sys.path.insert(0, 'tools/ci'); import full; full.STEP_MB = 0; sys.argv = ['full.py', '--ref', 'main']; sys.exit(full.main())"
    full = subprocess.Popen([sys.executable, '-c', code], cwd=repo, env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    until = time.time() + 20
    while 'slow-start' not in lines() and time.time() < until:
        time.sleep(0.1)
    merge = subprocess.run([sys.executable, 'tools/ci/run.py', '--changed'], cwd=repo, env=env, capture_output=True, text=True)
    out = full.communicate(timeout=60)[0]
    told = f'{lines()}\n{merge.stdout}{merge.stderr}\n{out}'
    if merge.returncode != 0 or 'steps aside' not in merge.stdout:
        sys.exit(f'✗ the merge\'s checks did not go first\n{told}')
    if lines() != ['slow-start', 'last-start', 'last-end', 'slow-start', 'slow-end', 'last-start', 'last-end']:
        sys.exit(f'✗ the step was not stopped for the merge and done again after it\n{told}')
    if full.returncode != 1 or 'FAILED broken' not in out or 'passed last' not in out:
        sys.exit(f'✗ a failed step is not said, or ended the run\n{told}')
    left = [n for n in os.listdir(os.path.join(tmp, 'work', '.full-run')) if n != 'full' and '-broken-' not in n]
    if left or os.listdir(os.path.join(tmp, 'runs', 'first')):
        sys.exit(f'✗ something was left behind: {left}\n{told}')
    # a test server is a session of its own (as Playwright starts one): it goes with its step all the same
    alive = [p for p in open(env['SERVERS']).read().split() if os.path.exists(f'/proc/{p}')]
    if alive:
        sys.exit(f'✗ a stopped step left its server running: {alive}')
    kept = os.path.join(tmp, 'runs', 'full-run', 'broken-failed.log')
    if not os.path.exists(kept) or 'why-it-failed' not in open(kept).read() or 'broken-failed.log' not in out:
        sys.exit(f'✗ the log of a failed step is not kept\n{told}')
    # memory runs short during a step: it stops, waits until there is enough, and runs again
    memory = os.path.join(tmp, 'memory')
    open(memory, 'w').write('9000')
    os.remove(seen)
    code = (f"import sys; sys.path.insert(0, 'tools/ci'); import full; full.LOW_FOR = 1; full.free_mb = lambda: int(open({memory!r}).read() or 9000); "
            "sys.argv = ['full.py', '--ref', 'main', '--again']; sys.exit(full.main())")
    full = subprocess.Popen([sys.executable, '-c', code], cwd=repo, env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    until = time.time() + 20
    while 'slow-start' not in lines() and time.time() < until:
        time.sleep(0.1)
    open(memory, 'w').write('900')
    time.sleep(3)
    waited = lines()
    open(memory, 'w').write('9000')
    out = full.communicate(timeout=60)[0]
    if waited != ['slow-start'] or lines() != ['slow-start', 'slow-start', 'slow-end', 'last-start', 'last-end'] or 'slow stopped: less than' not in out:
        sys.exit(f'✗ a step did not stop while memory was short and run again after\n{waited} {lines()}\n{out}')
    # main moves during the first step: what has not run yet goes first on the new code, then the earlier step again
    os.remove(seen)
    code = "import sys; sys.path.insert(0, 'tools/ci'); import full; full.STEP_MB = 0; sys.argv = ['full.py', '--again']; sys.exit(full.main())"
    full = subprocess.Popen([sys.executable, '-c', code], cwd=repo, env=env, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True)
    until = time.time() + 20
    while 'slow-start' not in lines() and time.time() < until:
        time.sleep(0.1)
    git('update-ref', 'refs/remotes/origin/main', 'change')
    out = full.communicate(timeout=60)[0]
    if lines() != ['slow-start', 'slow-end', 'last-start', 'last-end', 'slow-start', 'slow-end'] or 'main moved' not in out:
        sys.exit(f'✗ the run did not go on with the newest code\n{lines()}\n{out}')
    print('✓ the full run steps aside for a merge, does its step again, goes on after a failure, waits when memory runs short, and moves on with main')
finally:
    if full and full.poll() is None:
        full.kill()
    for p in open(env['SERVERS']).read().split() if os.path.exists(env['SERVERS']) else []:
        if os.path.exists(f'/proc/{p}') and os.readlink(f'/proc/{p}/cwd').startswith(tmp):
            os.kill(int(p), 9)
    shutil.rmtree(tmp, ignore_errors=True)
