#!/usr/bin/env python3
"""Перенос даних novatech-sto: OpenCart 2.1 (old2, nc_) -> OpenCart 3.0.4.1 (oc3, oc_).
Запуск: python3 migrate.py  (MariaDB локально, sudo mysql)."""
import subprocess, sys

OLD, NEW = 'old2', 'oc3'

def q(sql, db=NEW):
    r = subprocess.run(['sudo', 'mysql', '-N', db], input=sql, capture_output=True, text=True)
    if r.returncode:
        sys.exit('SQL ERROR: ' + r.stderr + '\n' + sql[:500])
    return [l.split('\t') for l in r.stdout.splitlines()]

def cols(db, t):
    return [r[0] for r in q(f"SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='{db}' AND TABLE_NAME='{t}' ORDER BY ORDINAL_POSITION", db)]

COPY = '''address attribute attribute_description attribute_group attribute_group_description
category category_description category_filter category_path category_to_store
country zone geo_zone zone_to_geo_zone location
coupon coupon_category coupon_history coupon_product currency
custom_field custom_field_customer_group custom_field_description custom_field_value custom_field_value_description
customer customer_group customer_group_description customer_history customer_ip customer_reward customer_transaction customer_wishlist
download download_description filter filter_description filter_group filter_group_description
information information_description information_to_store
length_class length_class_description weight_class weight_class_description
manufacturer manufacturer_to_store
option option_description option_value option_value_description
order order_history order_option order_product order_recurring order_recurring_transaction order_status order_total order_voucher
product product_attribute product_description product_discount product_filter product_image product_option product_option_value
product_recurring product_related product_reward product_special product_to_category product_to_download product_to_store
recurring recurring_description return return_action return_history return_reason return_status review stock_status
tax_class tax_rate tax_rate_to_customer_group tax_rule voucher voucher_history voucher_theme voucher_theme_description'''.split()

def copy_table(t):
    a = cols(NEW, 'oc_' + t); b = cols(OLD, 'nc_' + t)
    common = [c for c in a if c in b]
    cl = ', '.join(f'`{c}`' for c in common)
    q(f"SET SESSION sql_mode=''; TRUNCATE `oc_{t}`; INSERT INTO `{NEW}`.`oc_{t}` ({cl}) SELECT {cl} FROM `{OLD}`.`nc_{t}`;")
    n = q(f"SELECT COUNT(*) FROM `oc_{t}`")[0][0]
    print(f'  {t}: {n}')

print('1. Копіюю таблиці')
for t in COPY:
    copy_table(t)

print('2. Особливі поля')
# customer: approved (OC2) -> status лишається; мова клієнта = українська
q("UPDATE oc_customer SET language_id=113")
# customer_activity: activity_id -> customer_activity_id
q(f"SET SESSION sql_mode=''; TRUNCATE oc_customer_activity; INSERT INTO oc_customer_activity (customer_activity_id, customer_id, `key`, data, ip, date_added) SELECT activity_id, customer_id, `key`, data, ip, date_added FROM {OLD}.nc_customer_activity")

# SEO H1 зі старого ocStore -> нова колонка meta_h1 (тема показує її як H1)
for t in ('product_description', 'category_description', 'information_description'):
    if 'meta_h1' not in cols(NEW, 'oc_' + t):
        q(f"ALTER TABLE oc_{t} ADD meta_h1 VARCHAR(255) NOT NULL DEFAULT ''")
    key = 'product_id' if t.startswith('product') else ('category_id' if t.startswith('category') else 'information_id')
    q(f"UPDATE oc_{t} n JOIN {OLD}.nc_{t} o ON o.{key}=n.{key} AND o.language_id=n.language_id SET n.meta_h1=o.seo_h1 WHERE o.seo_h1<>''")
    print(f'  {t}.meta_h1:', q(f"SELECT COUNT(*) FROM oc_{t} WHERE meta_h1<>''")[0][0])

