#!/usr/bin/env python3
"""The full run: everything, on the merged code, in a folder of its own, in the background. It never holds up a merge or
a release: when one starts its checks (tools/ci/run.py --changed, release.py tag), the full run stops the step it is in,
frees the memory and the emulator, waits, and does that step again. It does the same when the computer runs short of memory.

    python3 tools/ci/full.py                 the newest merged code (origin/main), and it moves on with it
    python3 tools/ci/full.py --ref v1.7.2    that release, and only that one
    python3 tools/ci/full.py --again         also the steps that already passed for this commit
    python3 tools/ci/full.py --no-phone      all but the phone app on the emulator
    python3 tools/ci/full.py --status        what the last one did, or is doing

The steps: every job of ci.yml, the example product (tools/examples/check.sh --no-phone), parts.sh, migrate.sh, then the
phone app on the emulator, one step per data mode. When main moves during the run, the rest runs on the new code: first the
steps that have not passed yet, so a busy day never keeps the last ones from running, then the earlier ones again. A failed step does not end the run. Started again on the same commit,
it goes on with what has not passed; on the emulator that is by group, so a pause costs one group. The folder is .full-run
beside the repository; the logs are in ~/.cache/ci-runs/full-run,
a failed step's as <step>-failed.log.

The emulator needs ANDROID_HOME (or ANDROID_SDK_ROOT); EMULATOR_AVD names the device (default: the one with the newest Android).
TEST_PHONE names a real phone (its model, or its address or serial in `adb devices`): the phone app is then tried on it whenever
it is connected, over USB or Wi-Fi, and on the emulator when it is not. No other phone is ever used. The app under test has an
id of its own (the product's with "test" after it), so the product's app on that phone, and its data, stay as they are.
"""
import argparse, fcntl, json, os, re, shutil, signal, socket, subprocess, sys, time

import yaml

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
from run import CACHE, first_in_line  # noqa: E402

ROOT = subprocess.check_output(['git', 'rev-parse', '--show-toplevel'], cwd=HERE, text=True).strip()
AREA = os.environ.get('FULL_RUN_DIR') or os.path.join(os.path.dirname(ROOT), '.full-run')
TREE = os.path.join(AREA, 'full')
LOGS, STATE = os.path.join(CACHE, 'full-run'), os.path.join(CACHE, 'full-state.json')
MARK = os.path.join(CACHE, 'full-step')  # there while a step runs: a merge's checks wait until it is gone
DEPS = ('api/vendor', 'web/node_modules', 'phone/vendor', 'phone/ui/node_modules', 'node_modules')
STEP_MB, EMULATOR_MB = 6000, 9500  # free memory a step needs, and one with the emulator (building the app takes 9 GB with it, the tests 6)
PHONE_MB = 3072  # the emulated phone's own memory, whatever its device says (Android Studio gives a new one up to 6 GB)
LOW_MB, LOW_FOR = 1500, 8  # less than this free for so many seconds: the step stops and waits, before the system stops things
SERIAL_PORT = 5554
# a real phone's screen stays on while the tests touch it, on its charger or not: with it off the app stops drawing
SCREEN_ON = {('global', 'stay_on_while_plugged_in'): '7', ('system', 'screen_off_timeout'): '1800000'}


def say(text):
    print(f'{time.strftime("%H:%M")} {text}', flush=True)


def free_mb():
    for line in open('/proc/meminfo') if os.path.exists('/proc/meminfo') else []:
        if line.startswith('MemAvailable:'):
            return int(line.split()[1]) // 1024
    return EMULATOR_MB


