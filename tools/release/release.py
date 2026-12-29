#!/usr/bin/env python3
"""
Bootbox's numbered releases: a version in kit.json, its section in CHANGELOG.md, and an annotated tag vMAJOR.MINOR.PATCH.

    python3 tools/release/release.py prepare 1.1.0   on a branch: sets kit.json's version and starts the changelog's
                                                     section with the changes merged since the last release, to edit,
                                                     and the help pictures still out of date (they never hold a release
                                                     back, and none is retaken for it)
    python3 tools/release/release.py check           says whether main, as it is, can be released (no checks run)
    python3 tools/release/release.py tag             on main, after the prepare change is merged: checks, runs the check
                                                     groups the release's own change touches, makes the tag here (it
                                                     pushes nothing) and names the full run to start afterwards
    python3 tools/release/release.py publish 1.1.0 <folder>
                                                     adds a tagged release to a checkout of the public release repository:
                                                     one commit holding that version's files (less PUBLIC_LEAVES_OUT), and
                                                     the same tag (it pushes nothing)

A release is final only as vMAJOR.MINOR.PATCH; an unfinished one carries a suffix (v1.1.0-rc.1), which updaters skip.
A published tag never moves. A change of kit.json's generator_contract is at least a minor version, and its changelog
section says so. The tag is made only when the tree is clean, main is the same as origin/main, kit.json's version, the
changelog's newest section and the tag agree, the version is newer than the last release, and those check groups pass.

Each change ran the groups it touches before it was merged, so a release does not wait for them again. The full run follows
the release, in the background; what it finds goes out as a fix, in the next version.
"""
import json
import os
import re
import subprocess
import sys
from datetime import date

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
VERSION = re.compile(r'^(\d+)\.(\d+)\.(\d+)(?:-([0-9A-Za-z.-]+))?$')
SECTION = re.compile(r'^## v(\S+) - (\d{4}-\d{2}-\d{2})\s*$', re.M)


# what the public release repository never holds: the product-name list names the owner's products (its check, which
# keeps them out of Bootbox, skips itself without it and keeps running here, where every change is made)
PUBLIC_LEAVES_OUT = ('tools/product-names.json',)


def git(*args, check=True, cwd=ROOT):
    return subprocess.run(['git', *args], cwd=cwd, capture_output=True, text=True, check=check).stdout.strip()


def parse(v):
    m = VERSION.match(v)
    if not m:
        sys.exit(f'{v} is not a version: write MAJOR.MINOR.PATCH, or MAJOR.MINOR.PATCH-rc.N for an unfinished one')
    major, minor, patch, pre = m.groups()
    return int(major), int(minor), int(patch), pre


def final(v):
    return parse(v)[3] is None


def releases():
    """The final releases tagged here, oldest first."""
    tags = [t[1:] for t in git('tag', '--list', 'v*').split() if VERSION.match(t[1:]) and final(t[1:])]
    return sorted(tags, key=lambda t: parse(t)[:3])


def kit_at(ref):
    try:
        return json.loads(git('show', f'{ref}:kit.json'))
    except (subprocess.CalledProcessError, ValueError):
        return {}


def changelog():
    path = os.path.join(ROOT, 'CHANGELOG.md')
    return open(path, encoding='utf-8').read() if os.path.exists(path) else ''


def newest_section(text):
    """The newest section's version, date and body."""
    m = SECTION.search(text)
    if not m:
        return None, None, ''
    nxt = SECTION.search(text, m.end())
    return m.group(1), m.group(2), text[m.end():nxt.start() if nxt else len(text)]


def problems(version=None, kit=None, text=None, last=None, last_kit=None, tags=None):
    """What stops `version` from being released, given kit.json, the changelog and the last release (pure: testable)."""
    out = []
    v = version or (kit or {}).get('version')
    if not v:
        return ['kit.json has no version']
    if (kit or {}).get('version') != v:
        out.append(f"kit.json's version is {(kit or {}).get('version')}, not {v}")
    top, when, body = newest_section(text or '')
    if top != v:
        out.append(f"CHANGELOG.md's newest section is {top and 'v' + top}, not v{v}" if top else 'CHANGELOG.md has no "## vX.Y.Z - YYYY-MM-DD" section')
    elif not body.strip():
        out.append(f'CHANGELOG.md says nothing under v{v}')
    if f'v{v}' in (tags or []):
        out.append(f'v{v} is tagged already: a published tag never moves')
    if last:
        if parse(v)[:3] <= parse(last)[:3]:
            out.append(f'v{v} is not newer than the last release, v{last}')
        old, new = (last_kit or {}).get('generator_contract'), (kit or {}).get('generator_contract')
        if old is not None and new != old:
            if parse(v)[:2] == parse(last)[:2]:
                out.append(f'the generator contract changed ({old} to {new}): that is at least a minor version, not v{v}')
            if 'contract' not in body.lower():
                out.append(f'the generator contract changed ({old} to {new}): say so in the v{v} section')
    return out