# Головна категорія товару (для «хлібних крихт»): зберігаємо як окрему таблицю
q(f"DROP TABLE IF EXISTS oc_nt_product_main_category; CREATE TABLE oc_nt_product_main_category (product_id INT PRIMARY KEY, category_id INT NOT NULL) ENGINE=InnoDB; INSERT IGNORE INTO oc_nt_product_main_category SELECT product_id, category_id FROM {OLD}.nc_product_to_category WHERE main_category=1")

print('3. Мови')
q("""TRUNCATE oc_language;
INSERT INTO oc_language (language_id,name,code,locale,image,directory,sort_order,status) VALUES
(113,'Українська','uk-ua','uk_UA.UTF-8,uk_UA,ukrainian','','',1,1),
(1,'Русский','ru-ru','ru_RU.UTF-8,ru_RU,russian','','',2,1);""")

print('4. Новини і статті блогу -> інформаційні сторінки з тими ж адресами')
news = q(f"SELECT n.news_id FROM {OLD}.nc_news n")
q("DROP TABLE IF EXISTS oc_nt_article_map; CREATE TABLE oc_nt_article_map (src VARCHAR(32) PRIMARY KEY, information_id INT) ENGINE=InnoDB")
ncols = cols(OLD, 'nc_news_description')
print('  news_description cols:', ncols)
q("ALTER TABLE oc_information_description MODIFY title VARCHAR(255) NOT NULL")
q("DELETE FROM oc_information WHERE information_id>=900; DELETE FROM oc_information_description WHERE information_id>=900; DELETE FROM oc_information_to_store WHERE information_id>=900")
for (nid,) in news:
    iid = 900 + int(nid)
    q(f"""INSERT INTO oc_information (information_id,bottom,sort_order,status) SELECT {iid},0,0,status FROM {OLD}.nc_news WHERE news_id={nid};
INSERT INTO oc_information_description (information_id,language_id,title,description,meta_title,meta_description,meta_keyword,meta_h1)
 SELECT {iid},language_id,title,description,meta_title,meta_description,meta_keyword,meta_h1 FROM {OLD}.nc_news_description WHERE news_id={nid};
INSERT INTO oc_information_to_store VALUES ({iid},0);
INSERT INTO oc_nt_article_map VALUES ('news_id={nid}',{iid});""")
for (aid,) in q(f"SELECT article_id FROM {OLD}.nc_easy_blog_article"):
    iid = 950 + int(aid)
    q(f"""INSERT INTO oc_information (information_id,bottom,sort_order,status) SELECT {iid},0,0,status FROM {OLD}.nc_easy_blog_article WHERE article_id={aid};
INSERT INTO oc_information_description (information_id,language_id,title,description,meta_title,meta_description,meta_keyword)
 SELECT {iid},language_id,name,description,meta_title,meta_description,meta_keyword FROM {OLD}.nc_easy_blog_article_description WHERE article_id={aid} AND language_id IN (1,113);
INSERT INTO oc_information_to_store VALUES ({iid},0);
INSERT INTO oc_nt_article_map VALUES ('article_id={aid}',{iid});""")
print('  info pages from news/blog:', q("SELECT COUNT(*) FROM oc_nt_article_map")[0][0])

print('5. SEO-адреси (як SEO Pro: останній запис у таблиці перемагає, малими літерами)')
rows = q("SELECT `query`, LOWER(`keyword`) FROM nc_url_alias", OLD)
queries = {}
for r in rows:
    query = r[0]; kw = r[1] if len(r) > 1 else ''
    queries[query] = kw
amap = dict(q("SELECT src, information_id FROM oc_nt_article_map"))
vals = []
def esc(s): return s.replace('\\', '\\\\').replace("'", "\\'")
for query, kw in queries.items():
    if query in amap:
        query = f'information_id={amap[query]}'
    if kw == '' and query != 'common/home':
        continue
    for lang in (113, 1):
        vals.append(f"(0,{lang},'{esc(query)}','{esc(kw)}')")