class Emulator:
    """The Android emulator, started for the phone steps and stopped whenever the full run steps aside; or the real phone
    TEST_PHONE names, while it is connected."""

    def __init__(self):
        sdk = os.environ.get('ANDROID_HOME') or os.environ.get('ANDROID_SDK_ROOT') or ''
        self.adb, self.bin = os.path.join(sdk, 'platform-tools', 'adb'), os.path.join(sdk, 'emulator', 'emulator')
        self.wanted, self.phone, self.awake, self.said = os.environ.get('TEST_PHONE', ''), None, None, None
        self.there = bool(sdk) and os.path.exists(self.adb) and (os.path.exists(self.bin) or bool(self.wanted))
        self.serial, self.process = f'emulator-{SERIAL_PORT}', None
        self.env = {'ANDROID_HOME': sdk, 'ANDROID_SDK_ROOT': sdk, 'ANDROID_SERIAL': self.serial, 'PATH': f'{os.path.dirname(self.adb)}:{os.environ["PATH"]}'}

    def look(self):
        """Uses the phone TEST_PHONE names when it is connected, else the emulator. Says which when that changes."""
        if not self.wanted:
            return
        try:
            listed = subprocess.run([self.adb, 'devices', '-l'], capture_output=True, text=True, timeout=10, stdin=subprocess.DEVNULL).stdout
        except subprocess.TimeoutExpired:
            listed = ''
        rows = [line.split() for line in listed.splitlines()[1:]]
        found = next((r[0] for r in rows if len(r) > 1 and r[1] == 'device' and (r[0] == self.wanted or f'model:{self.wanted}' in r)), None)
        words = f'the phone app is tried on {self.wanted} ({found})' if found else f'{self.wanted} is not connected: the phone app is tried on the emulator'
        if words != self.said:
            say(words)
        if found != self.phone:
            self.stop()
        self.said, self.phone, self.serial = words, found, found or f'emulator-{SERIAL_PORT}'
        self.env['ANDROID_SERIAL'] = self.serial

    def lost(self):
        """Whether the phone went away during a step: what failed then says nothing about the app."""
        return bool(self.phone) and not self.up()

    def ask(self, *args):
        try:
            return subprocess.run([self.adb, '-s', self.serial, *args], capture_output=True, text=True, timeout=5, stdin=subprocess.DEVNULL).stdout.strip()
        except subprocess.TimeoutExpired:
            return ''

    def up(self):
        return self.ask('shell', 'getprop', 'sys.boot_completed') == '1'

    def newest(self):
        """The device with the newest Android: the app does not install on the old ones."""
        def android(name):
            ini = os.path.join(os.environ.get('ANDROID_AVD_HOME') or os.path.expanduser('~/.android/avd'), f'{name}.ini')
            target = re.search(r'^target=android-([\d.]+)', open(ini).read(), re.M) if os.path.exists(ini) else None
            return [int(n) for n in target[1].split('.') if n] if target else [0]
        return max(subprocess.run([self.bin, '-list-avds'], capture_output=True, text=True).stdout.split(), key=android, default='')

    def start(self):
        """'ok', 'aside' (a merge's checks came first), 'busy' (someone else's emulator) or 'failed'."""
        if self.phone:
            if self.awake is None:
                self.awake = {k: self.ask('shell', 'settings', 'get', *k) for k in SCREEN_ON}
                for k, v in SCREEN_ON.items():
                    self.ask('shell', 'settings', 'put', *k, v)
            self.ask('shell', 'input', 'keyevent', 'KEYCODE_WAKEUP')
            self.ask('shell', 'wm', 'dismiss-keyguard')  # a phone with a PIN stays locked: the tests then fail, and say so
            return 'ok' if self.up() else 'failed'
        if self.process and self.up():
            return 'ok'
        if self.up() or self.ask('get-state'):
            return 'busy'
        if not os.path.exists(self.bin):
            return 'failed'
        avd = os.environ.get('EMULATOR_AVD') or self.newest()
        for _ in range(4):  # a start that is not online after 50 s hangs: stopped and tried again
            self.process = subprocess.Popen([self.bin, '-avd', avd, '-port', str(SERIAL_PORT), '-no-window', '-no-audio', '-no-snapshot', '-no-boot-anim', '-memory', str(PHONE_MB)],
                                            stdout=open(os.path.join(LOGS, 'emulator.log'), 'w'), stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL, start_new_session=True)
            began = time.time()
            while time.time() - began < 180 and self.process.poll() is None:
                if first_in_line():
                    self.stop()
                    return 'aside'
                if self.up():
                    time.sleep(6)
                    return 'ok'
                if time.time() - began > 50 and self.ask('get-state') != 'device':
                    break
                time.sleep(2)
            self.stop()
        return 'failed'

    def stop(self):
        if self.awake is not None:
            for k, v in self.awake.items():
                if v.isdigit():
                    self.ask('shell', 'settings', 'put', *k, v)
            self.awake = None
        if self.process:
            self.ask('emu', 'kill')
            stop_group(self.process, 20)
            self.process = None