def stale_pictures():
    """The help pictures still out of date, missing or unused, as the help builder lists them (one line each)."""
    tool = os.path.join(ROOT, 'tools/help/build.js')
    if not os.path.exists(tool):
        return []
    run = subprocess.run(['node', tool, '--stale'], cwd=ROOT, capture_output=True, text=True)
    return pictures_section(run.stdout) if run.returncode == 0 else []


def pictures_section(listing):
    """The changelog's lines for the builder's list: by kind, each article with how many of its pictures (none when every
    picture is current)."""
    rows = [line.split()[:2] for line in listing.splitlines() if re.match(r'^  (stale|missing|unused) ', line)]
    if not rows:
        return []
    kinds = {'stale': 'Out of date', 'missing': 'Missing', 'unused': 'Unused'}
    lines = []
    for kind, words in kinds.items():
        articles = {}
        for k, file in rows:
            if k == kind:
                name = re.sub(r'-\d+__.*$', '', file)
                articles[name] = articles.get(name, 0) + 1
        if articles:
            lines.append(f'- {words}: ' + ', '.join(f'{n} ({c})' for n, c in sorted(articles.items())))
    return ['**Help pictures still out of date**', '',
            f'{len(rows)} pictures, by article; they never hold a release back and are retaken in a Help pictures pull request '
            'of their own (`node tools/help/build.js --stale` lists them).', '', *lines, '']


def prepare(v):
    parse(v)
    if git('rev-parse', '--abbrev-ref', 'HEAD') == 'main':
        sys.exit('prepare on a branch: the release is merged like any change, then tagged from main')
    tags = releases()
    last = tags[-1] if tags else None
    kit_path = os.path.join(ROOT, 'kit.json')
    kit = json.load(open(kit_path))
    kit['version'] = v
    open(kit_path, 'w').write(json.dumps(kit, indent=2) + '\n')
    text = changelog()
    top, _, _ = newest_section(text)
    if top != v:
        merged = git('log', '--first-parent', '--format=- %s', f'v{last}..HEAD' if last else 'HEAD', '--', '.').splitlines()
        draft = '\n'.join([f'## v{v} - {date.today().isoformat()}', '',
                           '<!-- Write what changes for a product: Added, Changed, Fixed, Migrations and .env settings, Contract. '
                           'The lines below are the changes merged since the last release, to rewrite. -->', '', *merged[:80], '',
                           *stale_pictures()])
        head = '# Changelog\n\n'
        rest = text[len(head):] if text.startswith(head) else text
        open(os.path.join(ROOT, 'CHANGELOG.md'), 'w', encoding='utf-8').write(head + draft + '\n' + rest.lstrip('\n'))
    print(f'kit.json is {v}; edit the v{v} section of CHANGELOG.md, then commit and merge it as "Release v{v}".')


def checks_from(v):
    """The commit before kit.json got this version: what came before it was checked when it was merged (None: check all)."""
    for commit in git('log', '--first-parent', '--format=%H', '--', 'kit.json').split():
        if kit_at(commit).get('version') == v and kit_at(f'{commit}^').get('version') != v:
            return git('rev-parse', '--verify', '--quiet', f'{commit}^', check=False) or None
    return None


