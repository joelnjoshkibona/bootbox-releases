#!/usr/bin/env python3
"""--migrate leaves a product's own records alone: its tracker, plan, decisions and guide, written since it was made, stay
as the product has them, with no conflict, though each Bootbox commit's generator writes them a little differently.
python3 tools/new-product/test/records_test.py"""
import os, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
TOOL = os.path.join(os.path.dirname(HERE), 'new_product.py')
ROOT = os.path.abspath(os.path.join(HERE, '..', '..', '..'))


def run(*args, cwd=ROOT, check=True):
    done = subprocess.run(args, cwd=cwd, capture_output=True, text=True, stdin=subprocess.DEVNULL)
    if check and done.returncode != 0:
        sys.exit(f'✗ {" ".join(args[:4])} …: {(done.stderr or done.stdout)[-1500:]}')
    return done.stdout


if subprocess.run(['git', 'rev-parse', '-q', '--verify', 'HEAD^'], cwd=ROOT, capture_output=True).returncode != 0:
    print('No earlier commit here to start a product from: skipped.')
    sys.exit(0)
with tempfile.TemporaryDirectory() as tmp:
    old, product = os.path.join(tmp, 'old'), os.path.join(tmp, 'product')
    run('git', 'worktree', 'add', '-q', '--detach', old, 'HEAD^')
    try:
        run(sys.executable, 'tools/new-product/new_product.py', '--name', 'Example Tasks', '--slug', 'example-tasks', '--to', product, '--parts', 'api,web', '--accent', 'blue',
            '--approvals', 'on', '--reports', 'on', '--announcements', 'on', '--phone-releases', 'on', cwd=old)
    finally:
        run('git', 'worktree', 'remove', '--force', old)
    # the product works on: every line of its records is its own by now, and the guide's page is built from them
    records = [os.path.join(product, 'docs', x) for x in ('PROGRESS.md', 'IMPLEMENTATION_PLAN.md', 'DECISIONS.md', 'guide/chapters/00-start-here.md')]
    for file in records:
        text = open(file, encoding='utf-8').read()
        open(file, 'w', encoding='utf-8').write(''.join(f'{line} (ours)\n' if line.strip() else '\n' for line in text.splitlines()))
    run(sys.executable, 'tools/guide/build.py', cwd=product)
    run('git', 'add', '-A', cwd=product)
    run('git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', 'commit', '-qm', 'the product works on', cwd=product)
    report = subprocess.run([sys.executable, TOOL, '--migrate', 'product.json', '--upto', 'HEAD'], cwd=product, capture_output=True, text=True, stdin=subprocess.DEVNULL)
    changed = run('git', 'diff', '--cached', '--name-only', '--', 'docs/PROGRESS.md', 'docs/IMPLEMENTATION_PLAN.md', 'docs/DECISIONS.md', 'docs/guide', cwd=product).split()
    if report.returncode != 0 or 'Conflicts' in report.stdout or changed:
        sys.exit(f"✗ the product's records changed or met a conflict: {', '.join(changed)}\n{(report.stdout + report.stderr)[-1500:]}")
print("✓ A product's own records stay as it has them when it migrates")
