#!/usr/bin/env python3
"""Wraps the app's English UI texts in tr()/trf() so they can be translated, and writes
the list of all texts to tool/i18n/catalog.json (translated by hand in tool/i18n/src/).

  python3 tool/i18n_codemod.py          # wrap new texts + rebuild the catalog
  python3 tool/i18n_codemod.py --check  # only rebuild the catalog

Rules: a string literal is wrapped when it reads like words for people (has a space,
starts with a capital letter or contains non-ASCII letters) and is not a key, route,
comparison, format pattern, asset or value sent to the server. Lines ending with
`// i18n-skip` are left alone. `const` that would no longer be valid is removed."""
import json, os, re, sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
LIB = os.path.join(ROOT, 'lib')
SKIP_FILES = {'core/i18n.dart', 'core/config.dart', 'core/flags.dart', 'core/monitor.dart'}
# Calls / named arguments whose string arguments are never UI text.
SKIP_CALLS = ('Api.get(', 'Api.post(', 'Api.upload(', 'DateFormat(', 'RegExp(', 'Uri.parse(', 'Image.asset(', 'AssetImage(', 'Key(', 'ValueKey(',
              'getString(', 'setString(', 'getBool(', 'setBool(', 'getInt(', 'setInt(', 'remove(', 'debugPrint(', 'print(', 'Locale(', 'RouteSettings(',
              'Monitor.event(', 'Monitor.report(', 'MethodChannel(', 'launchUrl(', 'tr(', 'trf(', 'Uri.https(', 'Uri.http(', 'contains(', 'startsWith(',
              'endsWith(', 'split(', 'replaceAll(', 'indexOf(', 'jsonDecode(', 'Permission', 'Share.share(', 'SharePlus', 'buyItem(', 'buy(', 'isSubscription(')
SKIP_NAMED = ('value:', 'groupValue:', 'initialValue:', 'key:', 'heroTag:', 'restorationId:', 'fontFamily:', 'package:', 'name:', 'type:', 'id:', 'kind:',
              'route:', 'pid:', 'productId:', 'icon:', 'code:', 'url:', 'image:', 'asset:', 'path:', 'field:', 'query:', 'sort:', 'tab:', 'mode:', 'op:')


def is_ui_text(raw):
    """raw = literal content with interpolations replaced by {n}."""
    plain = re.sub(r'\{\d+\}', '', raw)
    if not re.search(r'[^\W\d_]{2}', plain, re.UNICODE):
        return False
    if re.fullmatch(r'[a-z0-9_./:\-?=&%#@]+', plain):  # keys, routes, urls, snake_case
        return False
    if re.match(r'^(https?:|mailto:|tel:|assets/|package:|dart:)', plain):
        return False
    if re.fullmatch(r'[A-Z0-9_]{2,6}', plain):  # USD, OK-style codes
        return False
    return (' ' in plain.strip()) or plain[:1].isupper() or bool(re.search(r'[^\x00-\x7f]', plain))


def scan_string(src, i):
    """src[i] is a quote. Returns (end_index_exclusive, parts, ok) where parts is a list of
    ('t', text) and ('e', expr) items. Triple-quoted and raw strings return ok=False."""
    q = src[i]
    if src[i:i + 3] in ("'''", '"""'):
        end = src.find(src[i:i + 3], i + 3)
        return end + 3, None, False
    j = i + 1
    parts, buf = [], ''
    while j < len(src):
        c = src[j]
        if c == '\\':
            buf += src[j:j + 2]
            j += 2
            continue
        if c == q:
            if buf:
                parts.append(('t', buf))
            return j + 1, parts, True
        if c == '\n':
            return j, None, False
        if c == '$':
            if src[j + 1:j + 2] == '{':
                depth, k = 1, j + 2
                while k < len(src) and depth:
                    if src[k] in '\'"':
                        k2, _, _ = scan_string(src, k)
                        k = k2
                        continue
                    if src[k] == '{':
                        depth += 1
                    elif src[k] == '}':
                        depth -= 1
                    k += 1
                if buf:
                    parts.append(('t', buf))
                    buf = ''
                parts.append(('e', src[j + 2:k - 1]))
                j = k
                continue
            m = re.match(r'[A-Za-z_]\w*', src[j + 1:])
            if m:
                if buf:
                    parts.append(('t', buf))
                    buf = ''
                parts.append(('e', m.group(0)))
                j += 1 + len(m.group(0))
                continue
        buf += c
        j += 1
    return j, None, False