def check(run_checks=False):
    out = []
    if git('status', '--porcelain'):
        out.append('the tree has changes not committed')
    if git('rev-parse', '--abbrev-ref', 'HEAD') != 'main':
        out.append('a release is tagged from main')
    git('fetch', '-q', 'origin', 'main', check=False)
    if git('rev-parse', 'HEAD') != git('rev-parse', 'origin/main', check=False):
        out.append('main is not the same as origin/main: pull or push first')
    tags = releases()
    last = tags[-1] if tags else None
    kit = json.load(open(os.path.join(ROOT, 'kit.json')))
    out += problems(kit=kit, text=changelog(), last=last, last_kit=kit_at(f'v{last}') if last else None,
                    tags=git('tag', '--list', 'v*').split())
    if out:
        sys.exit('Not released:\n' + '\n'.join(f'- {p}' for p in out))
    v = kit['version']
    if run_checks:
        base = checks_from(v)
        print('The check groups the release itself touches (each change ran its own before it was merged):' if base
              else 'Every check group (the commit before this version is not here):', flush=True)
        only = ['--changed', '--base', base] if base else []
        if subprocess.run([sys.executable, os.path.join(ROOT, 'tools/ci/run.py'), *only], cwd=ROOT).returncode != 0:
            sys.exit(f'Not released: a check group failed, so v{v} is not tagged')
    return v


def tag():
    v = check(run_checks=True)
    _, when, body = newest_section(changelog())
    git('tag', '-a', f'v{v}', '-m', f'Bootbox v{v} ({when})\n\n{body.strip()}\n')
    pictures = stale_pictures()
    if pictures:  # said, never a reason to hold the release back
        print('\n'.join(['Help pictures still out of date at this release (not a failure):', *pictures[4:-1]]))
    print(f'Tagged v{v} on {git("rev-parse", "--short", "HEAD")}. Publish it with: git push origin v{v}')
    print(f'Then start the full run in the background: python3 tools/ci/full.py --ref v{v} (it steps aside for a merge or a release); what it finds is fixed in the next version.')


def publish_problems(version, here, there):
    """Why a release can't go to the public repository: `here` are this repository's final tags, `there` the public one's."""
    out = []
    if not VERSION.match(version) or not final(version):
        return [f'{version} is not a final version (vMAJOR.MINOR.PATCH)']
    if version not in here:
        out.append(f'v{version} is not tagged here: tag it first (release.py tag)')
    if version in there:
        out.append(f'v{version} is already in the public repository: a published tag never moves')
    elif there and parse(version)[:3] <= max(parse(t)[:3] for t in there):
        out.append(f'v{version} is not newer than the public repository\'s last release')
    return out


def publish(v, dest):
    dest = os.path.abspath(dest)
    if not os.path.isdir(os.path.join(dest, '.git')):
        os.makedirs(dest, exist_ok=True)
        git('init', '-q', '-b', 'main', cwd=dest)
    if git('status', '--porcelain', cwd=dest):
        sys.exit(f'Not published: {dest} has uncommitted changes')
    there = [t[1:] for t in git('tag', '--list', 'v*', cwd=dest).split() if VERSION.match(t[1:])]
    found = publish_problems(v, releases(), there)
    if found:
        sys.exit('Not published:\n- ' + '\n- '.join(found))
    for name in os.listdir(dest):  # the release's files replace the last one's, so a removed file goes too
        if name != '.git':
            subprocess.run(['rm', '-rf', '--', os.path.join(dest, name)], check=True)
    # every tracked file of the tag, as it is (git archive would drop the files a part's .gitattributes marks export-ignore)
    index = os.path.join(dest, '.git', 'release-export-index')
    env = {**os.environ, 'GIT_INDEX_FILE': index}
    subprocess.run(['git', 'read-tree', f'v{v}^{{tree}}'], cwd=ROOT, env=env, check=True)
    subprocess.run(['git', f'--work-tree={dest}', 'checkout-index', '-a', '-f'], cwd=ROOT, env=env, check=True)
    os.remove(index)
    for rel in PUBLIC_LEAVES_OUT:
        subprocess.run(['rm', '-rf', '--', os.path.join(dest, rel)], check=True)
    message = git('tag', '-l', '--format=%(contents)', f'v{v}').strip() + '\n'
    git('add', '-A', cwd=dest)
    git('commit', '-q', '-m', message, cwd=dest)
    git('tag', '-a', f'v{v}', '-m', message, cwd=dest)
    print(f'v{v} is committed and tagged in {dest}. Publish it with: git -C {dest} push origin main v{v}')


def main():
    args = sys.argv[1:]
    if args[:1] == ['prepare'] and len(args) == 2:
        prepare(args[1])
    elif args == ['check']:
        print(f'v{check()} can be tagged (the check groups it touches run when it is).')
    elif args == ['tag']:
        tag()
    elif args[:1] == ['publish'] and len(args) == 3:
        publish(args[1].lstrip('v'), args[2])
    else:
        sys.exit(__doc__)


if __name__ == '__main__':
    main()
