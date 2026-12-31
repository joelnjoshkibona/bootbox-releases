#!/usr/bin/env python3
"""The full run on a real phone: only the one TEST_PHONE names, with an app id of its own (the product's app there keeps its
data), its screen setting put back; a phone that goes away is not a failed test, and without it no other phone is touched.
adb is a stand-in here. python3 tools/ci/test/full_run_phone_test.py"""
import os, shutil, subprocess, sys, tempfile

HERE = os.path.dirname(os.path.abspath(__file__))
tmp = tempfile.mkdtemp(prefix='full-run-phone-')
repo, sdk = os.path.join(tmp, 'work', 'repo'), os.path.join(tmp, 'sdk')
at = lambda name: os.path.join(tmp, name)  # noqa: E731
env = {**os.environ, 'HOME': tmp, 'CI_RUNS_DIR': at('runs'), 'T': tmp, 'ANDROID_HOME': sdk, 'TEST_PHONE': 'Till'}
ADB = '''#!/usr/bin/env bash
echo "$*" >> "$T/asked"
if [ "$1" = devices ]; then echo "List of devices attached"; cat "$T/devices"; exit; fi
grep -q "^$2 " "$T/devices" || exit 1
case "$*" in *boot_completed*) echo 1;; *"settings get global"*) echo 3;; *"settings get system"*) echo 60000;; esac
'''
CHECK = '''[ "$1" = --phone ] || exit 0
echo "$ANDROID_SERIAL $(grep APP_ID phone/.env)" >> "$T/tried"
[ ! -e "$T/goes" ] || { : > "$T/devices"; exit 1; }
'''
FILES = {'ci.yml': 'jobs:\n  none:\n    paths: [none]\n    steps:\n    - run: "true"\n', 'tools/examples/check.sh': CHECK,
         'phone/ui/tests/e2e/emulator-groups.yml': 'groups:\n  users: {mode: connected}\n', '.gitignore': '.env\n', 'phone/.env': 'NATIVEPHP_APP_ID=org.example.shop\n'}


def run(devices, goes=False):
    """What the run says, on which phone it tried which app, and what adb was asked."""
    for name in ('asked', 'tried', 'goes'):
        if os.path.exists(at(name)):
            os.remove(at(name))
    open(at('devices'), 'w').write(devices)
    if goes:
        open(at('goes'), 'w').close()
    code = "import sys; sys.path.insert(0, 'tools/ci'); import full; full.STEP_MB = full.EMULATOR_MB = 0; sys.argv = ['full.py', '--ref', 'main', '--again']; sys.exit(full.main())"
    done = subprocess.run([sys.executable, '-c', code], cwd=repo, env=env, capture_output=True, text=True, timeout=50)
    read = lambda name: open(at(name)).read() if os.path.exists(at(name)) else ''  # noqa: E731
    return done.returncode, done.stdout + done.stderr, read('tried'), read('asked')


try:
    for name in ('run.py', 'full.py'):
        os.makedirs(os.path.join(repo, 'tools/ci'), exist_ok=True)
        shutil.copy2(os.path.join(HERE, '..', name), os.path.join(repo, 'tools/ci', name))
    for name, text in FILES.items():
        os.makedirs(os.path.dirname(os.path.join(repo, name)), exist_ok=True)
        open(os.path.join(repo, name), 'w').write(text)
    os.makedirs(os.path.join(sdk, 'platform-tools'))
    open(os.path.join(sdk, 'platform-tools/adb'), 'w').write(ADB)
    os.chmod(os.path.join(sdk, 'platform-tools/adb'), 0o755)
    for args in (['init', '-q', '-b', 'main'], ['add', '-A'], ['commit', '-qm', 'one']):
        subprocess.run(['git', '-c', 'user.name=Test', '-c', 'user.email=t@example.test', *args], cwd=repo, check=True, capture_output=True)
    own, till = 'OWN123 device model:Own\n', '10.0.0.5:4000 device product:T model:Till device:T\n'

    code, out, tried, asked = run(own + till)
    if code != 0 or tried != '10.0.0.5:4000 NATIVEPHP_APP_ID=org.example.shoptest\n':
        sys.exit(f'✗ the named phone was not used, or not with an app id of its own\n{tried}\n{out}')
    put = [line.split('settings put ')[1] for line in asked.splitlines() if 'settings put ' in line]
    if put[-2:] != ['global stay_on_while_plugged_in 3', 'system screen_off_timeout 60000'] or len(put) != 4 or 'OWN123' in asked:
        sys.exit(f'✗ the phone\'s screen setting was not put back, or another phone was touched\n{asked}')
    if open(os.path.join(repo, 'phone/.env')).read() != FILES['phone/.env']:
        sys.exit('✗ the checkout\'s own phone/.env changed')
    code, out, tried, asked = run(own + till, goes=True)
    if 'emulator-connected stopped: Till is no longer connected' not in out or tried.count('\n') != 1:
        sys.exit(f'✗ a phone that went away was taken for a failed test\n{tried}\n{out}')
    code, out, tried, asked = run(own)
    if code != 1 or tried or 'OWN123' in asked or 'Till is not connected' not in out:
        sys.exit(f'✗ without the named phone another one was used\n{tried}\n{asked}\n{out}')
    print('✓ the full run uses only the phone it is told, beside the product\'s own app there, and not one that went away')
finally:
    shutil.rmtree(tmp, ignore_errors=True)