def literals(src):
    """Yields (start, end, parts) for every simple string literal outside comments."""
    i, n = 0, len(src)
    while i < n:
        c = src[i]
        if src.startswith('//', i):
            i = src.find('\n', i)
            if i < 0:
                break
            continue
        if src.startswith('/*', i):
            i = src.find('*/', i) + 2
            continue
        if c in '\'"':
            raw_prefix = i > 0 and src[i - 1] == 'r' and (i < 2 or not (src[i - 2].isalnum() or src[i - 2] == '_'))
            end, parts, ok = scan_string(src, i)
            if ok and not raw_prefix:
                yield i, end, parts
            i = max(end, i + 1)
            continue
        i += 1


def enclosing_callee(src, start):
    """Name of the call whose argument list contains position [start] ('' if none)."""
    depth, j = 0, start - 1
    lo = max(0, start - 400)
    while j >= lo:
        c = src[j]
        if c in ')]}':
            depth += 1
        elif c in '([{':
            if depth == 0:
                if c != '(':
                    return ''
                m = re.search(r'([\w.$]+)\s*(?:<[^<>]*>)?\s*$', src[max(0, j - 80):j])
                return m.group(1) if m else ''
            depth -= 1
        elif c == ';':
            return ''
        j -= 1
    return ''


def context_ok(src, start, end):
    line_start = src.rfind('\n', 0, start) + 1
    line_end = src.find('\n', end)
    line = src[line_start:line_end if line_end >= 0 else len(src)]
    if 'i18n-skip' in line or line.lstrip().startswith(('import ', 'export ', 'part ', '@')):
        return False
    before = src[max(0, start - 80):start]
    after = src[end:end + 3]
    if after.startswith(':'):  # map key
        return False
    if re.search(r'(==|!=|\bcase|\[)\s*$', before):
        return False
    for nm in SKIP_NAMED:
        if re.search(r'(?<![\w])' + re.escape(nm) + r'\s*$', before):
            return False
    callee = enclosing_callee(src, start)
    for c in SKIP_CALLS:
        c = c.rstrip('(')
        if callee and (callee == c or callee.endswith('.' + c) or ('.' in c and callee.endswith(c))):
            return False
    if callee in ('tr', 'trf'):
        return False
    return True


def build_call(parts):
    text, args = '', []
    for kind, v in parts:
        if kind == 't':
            text += v
        else:
            text += '{%d}' % len(args)
            args.append(v.strip())
    return text, args


def to_dart_literal(text):
    if "'" in text and '"' not in text:
        return '"' + text.replace('$', '\\$') + '"'
    return "'" + text.replace("\\'", "'").replace("'", "\\'").replace('$', '\\$') + "'"


def wrap_file(path):
    src = open(path, encoding='utf-8').read()
    out, last, changed = [], 0, 0
    for start, end, parts in list(literals(src)):
        if not parts:
            continue
        text, args = build_call(parts)
        if not is_ui_text(text) or not context_ok(src, start, end):
            continue
        lit = to_dart_literal(text)
        repl = 'tr(%s)' % lit if not args else 'trf(%s, [%s])' % (lit, ', '.join(args))
        out.append(src[last:start])
        out.append(repl)
        last = end
        changed += 1
    if not changed:
        return 0
    out.append(src[last:])
    src = ''.join(out)
    src = drop_bad_const(src)
    if not re.search(r"^import '[^']*i18n\.dart';", src, re.M) and 'i18n.dart' not in os.path.basename(path):
        rel = os.path.relpath(os.path.join(LIB, 'core/i18n.dart'), os.path.dirname(path)).replace(os.sep, '/')
        m = list(re.finditer(r"^import .*;$", src, re.M))
        pos = m[-1].end() if m else 0
        src = src[:pos] + "\nimport '%s';" % rel + src[pos:]
    open(path, 'w', encoding='utf-8').write(src)
    return changed


