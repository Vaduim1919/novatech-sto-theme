#!/usr/bin/env python3
"""Генерує шаблони теми Novatech зі шматків.
OpenCart 3.0.4 рендерить Twig з одного файлу (include не працює), тому картку товару
вбудовуємо в кожен шаблон. Запуск: python3 tools/gen.py <шлях до default/template OC3>"""
import re, sys, os
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
T = os.path.join(ROOT, 'src/upload/catalog/view/theme/novatech/template')
DEF = sys.argv[1] if len(sys.argv) > 1 else '/home/claude/nt/site/catalog/view/theme/default/template'
card = open(os.path.join(ROOT, 'tools/card.twig')).read().strip()

def put(rel, text):
    p = os.path.join(T, rel); os.makedirs(os.path.dirname(p), exist_ok=True)
    open(p, 'w').write(text.replace('<!--NT:CARD-->', card)); print('  ', rel)

# власні шаблони з tools/src
for f in ['category.twig']:
    put('product/' + f, open(os.path.join(ROOT, 'tools/src', f)).read())
put('common/home.twig', open(os.path.join(T, 'common/home.twig')).read() if '<!--NT:CARD-->' in open(os.path.join(T, 'common/home.twig')).read() else open(os.path.join(ROOT, 'tools/src/home.twig')).read())

def replace_loop(text, start_pat, repl):
    """Знаходить '<div class="row">…{% for product in products %}' і замінює весь збалансований цикл + закриваючий </div>."""
    m = re.search(start_pat, text, re.S)
    if not m: return text, 0
    i = m.end(); depth = 1
    tok = re.compile(r'\{%\s*(for|endfor)\b')
    while depth:
        t = tok.search(text, i)
        if not t: return text, 0
        depth += 1 if t.group(1) == 'for' else -1
        i = t.end()
    end = text.index('%}', i) + 2
    close = re.compile(r'\s*</div>').match(text, end)
    end = close.end() if close else end
    return text[:m.start()] + repl + text[end:], 1
TOOLS = re.compile(r'<div class="col-md-2 col-sm-6 hidden-xs">.*?</div>\s*</div>', re.S)
GRID = '<div class="nt-grid">{% for product in products %}<!--NT:CARD-->{% endfor %}</div>'

for rel in ['product/search.twig', 'product/special.twig', 'product/manufacturer_info.twig',
            'extension/module/featured.twig', 'extension/module/bestseller.twig', 'extension/module/latest.twig', 'extension/module/special.twig']:
    s = open(os.path.join(DEF, rel)).read()
    s2, n = replace_loop(s, r'<div class="row">\s*\{% for product in products %\}', GRID)
    if n != 1:
        sys.exit('no product loop in ' + rel)
    s2 = TOOLS.sub('', s2, count=1)
    s2 = s2.replace('<div id="product-search" class="container">', '<div id="product-search" class="nt-wrap nt-page">')
    s2 = s2.replace('<div id="product-special" class="container">', '<div id="product-special" class="nt-wrap nt-page">')
    s2 = s2.replace('<div id="product-manufacturer" class="container">', '<div id="product-manufacturer" class="nt-wrap nt-page">')
    s2 = re.sub(r'<h(2|1)>\{\{ heading_title \}\}</h\1>', '<h1 class="nt-h1">{{ heading_title }}</h1>', s2, count=1)
    put(rel, s2)