q("TRUNCATE oc_seo_url")
for i in range(0, len(vals), 2000):
    q("INSERT INTO oc_seo_url (store_id,language_id,`query`,keyword) VALUES " + ','.join(vals[i:i+2000]))
print('  seo_url rows:', q("SELECT COUNT(*) FROM oc_seo_url")[0][0])

print('6. Налаштування магазину')
keep = ['config_name','config_owner','config_address','config_email','config_telephone','config_fax','config_open','config_comment',
        'config_meta_title','config_meta_description','config_meta_keyword','config_country_id','config_zone_id','config_currency',
        'config_customer_group_id','config_order_status_id','config_complete_status','config_processing_status','config_stock_display',
        'config_stock_checkout','config_logo','config_icon','config_product_description_length','config_review_status','config_return_status_id']
kl = ",".join("'%s'" % k for k in keep)
q(f"DELETE FROM oc_setting WHERE store_id=0 AND `key` IN ({kl}); INSERT INTO oc_setting (store_id,code,`key`,value,serialized) SELECT 0,'config',`key`,value,0 FROM {OLD}.nc_setting WHERE store_id=0 AND serialized=0 AND `key` IN ({kl})")
for k, v in {'config_language':'uk-ua','config_admin_language':'uk-ua','config_seo_url':'1','config_telephone':'096 881 18 33'}.items():
    q(f"DELETE FROM oc_setting WHERE store_id=0 AND `key`='{k}'; INSERT INTO oc_setting (store_id,code,`key`,value,serialized) VALUES (0,'config','{k}','{esc(v)}',0)")
print('  meta_title:', q("SELECT value FROM oc_setting WHERE `key`='config_meta_title'"))
print('Готово')

print('7. Доповнення')
# статті з новин були лише російською -> копія для української (як і показував старий сайт)
q("INSERT IGNORE INTO oc_information_description (information_id,language_id,title,description,meta_title,meta_description,meta_keyword,meta_h1) SELECT information_id,113,title,description,meta_title,meta_description,meta_keyword,meta_h1 FROM oc_information_description WHERE language_id=1 AND information_id>=900")
# демо-модулі OpenCart на головній (слайдшоу, рекомендовані, карусель) — головну будує тема
q("DELETE lm FROM oc_layout_module lm JOIN oc_layout_route lr ON lr.layout_id=lm.layout_id WHERE lr.route='common/home'")
# статуси замовлень для звітів (у старій базі були серіалізовані)
for k in ('config_complete_status', 'config_processing_status'):
    v = q(f"SELECT value FROM nc_setting WHERE store_id=0 AND `key`='{k}'", OLD)
    import json
    php = subprocess.run(['php','-r','$v=@unserialize(stream_get_contents(STDIN)); echo json_encode(is_array($v)?array_values($v):array());'], input=v[0][0] if v else '', capture_output=True, text=True).stdout or '[]'
    if php == '[]': php = '["5"]' if k == 'config_complete_status' else '["2","3","1","12","5"]'
    q(f"DELETE FROM oc_setting WHERE store_id=0 AND `key`='{k}'; INSERT INTO oc_setting (store_id,code,`key`,value,serialized) VALUES (0,'config','{k}','{php}',1)")
    print(' ', k, php)
q("DELETE lm FROM oc_layout_module lm WHERE lm.code LIKE 'banner.%' OR lm.code LIKE 'carousel.%' OR lm.code LIKE 'slideshow.%' OR lm.code LIKE 'featured.%'")
# адміністратори зі старого сайту (паролі ті самі; OpenCart 3 приймає старий формат sha1+salt)
q(f"DELETE FROM oc_user; INSERT INTO oc_user (user_id,user_group_id,username,password,salt,firstname,lastname,email,image,code,ip,status,date_added) SELECT user_id,1,username,password,salt,firstname,lastname,email,image,code,ip,status,date_added FROM {OLD}.nc_user")
print('  users:', q("SELECT GROUP_CONCAT(username) FROM oc_user")[0][0])
