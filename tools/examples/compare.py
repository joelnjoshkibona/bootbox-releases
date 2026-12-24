#!/usr/bin/env python3
"""Compares a generated module with the example one: marker lines removed and the formatter (Pint) run on both
copies, migration dates ignored, JSON compared as data. A file only the example has is hand-written (a test of its own):
--extras copies those into the generated module instead.

  compare.py GENERATED EXAMPLE PINT      (PINT '-' for none: the web side has no formatter)
  compare.py --extras GENERATED EXAMPLE
"""
import difflib, json, os, re, shutil, subprocess, sys, tempfile

MARKER = re.compile(r'^[ \t]*(?://\s@generated:[a-z][a-z-]* (?:begin|end)|<!-- @generated:[a-z][a-z-]* (?:begin|end) -->)[ \t]*$')
DATE = re.compile(r'^\d{4}_\d{2}_\d{2}_\d{6}_')
GENERATOR_ONLY = {'generator.json'}


def files(root):
    out = {}
    for d, _, names in os.walk(root):
        for n in names:
            rel = os.path.relpath(os.path.join(d, n), root)
            out[os.path.join(os.path.dirname(rel), DATE.sub('DATE_', os.path.basename(rel)))] = rel
    return out


def normalized_copy(root, dest):
    for key, rel in files(root).items():
        target = os.path.join(dest, key)
        os.makedirs(os.path.dirname(target), exist_ok=True)
        text = open(os.path.join(root, rel), encoding='utf-8').read()
        open(target, 'w', encoding='utf-8').write('\n'.join(l for l in text.split('\n') if not MARKER.match(l)))


def main(argv):
    if argv[0] == '--extras':
        gen, gold = argv[1], argv[2]
        for key, rel in files(gold).items():
            if key not in files(gen):
                os.makedirs(os.path.dirname(os.path.join(gen, rel)), exist_ok=True)
                shutil.copy(os.path.join(gold, rel), os.path.join(gen, rel))
                print(f'  hand-written, from the example: {rel}')
        return 0
    gen, gold, pint = argv
    with tempfile.TemporaryDirectory() as tmp:
        a, b = os.path.join(tmp, 'example'), os.path.join(tmp, 'generated')
        normalized_copy(gold, a)
        normalized_copy(gen, b)
        if pint != '-':
            subprocess.run([pint, a, b], capture_output=True)
        fa, fb = set(files(a)), set(files(b))
        bad = 0
        for key in sorted(fb - fa - GENERATOR_ONLY):
            print(f'  generated, not in the example: {key}'); bad += 1
        for key in sorted(fa & fb):
            ta, tb = open(os.path.join(a, key), encoding='utf-8').read(), open(os.path.join(b, key), encoding='utf-8').read()
            same = json.loads(ta) == json.loads(tb) if key.endswith('.json') else ta == tb
            if not same:
                bad += 1
                print(f'  differs: {key}')
                sys.stdout.writelines(difflib.unified_diff(ta.splitlines(True), tb.splitlines(True), 'example', 'generated', n=1))
        print(f'  {len(fa & fb)} files compared, {bad} differ; example-only (hand-written): {", ".join(sorted(fa - fb)) or "none"}')
        return 1 if bad else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