# ---------- сторінка товару: на базі default, зі збереженням id для common.js
s = open(os.path.join(DEF, 'product/product.twig')).read()
s = s.replace('<div id="product-product" class="container">', '<div id="product-product" class="nt-wrap nt-page nt-product">', 1)
s = s.replace('<ul class="breadcrumb">', '<ul class="breadcrumb nt-crumbs">', 1)
# H1 над усім, у правій колонці лишаємо бренд/код/наявність
s = s.replace('<div id="content" class="{{ class }}">{{ content_top }}', '<div id="content" class="{{ class }}">{{ content_top }}\n      <h1 class="nt-h1 nt-product-h1">{{ heading_title }}</h1>', 1)
s = s.replace('          <h1>{{ heading_title }}</h1>\n', '', 1)
s = s.replace('''          <div class="btn-group">
            <button type="button" data-toggle="tooltip" class="btn btn-default" title="{{ button_wishlist }}" onclick="wishlist.add('{{ product_id }}');"><i class="fa fa-heart"></i></button>
            <button type="button" data-toggle="tooltip" class="btn btn-default" title="{{ button_compare }}" onclick="compare.add('{{ product_id }}');"><i class="fa fa-exchange"></i></button>
          </div>
''', '''          <div class="nt-buybox">
          <div class="nt-buybox-top">
            <span class="nt-stock{{ nt_in_stock ? '' : ' nt-stock-off' }}">{{ stock }}</span>
            <span class="nt-buybox-acts">
              <button type="button" class="nt-icon-btn" title="{{ button_wishlist }}" aria-label="{{ button_wishlist }}" onclick="wishlist.add('{{ product_id }}');"><i class="fa fa-heart-o"></i></button>
              <button type="button" class="nt-icon-btn" title="{{ button_compare }}" aria-label="{{ button_compare }}" onclick="compare.add('{{ product_id }}');"><i class="fa fa-bar-chart"></i></button>
            </span>
          </div>
''', 1)
s = s.replace('''            <li>{{ text_stock }} {{ stock }}</li>
''', '', 1)
s = s.replace('<ul class="list-unstyled">\n            {% if manufacturer %}', '<ul class="list-unstyled nt-specs">\n            {% if manufacturer %}', 1)
s = s.replace('<ul class="list-unstyled">\n            {% if not special %}', '<ul class="list-unstyled nt-pricebox">\n            {% if not special %}', 1)
s = s.replace('<h2>{{ price }}</h2>', '<span class="nt-price nt-price-lg">{{ price }}</span>', 1)
s = s.replace('<li><span style="text-decoration: line-through;">{{ price }}</span></li>', '<li><s class="nt-old">{{ price }}</s></li>', 1)
s = s.replace('<h2>{{ special }}</h2>', '<span class="nt-price nt-price-lg nt-price-new">{{ special }}</span>', 1)
s = s.replace('class="btn btn-primary btn-lg btn-block">{{ button_cart }}</button>', 'class="nt-btn nt-btn-lg nt-btn-block"><i class="fa fa-shopping-cart"></i> {{ button_cart }}</button>\n              <a href="tel:{{ nt.phone_tel }}" class="nt-btn nt-btn-light nt-btn-block nt-btn-call">{{ nt.t.text_consult }}: {{ nt.phone }}</a>', 1)
# закриваємо nt-buybox перед рейтингом
s = s.replace('''            {% endif %}</div>
          {% if review_status %}
          <div class="rating">''', '''            {% endif %}</div>
          <ul class="nt-trust"><li>{{ nt.t.perk1_t }}</li><li>{{ nt.t.perk3_t }}</li><li>{{ nt.t.perk2_t }}</li></ul>
          </div>
          {% if review_status %}
          <div class="rating">''', 1)
# схожі товари: сітка карток
s, n = replace_loop(s, r'<h3>\{\{ text_related \}\}</h3>\s*<div class="row"> \{% set i = 0 %\}\s*\{% for product in products %\}', '<h2 class="nt-h2">{{ text_related }}</h2>\n      <div class="nt-grid">{% for product in products %}<!--NT:CARD-->{% endfor %}</div>')
if n != 1: sys.exit('related block not found')
# липка панель «ціна + купити» на телефоні
s = s.replace('{{ footer }}', '''<div class="nt-sticky-buy" id="nt-sticky-buy"><span class="nt-price">{{ special ? special : price }}</span><button type="button" class="nt-btn" onclick="$('#button-cart').trigger('click');"><i class="fa fa-shopping-cart"></i> {{ button_cart }}</button></div>
{{ footer }}''', 1)
s = s.replace('''            {% if tax %}
            <li>{{ text_tax }} {{ tax }}</li>
            {% endif %}''', '', 1)
put('product/product.twig', s)
