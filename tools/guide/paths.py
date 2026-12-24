#!/usr/bin/env python3
"""Every file or folder the guide names is there: a path in `code` or a link, from the repository's root or the page.
And every Kernel and Core module has its section in chapter 14 (The platform's modules), by its folder.

  python3 tools/guide/paths.py        lists each path that is not there, and fails if there is one

A path with a placeholder ({Module}, <name>, *, …) or that a command makes (a product's, a build's) is not looked for; a
line with the marker `guide-paths: allow` is left as it is (a path in an example, an older layout).
"""
import glob, os, re, sys

ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '..', '..'))
PARTS = ('api', 'web', 'web/src', 'phone', 'phone/ui', 'phone/ui/src')
INSIDE = ('app/', 'src/', 'ui/', 'routes/', 'database/', 'config/', 'tests/', 'resources/', 'lang/', 'scripts/', 'brand/', 'build/')
RECORDS = os.path.join(ROOT, 'tools', 'new-product', 'templates', 'records')
TOPS = ('api/', 'web/', 'phone/', 'tools/', 'docs/', '.claude/')
PLACEHOLDER = re.compile(r'[{}<>*…]|\.\.\.|\bX\b|example-tasks|Example|/Tasks/|/tasks/|TaskNotes|task-notes|Quotes|quotes|/Products/|/products/|\$')
MADE = re.compile(r'(^|/)(node_modules|vendor|dist|storage|build/outputs|android|ios|\.env$|nativephp/)|\.sqlite$|index\.html$|^docs/bootbox/')


def there(path):
    """The file or folder, or a file named without its extension (`app/lib/dates` for dates.ts)."""
    return os.path.exists(path) or bool(glob.glob(glob.escape(path.rstrip('/')) + '.*'))


def mentioned(page, text):
    for n, line in enumerate(text.split('\n'), 1):
        if 'guide-paths: allow' in line:
            continue
        for m in re.finditer(r'`([^`\s]+)`', line):
            yield n, m.group(1), False
        for m in re.finditer(r'\]\(([^)\s#]+)(?:#[^)]*)?\)', line):
            if not re.match(r'[a-z]+:', m.group(1)):
                yield n, m.group(1), True


def missing():
    found = []
    for page in sorted(glob.glob(os.path.join(ROOT, 'docs', 'guide', '*.md'))):
        here = os.path.dirname(page)
        for n, path, link in mentioned(page, open(page, encoding='utf-8').read()):
            path = path.rstrip('.,:;')
            if PLACEHOLDER.search(path):
                continue
            if link:
                target = os.path.normpath(os.path.join(here, path))
            elif path.startswith(TOPS) and '/' in path[:-1]:
                if MADE.search(path):
                    continue
                target = os.path.join(ROOT, path.split(':')[0])
            elif path.startswith(INSIDE) and '/' in path[:-1]:  # a path inside a part: in any of them
                if MADE.search(path) or any(there(os.path.join(ROOT, part, path.split(':')[0])) for part in PARTS):
                    continue
                target = os.path.join(ROOT, 'api', path.split(':')[0])
            else:
                continue
            if not there(target) and not there(os.path.join(RECORDS, path)):  # a product's own records
                found.append(f'{os.path.relpath(page, ROOT)}:{n}: {path}')
    return found


def unlisted():
    """The Kernel and Core modules chapter 14 does not name by their folder (`Kernel/System/Logs`)."""
    page = os.path.join(ROOT, 'docs', 'guide', '14-platform-modules.md')
    text = open(page, encoding='utf-8').read() if os.path.exists(page) else ''
    folders = sorted(os.path.relpath(os.path.dirname(m), os.path.join(ROOT, 'api', 'app', 'Modules'))
                     for m in glob.glob(os.path.join(ROOT, 'api', 'app', 'Modules', '*', '*', '*', 'module.json')))
    return [f for f in folders if f.split('/')[0] in ('Kernel', 'Core') and f'`{f}`' not in text]


if __name__ == '__main__':
    gone = missing() + [f'docs/guide/14-platform-modules.md: no section for the module {f}' for f in unlisted()]
    for g in gone:
        print('✗ ' + g)
    print(f'✗ {len(gone)} in the guide: correct each path, or mark its line "guide-paths: allow"; give each module its section' if gone else '✓ Every path the guide names is there, and every platform module has its section')
    sys.exit(1 if gone else 0)
