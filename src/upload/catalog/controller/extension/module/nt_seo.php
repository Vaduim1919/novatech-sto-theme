<?php
/**
 * Novatech SEO URL — адреси 1 в 1 як на старому сайті (OpenCart 2.1 + SEO Pro):
 *  - товар, бренд, інфосторінка:  /keyword            (без слеша в кінці)
 *  - категорія:                    /parent/child/      (вкладені, зі слешем)
 *  - службові сторінки:            /shopping-cart/     (зі слешем)
 *  - українська — основна мова без префікса, російська — з префіксом /ru/
 *  - старі адреси index.php?route=... з наявним SEO-ключем -> 301 на SEO-адресу
 * Викликається з catalog/controller/startup/seo_url.php (див. README).
 */
class ControllerExtensionModuleNtSeo extends Controller {
	/** URL-префікс => код мови OpenCart 3 */
	private $prefixes = array('ru' => 'ru-ru');
	private $default_code = 'uk-ua';
	private static $map = null;
	private static $category_paths = array();
	private $asis_routes = array('error/not_found', 'product/product/review', 'product/product/write', 'information/information/agree',
		'extension/module/nt_seo/sitemap', 'common/currency/currency', 'common/language/language');

	public function startup() {
		$this->loadMap();

		$prefix = '';
		$route_ = isset($this->request->get['_route_']) ? (string)$this->request->get['_route_'] : null;

		if ($route_ !== null) {
			$tokens = explode('/', $route_);

			if (isset($this->prefixes[$tokens[0]])) {
				$prefix = $tokens[0];
				$route_ = (string)substr($route_, strlen($prefix) + 1);
			} elseif ($tokens[0] === 'uk') {
				// /uk/... була службовою адресою основної мови -> 301 без префікса
				$this->redirect301($this->config->get('config_url') . ltrim((string)substr($route_, 3), '/'));
			}
		}

		$this->setLanguage($prefix ? $this->prefixes[$prefix] : $this->default_code);

		if (!$this->config->get('config_seo_url')) {
			return;
		}

		$this->url->addRewrite($this);

		// sitemap.xml і стара адреса карти сайту
		if ($route_ === 'sitemap.xml' || (isset($this->request->get['route']) && in_array($this->request->get['route'], array('feed/sitemap_pro', 'feed/google_sitemap')))) {
			$this->request->get['route'] = 'extension/module/nt_seo/sitemap';
			unset($this->request->get['_route_']);
			return;
		}

		if ($route_ === null || trim($route_, '/') === '' || $route_ === 'index.php') {
			unset($this->request->get['_route_']);
			$this->validate();
			return;
		}

		unset($this->request->get['_route_']);

		$parts = explode('/', trim(utf8_strtolower(rawurldecode($route_)), '/'));
		$last = array_pop($parts);
		// ключ може містити крапку (…-6.28e+48, …(шт.)) — спершу шукаємо повністю, потім без «розширення»
		if ($this->keywordToQuery($last) === null && strpos($last, '.') !== false) {
			$last = substr($last, 0, strpos($last, '.'));
		}
		$parts[] = $last;

		$queries = array();

		foreach ($parts as $part) {
			$query = $this->keywordToQuery($part);

			if ($query === null) {
				$this->request->get['route'] = 'error/not_found';
				return;
			}

			$queries[] = $query;
		}

		foreach ($queries as $query) {
			$url = explode('=', $query, 2);

			if ($url[0] == 'category_id') {
				$this->request->get['path'] = isset($this->request->get['path']) ? $this->request->get['path'] . '_' . $url[1] : $url[1];
			} elseif (count($url) > 1) {
				$this->request->get[$url[0]] = $url[1];
			} else {
				$this->request->get['route'] = $query;
			}
		}

		if (isset($this->request->get['product_id'])) {
			$this->request->get['route'] = 'product/product';
		} elseif (isset($this->request->get['path'])) {
			$this->request->get['route'] = 'product/category';
		} elseif (isset($this->request->get['manufacturer_id'])) {
			$this->request->get['route'] = 'product/manufacturer/info';
		} elseif (isset($this->request->get['information_id'])) {
			$this->request->get['route'] = 'information/information';
		}

		$this->validate();
	}

