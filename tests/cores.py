"""Confere as cores de cada tema: contraste dos textos (WCAG AA) e distância entre despesa, receita e investimento,
também na visão de quem tem daltonismo. Uso: python3 tests/cores.py"""
import itertools, os, re, sys
D = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', 'assets')
def rules(f):
    out = {}
    for sel, body in re.findall(r'([^{}]+)\{([^{}]*)\}', re.sub(r'/\*.*?\*/', '', open(os.path.join(D, f), encoding='utf8').read(), flags=re.S)):
        for s in sel.split(','):
            out.setdefault(s.strip(), {}).update(re.findall(r'(--[\w-]+):([^;]+)', body))
    return out
def rgb(h):
    h = h.lstrip('#'); h = ''.join(c * 2 for c in h) if len(h) == 3 else h
    return [int(h[i:i + 2], 16) / 255 for i in (0, 2, 4)]
lin = lambda c: [x / 12.92 if x <= .04045 else ((x + .055) / 1.055) ** 2.4 for x in c]
lum = lambda h: sum(a * b for a, b in zip((.2126, .7152, .0722), lin(rgb(h))))
def contrast(a, b):
    a, b = sorted((lum(a), lum(b)), reverse=True); return (a + .05) / (b + .05)
# Machado e outros (2009), severidade total.
CVD = {'normal': ((1, 0, 0), (0, 1, 0), (0, 0, 1)), 'protanopia': ((.152286, 1.052583, -.204868), (.114503, .786281, .099216), (-.003882, -.048116, 1.051998)),
       'deuteranopia': ((.367322, .860646, -.227968), (.280085, .672501, .047413), (-.01182, .04294, .968881))}
def oklab(h, kind):
    c = lin(rgb(h)); r, g, b = (min(1, max(0, sum(m * x for m, x in zip(row, c)))) for row in CVD[kind])
    l, m, s = ((x * r + y * g + z * b) ** (1 / 3) for x, y, z in ((.4122214708, .5363325363, .0514459929), (.2119034982, .6806995451, .1073969566), (.0883024619, .2817188376, .6299787005)))
    return (.2104542553 * l + .793617785 * m - .0040720468 * s, 1.9779984951 * l - 2.428592205 * m + .4505937099 * s, .0259040371 * l + .7827717662 * m - .808675766 * s)
dist = lambda a, b, k: 100 * sum((x - y) ** 2 for x, y in zip(oklab(a, k), oklab(b, k))) ** .5
light, dark = rules('temas.css'), rules('escuro.css')
names = re.findall(r"'(\w+)' => '", re.search(r'NAMES = \[(.*?)\];', open(os.path.join(D, '../app/src/Theme.php'), encoding='utf8').read(), re.S).group(1))
bad = n = 0
for name, mode in itertools.product(names, ('claro', 'escuro')):
    v = {}
    for sheet in (light, dark)[:1 if mode == 'claro' else 2]:
        assert f'[data-tema={name}]' in sheet, f'{name} sem cores em {mode}'
        v |= sheet['[data-tema]'] | sheet[f'[data-tema={name}]']
    tests = [(f'{a} em {b}', contrast(v['--' + a], v['--' + b]), 4.5) for a in ('ink', 'soft', 'in', 'out', 'inv', 'bad') for b in ('bg', 'tint')]
    tests += [(f'{a} em {b}', contrast(v['--' + a], v['--' + b]), t) for a, b, t in (('acc-ink', 'acc', 4.5), ('side-ink', 'side', 4.5), ('bad', 'bad-bg', 4.5), ('ink', 'bad-bg', 4.5), ('out', 'bad-bg', 4.5), ('ink', 'field', 4.5), ('edge', 'bg', 3), ('acc', 'bg', 3))]
    tests += [(f'despesa e {b} ({k})', dist(v['--out'], v['--' + c], k), 15) for b, c in (('receita', 'in'), ('investimento', 'inv')) for k in CVD]
    for what, got, need in tests:
        n += 1
        if got < need: bad += 1; print(f'FALHA {name} {mode}: {what} = {got:.2f}, precisa de {need}')
print(f'{n - bad} de {n} passaram'); sys.exit(bool(bad))