def stop_group(process, patience=30):
    """Stops a step and everything it started: asked first (its own clean-up runs), then made to."""
    for sig, wait in ((signal.SIGTERM, patience), (signal.SIGKILL, 10)):
        try:
            os.killpg(process.pid, sig)
        except ProcessLookupError:
            return
        end = time.time() + wait
        while time.time() < end:
            process.poll()
            try:
                os.killpg(process.pid, 0)
            except ProcessLookupError:
                return
            time.sleep(0.3)


def stop_servers():
    """The servers a step started and left: each is a session of its own, so stopping the step's group misses it. Only
    what runs in this run's own folder."""
    for sig, wait in ((signal.SIGTERM, 5), (signal.SIGKILL, 2)):
        left = []
        for pid in filter(str.isdigit, os.listdir('/proc') if os.path.isdir('/proc') else []):
            try:
                if int(pid) != os.getpid() and os.readlink(f'/proc/{pid}/cwd').startswith(os.path.realpath(AREA) + os.sep):
                    os.kill(int(pid), sig)
                    left.append(pid)
            except OSError:  # gone, or not ours
                continue
        end = time.time() + wait
        while left and time.time() < end:
            left = [p for p in left if os.path.exists(f'/proc/{p}')]
            time.sleep(0.1)
        if not left:
            return


def tidy():
    """Whatever a stopped step left: only this run's own folder, which holds nothing else."""
    stop_servers()
    for name in os.listdir(AREA):
        path = os.path.join(AREA, name)
        if name != 'full' and not os.path.islink(path):
            shutil.rmtree(path, ignore_errors=True)
    subprocess.run(['git', 'worktree', 'prune'], cwd=ROOT)


def own_app_id(path):
    """The app under test has an id of its own: installing it first removes the app of that id, with all its data."""
    if os.path.exists(path):
        text = open(path).read()
        open(path, 'w').write(re.sub(r'^(NATIVEPHP_APP_ID=)(["\']?)([\w.]+)', r'\1\2\3test', text, flags=re.M))


def prepare(ref):
    os.makedirs(AREA, exist_ok=True)
    if not os.path.exists(os.path.join(TREE, '.git')):
        subprocess.run(['git', 'worktree', 'prune'], cwd=ROOT)
        subprocess.check_call(['git', 'worktree', 'add', '-q', '--detach', '--force', TREE, ref], cwd=ROOT)
    subprocess.check_call(['git', 'checkout', '-q', '--detach', '--force', ref], cwd=TREE)
    tidy()
    for dep in DEPS:  # hard links: no space, and the same packages as the checkout
        if os.path.isdir(os.path.join(ROOT, dep)):
            shutil.rmtree(os.path.join(TREE, dep), ignore_errors=True)
            subprocess.check_call(['cp', '-al', os.path.join(ROOT, dep), os.path.join(TREE, dep)])
    for env in ('api/.env', 'phone/.env'):
        if os.path.exists(os.path.join(ROOT, env)):
            shutil.copy2(os.path.join(ROOT, env), os.path.join(TREE, env))
    own_app_id(os.path.join(TREE, 'phone/.env'))
    native = os.path.join(ROOT, 'phone/nativephp')
    if os.path.isdir(native) and not os.path.isdir(os.path.join(TREE, 'phone/nativephp')):
        built = {os.path.join(native, 'android/app/build'), os.path.join(native, 'android/laravel')}
        shutil.copytree(native, os.path.join(TREE, 'phone/nativephp'), symlinks=True, ignore=lambda at, names: [n for n in names if os.path.join(at, n) in built])
    kit, link = os.path.join(os.path.dirname(ROOT), 'platform-shell-kit'), os.path.join(AREA, 'platform-shell-kit')
    if os.path.isdir(kit) and not os.path.lexists(link):  # the checks that compare with the kit look for it beside the repository
        os.symlink(kit, link)


