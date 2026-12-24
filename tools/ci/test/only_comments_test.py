"""The runner's own test: --changed leaves out a change of whitespace or comments, and never a real one."""
import importlib.util, os, sys
spec = importlib.util.spec_from_file_location('run', os.path.join(os.path.dirname(__file__), '..', 'run.py')); run = importlib.util.module_from_spec(spec); sys.argv=['x']; spec.loader.exec_module(run)
same = lambda p, a, b: (run.without_comments(p, a) is not None) and run.without_comments(p, a) == run.without_comments(p, b)
cases = [
 ('a.php', "<?php\n// old\n$a = 1;\n", "<?php\n/** new words */\n$a  =  1;\n", True),
 ('a.php', "<?php\n$a = 1; // note\n", "<?php\n$a = 2; // note\n", False),
 ('a.php', "<?php\n$u = 'http://x';\n", "<?php\n$u = 'http://y';\n", False),
 ('a.ts', "// one\nconst a = 1\n", "/* two */\nconst a = 1;\n", True),
 ('a.ts', "const u = `${h}://x` // c\n", "const u = `${h}://y` // c\n", False),
 ('a.ts', "const r = /a\\/\\/b/\n", "const r = /a\\/\\/c/\n", False),
 ('a.vue', "<template><!-- a --><p>Hi</p></template>\n<script setup lang=\"ts\">\n// x\nconst a = 1\n</script>\n", "<template><!-- b --><p>Hi</p></template>\n<script setup lang=\"ts\">\nconst a = 1\n</script>\n", True),
 ('a.vue', "<template><p>Hi // there</p></template>\n", "<template><p>Hi // where</p></template>\n", False),
 ('a.py', "# a\nif x:\n    y()\n", "# b\nif x:\n    y()\n", True),
 ('a.py', "if x:\n    y()\nz()\n", "if x:\n    y()\n    z()\n", False),
 ('a.md', "a\n", "a \n", False),
 ('a.ts', "const a = (\n", "const a = ((\n", False),
]
bad = 0
for p, a, b, want in cases:
    got = same(p, a, b)
    print(('ok  ' if got == want else 'BAD ') + f'{p:6} only comments={got} (want {want}): {b.strip()[:50]!r}'); bad += got != want
# a picture or any file the runner does not compare counts every change, and is never read as text
got = run.only_comments('api/resources/help/shots/x.png', 'HEAD', 'HEAD')
print(('ok  ' if got is False else 'BAD ') + f'a.png  only comments={got} (want False): a binary file is not compared'); bad += got is not False
if run.typescript() is None:
    print('(TypeScript is not installed here: its cases count every change, as the runner does)')
sys.exit(bad)