	/** Перетворює внутрішнє посилання index.php?route=... на SEO-адресу. */
	public function rewrite($link) {
		$component = parse_url(str_replace('&amp;', '&', $link));

		if (empty($component['query'])) {
			return $link;
		}

		$data = array();
		parse_str($component['query'], $data);

		if (!isset($data['route'])) {
			return $link;
		}

		$code = isset($data['nt_lang']) ? $data['nt_lang'] : $this->config->get('config_language');
		unset($data['nt_lang']);
		$lang_prefix = array_search($code, $this->prefixes);
		$lang_prefix = $lang_prefix ? $lang_prefix . '/' : '';
		$language_id = $this->languageIdByCode($code);

		$base = (isset($component['scheme']) && $component['scheme'] == 'https') ? $this->config->get('config_ssl') : $this->config->get('config_url');

		$route = $data['route'];
		unset($data['route']);

		switch ($route) {
			case 'common/home':
				return $base . $lang_prefix;
			case 'product/product':
				if (isset($data['product_id'])) {
					$keep = array('product_id', 'tracking', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content');
					$data = array_intersect_key($data, array_flip($keep));
				}
				break;
			case 'product/category':
				if (isset($data['path'])) {
					$ids = explode('_', $data['path']);
					$data['path'] = $this->getPathByCategory((int)end($ids));
					if (!$data['path']) return $link;
				}
				break;
		}

		if (in_array($route, $this->asis_routes)) {
			return $link;
		}

		$plain = $data; // для адреси без SEO-ключа (як index.php?route=product/product&product_id=178)
		$queries = array();
		$postfix = false;

		foreach ($data as $key => $value) {
			switch ($key) {
				case 'product_id':
				case 'manufacturer_id':
				case 'information_id':
					$queries[] = $key . '=' . $value;
					unset($data[$key]);
					$postfix = true;
					break;
				case 'path':
					foreach (explode('_', $value) as $category_id) {
						$queries[] = 'category_id=' . (int)$category_id;
					}
					unset($data[$key]);
					break;
				case 'page':
					if ((int)$value <= 1) unset($data[$key]);
					break;
			}
		}

		if (!$queries) {
			$queries[] = $route;
		}

		$seo = '';

		foreach ($queries as $query) {
			$keyword = $this->queryToKeyword($query, $language_id);

			if ($keyword === null || $keyword === '') {
				// немає ключа — лишаємо стандартну адресу (як було на старому сайті)
				$out = $base . $lang_prefix . 'index.php?route=' . $route;
				if (isset($plain['page']) && (int)$plain['page'] <= 1) unset($plain['page']);
				if ($plain) $out .= '&amp;' . urldecode(http_build_query($plain, '', '&amp;'));
				return $out;
			}

			$seo .= '/' . rawurlencode($keyword);
		}

		$seo = $base . $lang_prefix . ltrim($seo, '/') . ($postfix ? '' : '/');

		if ($data) {
			$seo .= '?' . urldecode(http_build_query($data, '', '&amp;'));
		}

		return $seo;
	}

	/** Посилання на поточну сторінку кожною мовою (для перемикача мов і hreflang). */
	public function alternates() {
		$route = isset($this->request->get['route']) ? $this->request->get['route'] : 'common/home';
		$args = $this->request->get;
		unset($args['route'], $args['_route_']);

		$result = array();

		foreach (array($this->default_code => 'uk', $this->prefixes['ru'] => 'ru') as $code => $hreflang) {
			$args['nt_lang'] = $code;
			$result[$code] = array(
				'hreflang' => $hreflang,
				'href'     => $this->url->link($route, urldecode(http_build_query($args, '', '&')), true),
				'active'   => $code == $this->config->get('config_language')
			);
		}

		return $result;
	}

	/** XML-карта сайту за старою адресою index.php?route=feed/sitemap_pro та /sitemap.xml */
	public function sitemap() {
		$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$out .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		$add = function ($loc, $freq, $prio) use (&$out) {
			$out .= '<url><loc>' . htmlspecialchars($loc, ENT_XML1, 'UTF-8') . '</loc><changefreq>' . $freq . '</changefreq><priority>' . $prio . '</priority></url>' . "\n";
		};

		$add($this->url->link('common/home', '', true), 'daily', '1.0');

		$q = $this->db->query("SELECT c.category_id FROM " . DB_PREFIX . "category c LEFT JOIN " . DB_PREFIX . "category_to_store c2s ON c.category_id=c2s.category_id WHERE c.status=1 AND c2s.store_id='" . (int)$this->config->get('config_store_id') . "' ORDER BY c.parent_id, c.sort_order");
		foreach ($q->rows as $r) $add(str_replace('&amp;', '&', $this->url->link('product/category', 'path=' . $r['category_id'], true)), 'weekly', '0.7');

		$q = $this->db->query("SELECT p.product_id FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "product_to_store p2s ON p.product_id=p2s.product_id WHERE p.status=1 AND p.date_available<=NOW() AND p2s.store_id='" . (int)$this->config->get('config_store_id') . "' ORDER BY p.product_id");
		foreach ($q->rows as $r) $add(str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . $r['product_id'], true)), 'weekly', '1.0');

		$q = $this->db->query("SELECT manufacturer_id FROM " . DB_PREFIX . "manufacturer");
		foreach ($q->rows as $r) $add(str_replace('&amp;', '&', $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $r['manufacturer_id'], true)), 'weekly', '0.7');

		$q = $this->db->query("SELECT information_id FROM " . DB_PREFIX . "information WHERE status=1");
		foreach ($q->rows as $r) $add(str_replace('&amp;', '&', $this->url->link('information/information', 'information_id=' . $r['information_id'], true)), 'monthly', '0.5');

		$out .= '</urlset>';

