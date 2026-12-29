#!/usr/bin/env python3
"""The runner finds a product's jobs where the product is a folder of a larger repository, and --changed runs those its
own files touch: never the larger repository's jobs, and never none. python3 tools/ci/test/folder_test.py"""
import os, shutil, subprocess, sys, tempfile

RUN = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'run.py')
JOB = 'jobs:\n  {0}:\n    name: {0}\n{1}    steps:\n    - run: test "$(basename "$PWD")" = {2}\n'
tmp = tempfile.mkdtemp(prefix='runner-folder-')
repo = os.path.join(tmp, 'larger')


def write(path, text):
    os.makedirs(os.path.dirname(os.path.join(repo, path)), exist_ok=True)
    open(os.path.join(repo, path), 'w').write(text)


def git(*args):
    subprocess.run(['git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', *args], cwd=repo, check=True, capture_output=True)


def run(runner, *args):
    env = {**os.environ, 'HOME': tmp, 'XDG_CACHE_HOME': tmp}
    done = subprocess.run([sys.executable, os.path.join(repo, runner), *args], cwd=repo, env=env, capture_output=True, text=True)
    return done.returncode, done.stdout + done.stderr


def expect(true, what, out):
    if not true:
        sys.exit(f'✗ {what}\n{out}')


try:
    # a product of the api and the web without root jobs of its own, beside other work that has a ci.yml at the top
    write('ci.yml', JOB.format('larger', '', 'larger'))
    write('system/tools/ci/run.py', open(RUN).read())
    write('system/api/scripts/ci.py', open(RUN).read())
    write('system/api/ci.yml', JOB.format('api', '    paths: [., /kit.json]\n', 'api'))
    write('system/web/ci.yml', JOB.format('web', '', 'web'))
    write('system/docs/ci.yml', JOB.format('guide', '    paths: [/]\n', 'docs'))
    git('init', '-q', '-b', 'main')
    git('add', '-A')
    git('commit', '-qm', 'start')

    code, out = run('system/tools/ci/run.py', '--list')
    expect(code == 0 and [line.split()[0] for line in out.splitlines() if not line.startswith('Note:')] == ['api', 'guide', 'web'], "the product's jobs, not the larger repository's", out)

    write('system/kit.json', '{}')
    git('add', '-A')
    git('commit', '-qm', 'kit')
    for runner, jobs in (('system/tools/ci/run.py', 'api, guide'), ('system/api/scripts/ci.py', 'api')):
        code, out = run(runner, '--changed', '--base', 'HEAD~1')
        expect(code == 0 and f'Runs: {jobs}.' in out and 'All green.' in out, f'{runner} --changed runs {jobs} for a file at the product\'s root', out)

    write('notes.txt', 'other work')
    git('add', '-A')
    git('commit', '-qm', 'other work')
    code, out = run('system/tools/ci/run.py', '--changed', '--base', 'HEAD~1')
    expect(code == 0 and 'Runs: nothing.' in out, "nothing for the larger repository's own files", out)
    print("✓ a product in a folder of a larger repository runs its own jobs")
finally:
    shutil.rmtree(tmp)
