# Fast checks that need no database: every dictionary is valid JSON and holds the same keys, and no
# language has an empty value. Run from the repository root.
import json, sys, glob
import os
root = os.environ.get('WDOS_ROOT', 'wdos-php') + '/assets/i18n/'
d = {p.split('/')[-1][:-5]: json.load(open(p, encoding='utf-8')) for p in glob.glob(root + '*.json')}
bad = 0
base = set(d['fr'])
for lang in ('pt', 'ar', 'sw'):
    miss = base - set(d[lang]); extra = set(d[lang]) - base
    if miss: bad += 1; print(f'{lang}: {len(miss)} keys missing, e.g. {sorted(miss)[:3]}')
    if extra: print(f'{lang}: {len(extra)} keys not in fr (allowed, listed for review), e.g. {sorted(extra)[:3]}')
for lang, dic in d.items():
    empty = [k for k, v in dic.items() if not str(v).strip()]
    if empty: bad += 1; print(f'{lang}: {len(empty)} empty translations, e.g. {empty[:3]}')
# v109.139: the live host switches some PHP functions off (disk_free_space). Every call must check function_exists first.
for f in glob.glob(os.environ.get('WDOS_ROOT', 'wdos-php') + '/**/*.php', recursive=True):
    for i, line in enumerate(open(f, encoding='utf-8', errors='replace'), 1):
        for fn in ('disk_free_space', 'disk_total_space'):
            if fn + '(' in line and f"function_exists('{fn}')" not in line:
                bad += 1; print(f'{f}:{i}: {fn}() is called without function_exists() (the live host switches it off)')
print('dictionaries:', {k: len(v) for k, v in d.items()}, 'problems:', bad)
sys.exit(1 if bad else 0)