		$this->response->addHeader('Content-Type: application/xml; charset=utf-8');
		$this->response->setOutput($out);
	}

	/* ---------------- службові ---------------- */

	private function setLanguage($code) {
		$this->load->model('localisation/language');
		$languages = $this->model_localisation_language->getLanguages();

		if (!isset($languages[$code])) {
			return;
		}

		$this->session->data['language'] = $code;
		$this->config->set('config_language_id', $languages[$code]['language_id']);
		$this->config->set('config_language', $code);

		$language = new Language($code);
		$language->load($code);
		$this->registry->set('language', $language);
	}

	private function languageIdByCode($code) {
		static $ids = array();
		if (!isset($ids[$code])) {
			$q = $this->db->query("SELECT language_id FROM " . DB_PREFIX . "language WHERE code='" . $this->db->escape($code) . "'");
			$ids[$code] = $q->num_rows ? (int)$q->row['language_id'] : (int)$this->config->get('config_language_id');
		}
		return $ids[$code];
	}

	private function loadMap() {
		if (self::$map !== null) return;

		$store_id = (int)$this->config->get('config_store_id');
		$v = $this->db->query("SELECT COUNT(*) AS c, COALESCE(MAX(seo_url_id),0) AS m FROM " . DB_PREFIX . "seo_url WHERE store_id='" . $store_id . "'")->row;
		$cache_key = 'nt_seo.' . $store_id . '.' . $v['c'] . '.' . $v['m'];
		$map = $this->cache->get($cache_key);

		if (!$map) {
			$map = array('k' => array(), 'q' => array());
			$q = $this->db->query("SELECT language_id, `query`, LOWER(keyword) AS keyword FROM " . DB_PREFIX . "seo_url WHERE store_id='" . $store_id . "' ORDER BY seo_url_id");
			foreach ($q->rows as $r) {
				if ($r['keyword'] !== '') {
					$map['k'][$r['keyword']][(int)$r['language_id']] = $r['query'];
				}
				$map['q'][$r['query']][(int)$r['language_id']] = $r['keyword'];
			}
			$this->cache->set($cache_key, $map);
		}

		self::$map = $map;
	}

	private function keywordToQuery($keyword) {
		if (!isset(self::$map['k'][$keyword])) return null;
		$row = self::$map['k'][$keyword];
		$lid = (int)$this->config->get('config_language_id');
		return isset($row[$lid]) ? $row[$lid] : reset($row);
	}

	private function queryToKeyword($query, $language_id) {
		if (!isset(self::$map['q'][$query])) return null;
		$row = self::$map['q'][$query];
		if (isset($row[$language_id]) && $row[$language_id] !== '') return $row[$language_id];
		foreach ($row as $kw) if ($kw !== '') return $kw;
		return '';
	}

	/** Шлях категорії, як у SEO Pro (до 3 рівнів). */
	private function getPathByCategory($category_id) {
		if ($category_id < 1) return false;
		if (!isset(self::$category_paths[$category_id])) {
			$q = $this->db->query("SELECT CONCAT_WS('_', t2.category_id, t1.category_id, t0.category_id) AS path FROM " . DB_PREFIX . "category t0 LEFT JOIN " . DB_PREFIX . "category t1 ON (t1.category_id = t0.parent_id) LEFT JOIN " . DB_PREFIX . "category t2 ON (t2.category_id = t1.parent_id) WHERE t0.category_id = '" . (int)$category_id . "'");
			self::$category_paths[$category_id] = $q->num_rows ? $q->row['path'] : false;
		}
		return self::$category_paths[$category_id];
	}

	/** 301 на канонічну адресу, якщо запит прийшов за іншою (як validate() у SEO Pro). */
	private function validate() {
		if (empty($this->request->get['route'])) {
			$this->request->get['route'] = 'common/home';
		}

		$route = $this->request->get['route'];

		if (in_array($route, $this->asis_routes) || strpos($route, 'api/') === 0 || strpos($route, 'extension/') === 0) return;
		if ($this->request->server['REQUEST_METHOD'] != 'GET') return;
		if (isset($this->request->server['HTTP_X_REQUESTED_WITH']) && strtolower($this->request->server['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') return;

		$args = $this->request->get;
		unset($args['route'], $args['_route_']);

		$https = $this->isHttps();
		$seo = str_replace('&amp;', '&', $this->url->link($route, urldecode(http_build_query($args, '', '&')), $https));

		$base = $https ? $this->config->get('config_ssl') : $this->config->get('config_url');
		$uri = html_entity_decode($this->request->server['REQUEST_URI'], ENT_QUOTES, 'UTF-8');
		$current = substr($base, 0, strpos($base, '/', 10)) . $uri;

		if (rawurldecode($current) != rawurldecode($seo)) {
			$this->redirect301($seo);
		}
	}

	private function isHttps() {
		$s = $this->request->server;
		return (!empty($s['HTTPS']) && ($s['HTTPS'] == 'on' || $s['HTTPS'] == '1')) || (!empty($s['HTTP_X_FORWARDED_PROTO']) && $s['HTTP_X_FORWARDED_PROTO'] == 'https');
	}

	private function redirect301($url) {
		if (headers_sent()) return;
		header('Location: ' . str_replace(array('&amp;', "\n", "\r"), array('&', '', ''), $url), true, 301);
		exit();
	}
}