def steps(phone):
    """[(name, command, on the emulator)] of the commit checked out in the run's folder."""
    jobs = [line.split()[0] for line in subprocess.check_output([sys.executable, 'tools/ci/run.py', '--list'], cwd=TREE, text=True).splitlines() if line and not line.startswith('Note:')]
    out = [(j, [sys.executable, 'tools/ci/run.py', j], False) for j in jobs]
    here = lambda path: os.path.exists(os.path.join(TREE, path))  # noqa: E731
    if here('tools/examples/check.sh'):
        out += [('example', ['bash', 'tools/examples/check.sh', '--no-phone'], False)]
        out += [(n, ['bash', f'tools/examples/{n}.sh'], False) for n in ('parts', 'migrate') if here(f'tools/examples/{n}.sh')]
        groups = 'phone/ui/tests/e2e/emulator-groups.yml'
        if phone and here(groups):
            by_mode = {}
            for name, group in yaml.safe_load(open(os.path.join(TREE, groups)))['groups'].items():
                by_mode.setdefault(group['mode'], []).append(name)
            out += [(f'emulator-{mode}', ['bash', 'tools/examples/check.sh', '--phone', *names], True) for mode, names in by_mode.items()]
    return out


def keep_log(name):
    """A failed step's log under a name of its own: the next try writes over the others. A job of ci.yml has the runner's."""
    kept, runners = os.path.join(LOGS, f'{name}-failed.log'), os.path.join(CACHE, os.path.basename(TREE), f'{name}.log')
    shutil.copy2(runners if os.path.exists(runners) else os.path.join(LOGS, f'{name}.log'), kept)
    return kept


def step_aside(emulator):
    if first_in_line():
        emulator.stop()
        say('stepped aside: a merge or a release is checking')
        while first_in_line():
            time.sleep(3)
        say('going on')


def run_step(name, command, on_emulator, emulator):
    """True, False, or None when it was stopped (a merge, a release, too little memory) and has to run again."""
    if first_in_line():
        return None
    if on_emulator:
        emulator.look()
    else:
        emulator.stop()  # nothing uses it now: its memory is free for this step
    if not (on_emulator and emulator.process):
        need = EMULATOR_MB if on_emulator and not emulator.phone else STEP_MB
        if free_mb() < need:
            say(f'{name} waits for {need} MB of free memory')
        while free_mb() < need:
            if first_in_line():
                return None
            time.sleep(5)
    if on_emulator:
        started = emulator.start()
        if started == 'aside':
            return None
        if started != 'ok':
            say(f'{name}: {"another emulator is running here; it is left alone" if started == "busy" else "the emulator did not start"}')
            return False
    open(MARK, 'w').write(str(os.getpid()))
    try:
        with open(os.path.join(LOGS, f'{name}.log'), 'w') as log:
            process = subprocess.Popen(command, cwd=TREE, stdout=log, stderr=subprocess.STDOUT, stdin=subprocess.DEVNULL, start_new_session=True,
                                       env={**os.environ, **(emulator.env if on_emulator else {})})
            low = None
            try:
                while process.poll() is None:
                    low = (low or time.time()) if free_mb() < LOW_MB else None
                    short = low is not None and time.time() - low >= LOW_FOR
                    if short:
                        say(f'{name} stopped: less than {LOW_MB} MB of memory was free; it runs again when there is enough')
                    if short or first_in_line():
                        stop_group(process)
                        emulator.stop()
                        tidy()
                        return None
                    time.sleep(1)
            finally:
                if process.poll() is None:
                    stop_group(process)
        stop_servers()
        if process.returncode != 0 and on_emulator and emulator.lost():
            say(f'{name} stopped: {emulator.wanted} is no longer connected')
            return None
        return process.returncode == 0
    finally:
        os.remove(MARK)


