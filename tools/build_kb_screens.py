#!/usr/bin/env python3
"""v109.101: writes docs/kb/screens.md, what each WDOS screen says about itself, from the screens' own English wording.
Ask WDOS searches it, so its knowledge of the screens follows the code. Run after changing a screen: python3 tools/build_kb_screens.py"""
import re, pathlib, json
root = pathlib.Path(__file__).resolve().parent.parent / 'wdos-php'
nav = {}
src = (root / 'lib/assistant_fns.php').read_text()
for h, label in re.findall(r"\['(#/[^']*)', '([^']+)'", src): nav.setdefault(h, label)
routes = {}
app = (root / 'js/app.js').read_text()
for path, mod in re.findall(r"""['"](/[^'"]*)['"]\s*:\s*\(\)\s*=>\s*import\(['"]\./pages/([a-z]+)\.js""", app): routes.setdefault(mod, []).append('#' + path)
STR = re.compile(r"""\b(?:t|tf)\(\s*'((?:[^'\\]|\\.){20,400})'""")
out = ['# What each WDOS screen says', '', 'Taken from the words on each screen. A screen named here exists in WDOS; who can open it depends on the role.', '']
for f in sorted((root / 'js/pages').glob('*.js')):
  txt = f.read_text(); seen = []
  for s in STR.findall(txt):
    s = s.replace("\\'", "'").replace('\\n', ' ').strip()
    if len(s.split()) < 5 or s in seen or '{' in s and len(s.split()) < 8: continue
    seen.append(s)
  if not seen: continue
  hs = sorted(h for h in nav if h.rstrip('/').split('/')[-1].replace('-', '') in (f.stem, f.stem.rstrip('s')) or (h == '#/' and f.stem == 'home'))
  where = ', '.join(hs); names = [nav[h] for h in hs]
  out.append(f"## Screen: {names[0] if names else f.stem}" + (f" ({where})" if where else ''))
  out.append(' '.join(x if x.endswith(('.', '?', '!', ':')) else x + '.' for x in seen[:40]))
  out.append('')
(root / 'docs/kb/screens.md').write_text('\n'.join(out) + '\n')
print(len(out), 'lines', sum(1 for l in out if l.startswith('## ')), 'screens')