def match_close(src, i):
    """src[i] is ( [ or {; returns index after the matching bracket."""
    pairs = {'(': ')', '[': ']', '{': '}'}
    stack = [pairs[src[i]]]
    j = i + 1
    while j < len(src) and stack:
        c = src[j]
        if c in '\'"':
            j, _, _ = scan_string(src, j)
            continue
        if src.startswith('//', j):
            j = src.find('\n', j)
            continue
        if c in pairs:
            stack.append(pairs[c])
        elif stack and c == stack[-1]:
            stack.pop()
        j += 1
    return j


def drop_bad_const(src):
    """Removes `const` in front of expressions that now contain tr()/trf()."""
    for _ in range(12):
        changed = False
        for m in list(re.finditer(r'\bconst\s+', src)):
            k = m.end()
            # declaration: const name = ... ;  /  static const Type name = ... ;
            d = re.match(r'(?:[\w<>?, ]+\s+)?(\w+)\s*=(?!=)', src[k:])
            if d and not re.match(r'[A-Z]\w*\s*\(', src[k:]):
                semi = k + d.end()
                depth = 0
                while semi < len(src):
                    ch = src[semi]
                    if ch in '\'"':
                        semi, _, _ = scan_string(src, semi)
                        continue
                    if ch in '([{':
                        depth += 1
                    elif ch in ')]}':
                        depth -= 1
                    elif ch == ';' and depth <= 0:
                        break
                    semi += 1
                if re.search(r'\btrf?\(', src[k:semi]):
                    src = src[:m.start()] + 'final ' + src[k:]
                    changed = True
                    break
                continue
            e = re.match(r'[\w.]+(?:<[^>()]*>)?\s*(?=\()|<[^>()]*>\s*(?=[\[{])|(?=[\[{])', src[k:])
            if not e:
                continue
            b = k + e.end()
            if b >= len(src) or src[b] not in '([{':
                continue
            close = match_close(src, b)
            if re.search(r'\btrf?\(', src[k:close]):
                src = src[:m.start()] + src[k:]
                changed = True
                break
        if not changed:
            break
    return src


def catalog():
    keys = set()
    pat = re.compile(r"\btrf?\(\s*('(?:[^'\\]|\\.)*'|\"(?:[^\"\\]|\\.)*\")")
    for dp, _, fs in os.walk(LIB):
        for f in fs:
            if f.endswith('.dart'):
                for m in pat.finditer(open(os.path.join(dp, f), encoding='utf-8').read()):
                    lit = m.group(1)[1:-1]
                    lit = lit.replace("\\'", "'").replace('\\"', '"').replace('\\$', '$').replace('\\n', '\n')
                    keys.add(lit)
    # Texts the server sends that the app shows (profile options, vibes, Values DNA, plans, Extras)
    srv = json.load(open(os.path.join(ROOT, 'tool', 'i18n', 'server_strings.json'), encoding='utf-8'))
    keys.update(x for x in srv if isinstance(x, str) and x.strip())
    keys = {k for k in keys if re.search(r'[^\W\d_]', k, re.UNICODE)}
    out = os.path.join(ROOT, 'tool', 'i18n', 'catalog.json')
    with open(out, 'w', encoding='utf-8') as fh:
        json.dump(sorted(keys), fh, ensure_ascii=False, indent=0)
    return len(keys)


if __name__ == '__main__':
    total = 0
    if '--check' not in sys.argv:
        for dp, _, fs in os.walk(LIB):
            for f in sorted(fs):
                p = os.path.join(dp, f)
                rel = os.path.relpath(p, LIB).replace(os.sep, '/')
                if f.endswith('.dart') and rel not in SKIP_FILES:
                    n = wrap_file(p)
                    if n:
                        print('%4d  %s' % (n, rel))
                    total += n
    print('wrapped %d texts; catalog has %d texts' % (total, catalog()))