def newest(ref):
    """The commit to run: origin/main as it is now, or the one a release names."""
    if ref.startswith('origin/'):
        subprocess.run(['git', 'fetch', '-q', 'origin'], cwd=ROOT, capture_output=True, stdin=subprocess.DEVNULL)
    return subprocess.check_output(['git', 'rev-parse', '--verify', f'{ref}^{{commit}}'], cwd=ROOT, text=True).strip()


def emulator_progress(commit):
    return os.path.join(LOGS, f'emulator-{commit[:12]}.json')  # the emulator's groups that passed (phone/scripts/emulator-tests.py)


def main():
    p = argparse.ArgumentParser(description='The full run, in the background: see the top of this file')
    p.add_argument('--ref', default='origin/main')
    p.add_argument('--again', action='store_true')
    p.add_argument('--no-phone', action='store_true')
    p.add_argument('--status', action='store_true')
    a = p.parse_args()
    state = json.load(open(STATE)) if os.path.exists(STATE) else {}
    if a.status:
        print('\n'.join([f'{state.get("ref", "nothing yet")} {state.get("commit", "")[:10]}', *(f'  {v}  {k}' for k, v in state.get('steps', {}).items())]))
        return 0
    os.makedirs(LOGS, exist_ok=True)
    lock = open(os.path.join(CACHE, 'full.lock'), 'w')
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        sys.exit('A full run is going on here: --status shows it')
    commit = newest(a.ref)
    if a.again or state.get('commit') != commit:
        state = {'commit': commit, 'steps': {}}
    state['ref'] = a.ref
    if a.again and os.path.exists(emulator_progress(commit)):
        os.remove(emulator_progress(commit))
    emulator = Emulator()
    signal.signal(signal.SIGTERM, lambda *_: sys.exit('stopped'))
    earlier = []  # the steps that passed before main moved: they run again last
    try:
        step_aside(emulator)
        phone = not a.no_phone
        if phone and not emulator.there:
            say('no Android SDK here (ANDROID_HOME): the phone app is not tried on the emulator')
        todo = None
        while todo is None or todo:
            commit = newest(a.ref)
            if todo is None or commit != state['commit']:
                if commit != state['commit']:
                    say(f'main moved: the rest runs on {commit[:10]}')
                    earlier = [k for k in {**dict.fromkeys(earlier), **state['steps']} if k in earlier or state['steps'].get(k) == 'passed']
                    state.update(commit=commit, steps={})
                os.environ['EMULATOR_PROGRESS'] = emulator_progress(commit)
                prepare(commit)
                say(f'the full run on {a.ref} ({commit[:10]}), in {TREE}')
                todo = sorted((x for x in steps(phone and emulator.there) if state['steps'].get(x[0]) != 'passed'), key=lambda x: x[0] in earlier)
                continue
            name, command, on_emulator = todo[0]
            state['steps'][name] = 'running'
            json.dump(state, open(STATE, 'w'), indent=1)
            began, ok = time.time(), run_step(name, command, on_emulator, emulator)
            state['steps'][name] = 'waiting' if ok is None else 'passed' if ok else 'FAILED'
            json.dump(state, open(STATE, 'w'), indent=1)
            if ok is None:
                step_aside(emulator)
                continue
            todo.pop(0)
            earlier = [k for k in earlier if k != name]
            say(f'{state["steps"][name]} {name} ({(time.time() - began) / 60:.1f} min){"" if ok else f": {keep_log(name)}"}')
    finally:
        emulator.stop()
    failed = [k for k, v in state['steps'].items() if v != 'passed']
    say(f'the full run on {a.ref} is green' if not failed else f'the full run on {a.ref} failed: {", ".join(failed)}')
    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main())
