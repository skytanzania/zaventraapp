#!/usr/bin/env python3
"""Builds the app's translation files (assets/i18n/<lang>.json) from hand translations.

  tool/i18n/src/<lang>.txt   one line per text:  <number>|<translation>
                             numbers refer to tool/i18n/catalog.json; "\\n" = new line
  assets/i18n/<lang>.json    {english: translation} — loaded by the app (no translation service)

Existing JSON entries are kept (so the JSON files are the master copy); src files add to them.
Checks: placeholders like {0} must be kept, no unknown numbers, no duplicates."""
import json, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CAT = json.load(open(os.path.join(ROOT, 'tool/i18n/catalog.json'), encoding='utf-8'))
SRC = os.path.join(ROOT, 'tool/i18n/src')
OUT = os.path.join(ROOT, 'assets/i18n')
BRAND = {'ZAVENTRA', 'ZAVENTRA Premium', 'ZAVENTRA for Android · v1.0'}
# English plural helpers ({1} = "s" or "") that other languages may leave out
OPTIONAL = {}


def ph(s):
    return set(re.findall(r'\{\d+\}', s))


def main():
    os.makedirs(OUT, exist_ok=True)
    bad = 0
    for f in sorted(os.listdir(SRC)) if os.path.isdir(SRC) else []:
        if not f.endswith('.txt'):
            continue
        lang = f[:-4]
        path = os.path.join(OUT, lang + '.json')
        d = json.load(open(path, encoding='utf-8')) if os.path.exists(path) else {}
        seen = set()
        for n, line in enumerate(open(os.path.join(SRC, f), encoding='utf-8'), 1):
            line = line.rstrip('\n')
            if not line.strip() or line.startswith('#'):
                continue
            m = re.match(r'^(\d+)\|(.*)$', line)
            if not m:
                print(f'{lang}:{n}: bad line: {line[:60]}'); bad += 1; continue
            i, t = int(m.group(1)), m.group(2).replace('\\n', '\n')
            if i >= len(CAT):
                print(f'{lang}:{n}: unknown number {i}'); bad += 1; continue
            if i in seen:
                print(f'{lang}:{n}: duplicate number {i}'); bad += 1
            seen.add(i)
            en = CAT[i]
            need = ph(en) - OPTIONAL.get(en, set())
            if not need <= ph(t) or not ph(t) <= ph(en):
                print(f'{lang}:{n}: placeholders differ #{i}: {en!r} -> {t!r}'); bad += 1; continue
            if en.endswith(' ') and not t.endswith(' '):
                t += ' '
            d[en] = t
        missing = [i for i, en in enumerate(CAT) if en not in d and en not in BRAND]
        json.dump(dict(sorted(d.items())), open(path, 'w', encoding='utf-8'), ensure_ascii=False, indent=0)
        print(f'{lang}: {len(d)} texts' + (f', {len(missing)} missing: {missing[:15]}' if missing else ' — complete'))
    sys.exit(1 if bad else 0)


if __name__ == '__main__':
    main()
