<?php
/**
 * Тема Novatech-STO: дані для шаблонів через подію catalog/view/(усі шаблони)/before (пріоритет 501, після event/theme).
 * Контролери ядра OpenCart не змінюються.
 */
class ControllerExtensionModuleNtTheme extends Controller {
	private static $done_header = false;

	public function view(&$route, &$data, &$code = '') {
		if (!$this->config->get('module_nt_theme_status')) {
			return;
		}

		$r = preg_replace('#^(default|novatech)/template/#', '', $route);

		$data['nt'] = $this->common();

		switch ($r) {
			case 'common/header':
				$this->header($data);
				break;
			case 'common/footer':
				$this->footer($data);
				break;
			case 'common/home':
				$this->home($data);
				break;
			case 'product/product':
				$this->h1($data, 'product', isset($this->request->get['product_id']) ? $this->request->get['product_id'] : 0);
				$this->productPage($data);
				break;
			case 'product/category':
				$path = isset($this->request->get['path']) ? explode('_', (string)$this->request->get['path']) : array(0);
				$this->h1($data, 'category', end($path));
				$this->categoryPage($data);
				break;
			case 'information/information':
				$this->h1($data, 'information', isset($this->request->get['information_id']) ? $this->request->get['information_id'] : 0);
				break;
		}

		if (!empty($data['products']) && is_array($data['products'])) {
			$data['products'] = $this->enrich($data['products']);
		}
	}

	/** Налаштування теми, доступні в усіх шаблонах як nt.* */
	private function common() {
		static $nt = null;

		if ($nt !== null) {
			return $nt;
		}

		$lang = $this->config->get('config_language');
		$this->load->language('extension/module/nt_theme', 'nt_lang');
		$l = $this->language->get('nt_lang');

		$phone = trim((string)$this->config->get('module_nt_theme_phone'));
		if ($phone === '') $phone = (string)$this->config->get('config_telephone');

		$nt = array(
			'version'   => is_file(DIR_TEMPLATE . 'novatech/VERSION') ? trim(file_get_contents(DIR_TEMPLATE . 'novatech/VERSION')) : '1',
			'path'      => 'catalog/view/theme/novatech/',
			'phone'     => $phone,
			'phone_tel' => '+38' . preg_replace('/\D+/', '', preg_replace('/^\+?38/', '', $phone)),
			'hours'     => (string)$this->config->get('module_nt_theme_hours'),
			'address'   => trim((string)$this->config->get('module_nt_theme_address')) ?: (string)$this->config->get('config_address'),
			'email'     => (string)$this->config->get('config_email'),
			'viber'     => (string)$this->config->get('module_nt_theme_viber'),
			'telegram'  => (string)$this->config->get('module_nt_theme_telegram'),
			'lang'      => $lang,
			't'         => $l ? $l->all() : array(),
			'home'      => $this->url->link('common/home'),
			'contact'   => $this->url->link('information/contact'),
			'special'   => $this->url->link('product/special'),
			'brands'    => $this->url->link('product/manufacturer'),
			'compare'   => $this->url->link('product/compare'),
			'wishlist'  => $this->url->link('account/wishlist', '', true),
			'account'   => $this->url->link('account/account', '', true),
			'cart'      => $this->url->link('checkout/cart'),
			'checkout'  => $this->url->link('checkout/checkout', '', true),
			'callback'  => $this->url->link('extension/module/nt_theme/callback', '', true)
		);

		return $nt;
	}

	private function header(&$data) {
		// мовні версії сторінки: перемикач і hreflang
		$data['nt_alternates'] = array();
		if (is_file(DIR_APPLICATION . 'controller/extension/module/nt_seo.php')) {
			$data['nt_alternates'] = $this->load->controller('extension/module/nt_seo/alternates');
		}

		$data['nt_head_code'] = html_entity_decode((string)$this->config->get('module_nt_theme_head_code'), ENT_QUOTES, 'UTF-8');
		$data['nt_menu'] = $this->menu();
		$data['nt_cart_count'] = $this->cart->countProducts() + (isset($this->session->data['vouchers']) ? count($this->session->data['vouchers']) : 0);
		$data['nt_wishlist_count'] = $this->customer->isLogged() ? 0 : (isset($this->session->data['wishlist']) ? count($this->session->data['wishlist']) : 0);
		$data['nt_compare_count'] = isset($this->session->data['compare']) ? count($this->session->data['compare']) : 0;
		$data['nt_route'] = isset($this->request->get['route']) ? $this->request->get['route'] : 'common/home';
		$data['nt_search'] = isset($this->request->get['search']) ? $this->request->get['search'] : '';
		$data['nt_search_url'] = $this->url->link('product/search');

		// інформаційні сторінки для верхнього меню (ті, що позначені «внизу»)
		$this->load->model('catalog/information');
		$data['informations'] = array();
		foreach ($this->model_catalog_information->getInformations() as $i) {
			if ($i['bottom']) {
				$data['informations'][] = array('title' => $i['title'], 'href' => $this->url->link('information/information', 'information_id=' . $i['information_id']));
			}
		}

		$jq = 'catalog/view/javascript/jquery/jquery-3.7.1.min.js';
		if (!is_file(DIR_APPLICATION . '../' . $jq)) {
			foreach (glob(DIR_APPLICATION . 'view/javascript/jquery/jquery-*.min.js') as $f) {
				$jq = 'catalog/view/javascript/jquery/' . basename($f);
				break;
			}
		}
		$data['nt_jquery'] = $jq;
	}

	private function footer(&$data) {
		$data['nt_menu'] = $this->menu();
		$data['nt_year'] = date('Y');
	}

	/** Дерево категорій для меню (2 рівні), з картинками розділів. */
	private function menu() {
		static $menu = null;
		if ($menu !== null) return $menu;

		$key = 'nt_theme.menu.' . (int)$this->config->get('config_language_id') . '.' . (int)$this->config->get('config_store_id');
		$menu = $this->cache->get($key);
		if (is_array($menu)) {
			foreach ($menu as &$m) {
				$m['href'] = $this->url->link('product/category', 'path=' . $m['category_id']);
				foreach ($m['children'] as &$c) $c['href'] = $this->url->link('product/category', 'path=' . $m['category_id'] . '_' . $c['category_id']);
			}
			return $menu;
		}

		$this->load->model('catalog/category');
		$this->load->model('tool/image');
		$menu = array();

		foreach ($this->model_catalog_category->getCategories(0) as $cat) {
			$children = array();
			foreach ($this->model_catalog_category->getCategories($cat['category_id']) as $child) {
				$children[] = array('category_id' => $child['category_id'], 'name' => $child['name'], 'href' => $this->url->link('product/category', 'path=' . $cat['category_id'] . '_' . $child['category_id']));
			}
			$menu[] = array(
				'category_id' => $cat['category_id'],
				'name'        => $cat['name'],
				'thumb'       => $cat['image'] && is_file(DIR_IMAGE . $cat['image']) ? $this->model_tool_image->resize($cat['image'], 96, 96) : '',
				'href'        => $this->url->link('product/category', 'path=' . $cat['category_id']),
				'children'    => $children
			);
		}

		$this->cache->set($key, $menu);
		return $menu;
	}

	private function home(&$data) {
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');
		$this->load->model('catalog/manufacturer');
		$this->load->model('tool/image');

		// Каталог зліва: розділи з картинками і назвами перших підкатегорій
		$data['nt_side'] = array();
		foreach ($this->menu() as $m) {
			$sub = array();
			foreach (array_slice($m['children'], 0, 2) as $ch) $sub[] = $ch['name'];
			$data['nt_side'][] = array('name' => $m['name'], 'thumb' => $m['thumb'], 'href' => $m['href'], 'sub' => implode(', ', $sub));
		}

		// Банери слайдера (налаштовуються в модулі теми)
		$slides = (array)$this->config->get('module_nt_theme_slides');
		$data['nt_slides'] = array();
		foreach ($slides as $s) {
			if (empty($s['title'])) continue;
			$img = '';
			if (!empty($s['image']) && is_file(DIR_IMAGE . $s['image'])) $img = $this->model_tool_image->resize($s['image'], 520, 420);
			$data['nt_slides'][] = array(
				'tag' => isset($s['tag']) ? $s['tag'] : '', 'title' => $s['title'], 'text' => isset($s['text']) ? $s['text'] : '',
				'button' => !empty($s['button']) ? $s['button'] : '', 'link' => !empty($s['link']) ? $s['link'] : $data['nt']['contact'], 'image' => $img
			);
		}

		// Популярні категорії: дочірні категорії перших розділів з картинками
		$tiles = array();
		$ids = array_filter(array_map('intval', explode(',', (string)$this->config->get('module_nt_theme_tiles'))));
		if ($ids) {
			foreach ($ids as $id) {
				$c = $this->model_catalog_category->getCategory($id);
				if ($c) $tiles[] = $c;
			}
		} else {
			foreach ($this->model_catalog_category->getCategories(0) as $top) {
				foreach ($this->model_catalog_category->getCategories($top['category_id']) as $c) {
					if ($c['image'] && count($tiles) < 12) $tiles[] = $c;
				}
			}
		}
		$data['nt_tiles'] = array();
		foreach ($tiles as $c) {
			$data['nt_tiles'][] = array(
				'name'  => $c['name'],
				'thumb' => $c['image'] && is_file(DIR_IMAGE . $c['image']) ? $this->model_tool_image->resize($c['image'], 220, 160) : '',
				'href'  => $this->url->link('product/category', 'path=' . $c['category_id'])
			);
		}

		// Хіти продажів з вкладками за розділами
		$hit_ids = array_filter(array_map('intval', explode(',', (string)$this->config->get('module_nt_theme_hits'))));
		if (!$hit_ids) {
			foreach ($this->model_catalog_product->getBestSellers(12) as $p) $hit_ids[] = (int)$p['product_id'];
		}
		if (count($hit_ids) < 8) {
			foreach ($this->model_catalog_product->getProducts(array('sort' => 'p.viewed', 'order' => 'DESC', 'start' => 0, 'limit' => 12)) as $p) {
				if (!in_array((int)$p['product_id'], $hit_ids)) $hit_ids[] = (int)$p['product_id'];
			}
		}
		$products = array();
		foreach (array_slice($hit_ids, 0, 12) as $id) {
			$p = $this->model_catalog_product->getProduct($id);
			if ($p) $products[] = $this->card($p);
		}
		$data['nt_hits'] = $this->enrich($products);

		// Бренди з логотипами
		$data['nt_brands'] = array();
		foreach ($this->model_catalog_manufacturer->getManufacturers(array('sort' => 'sort_order')) as $m) {
			if (count($data['nt_brands']) >= 12) break;
			if (!$m['image'] || !is_file(DIR_IMAGE . $m['image'])) continue;
			$data['nt_brands'][] = array('name' => $m['name'], 'thumb' => $this->model_tool_image->resize($m['image'], 180, 80), 'href' => $this->url->link('product/manufacturer/info', 'manufacturer_id=' . $m['manufacturer_id']));
		}

		// Статті (інформаційні сторінки)
		$this->load->model('catalog/information');
		$data['nt_articles'] = array();
		foreach (array_filter(array_map('intval', explode(',', (string)$this->config->get('module_nt_theme_articles')))) as $id) {
			$i = $this->model_catalog_information->getInformation($id);
			if (!$i) continue;
			$text = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($i['description'], ENT_QUOTES, 'UTF-8'))));
			$img = '';
			if (preg_match('/<img[^>]+src="([^"]+)"/i', html_entity_decode($i['description'], ENT_QUOTES, 'UTF-8'), $mm)) $img = $mm[1];
			$data['nt_articles'][] = array('title' => $i['title'], 'text' => utf8_substr($text, 0, 110) . '…', 'image' => $img, 'href' => $this->url->link('information/information', 'information_id=' . $id));
		}

		// SEO-текст головної
		$data['nt_seo_title'] = (string)$this->config->get('module_nt_theme_seo_title_' . $this->config->get('config_language'));
		$data['nt_seo_text'] = html_entity_decode((string)$this->config->get('module_nt_theme_seo_text_' . $this->config->get('config_language')), ENT_QUOTES, 'UTF-8');
		$data['nt_h1'] = $data['nt_seo_title'] ?: $this->config->get('config_name');
	}

	/** Картка товару в тому ж форматі, що й у списках OpenCart */
	private function card($p) {
		$this->load->model('tool/image');
		$w = $this->config->get('theme_' . $this->config->get('config_theme') . '_image_product_width') ?: 228;
		$h = $this->config->get('theme_' . $this->config->get('config_theme') . '_image_product_height') ?: 228;
		$thumb = $p['image'] && is_file(DIR_IMAGE . $p['image']) ? $this->model_tool_image->resize($p['image'], $w, $h) : $this->model_tool_image->resize('placeholder.png', $w, $h);
		$show = $this->customer->isLogged() || !$this->config->get('config_customer_price');
		$price = $show ? $this->currency->format($this->tax->calculate($p['price'], $p['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']) : false;
		$special = ($show && (float)$p['special']) ? $this->currency->format($this->tax->calculate($p['special'], $p['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']) : false;
		return array(
			'product_id' => $p['product_id'], 'thumb' => $thumb, 'name' => $p['name'], 'price' => $price, 'special' => $special,
			'minimum' => $p['minimum'] > 0 ? $p['minimum'] : 1, 'rating' => $p['rating'],
			'href' => $this->url->link('product/product', 'product_id=' . $p['product_id'])
		);
	}

	/** Додає до карток бренд, код (модель), наявність і наліпки одним запитом. */
	private function enrich($products) {
		$ids = array();
		foreach ($products as $p) if (isset($p['product_id'])) $ids[] = (int)$p['product_id'];
		if (!$ids) return $products;

		$q = $this->db->query("SELECT p.product_id, p.model, p.price AS raw_price, p.quantity, p.stock_status_id, p.date_added, m.name AS brand, ss.name AS stock_name
			FROM " . DB_PREFIX . "product p
			LEFT JOIN " . DB_PREFIX . "manufacturer m ON (m.manufacturer_id = p.manufacturer_id)
			LEFT JOIN " . DB_PREFIX . "stock_status ss ON (ss.stock_status_id = p.stock_status_id AND ss.language_id = '" . (int)$this->config->get('config_language_id') . "')
			WHERE p.product_id IN (" . implode(',', $ids) . ")");
		$info = array();
		foreach ($q->rows as $row) $info[$row['product_id']] = $row;

		$t = $this->common()['t'];
		$new_days = 45;

		foreach ($products as &$p) {
			if (!isset($p['product_id']) || !isset($info[$p['product_id']])) continue;
			$i = $info[$p['product_id']];
			// ціна 0 — показуємо «Ціну уточнюйте» замість «0.00 ₴»
			if ((float)$i['raw_price'] <= 0 && empty($p['special'])) $p['price'] = false;
			$p['brand'] = $i['brand'];
			$p['model'] = $i['model'];
			$p['in_stock'] = (int)$i['quantity'] > 0;
			$p['stock'] = (int)$i['quantity'] > 0 ? (isset($t['text_in_stock']) ? $t['text_in_stock'] : 'В наявності') : ($i['stock_name'] ?: (isset($t['text_on_order']) ? $t['text_on_order'] : 'Під замовлення'));
			$p['badge'] = '';
			if (!empty($p['special'])) {
				$p['badge'] = isset($t['badge_sale']) ? $t['badge_sale'] : 'АКЦІЯ';
				$p['badge_class'] = 'sale';
			} elseif (strtotime($i['date_added']) > time() - $new_days * 86400) {
				$p['badge'] = isset($t['badge_new']) ? $t['badge_new'] : 'НОВИНКА';
				$p['badge_class'] = 'new';
			}
		}

		return $products;
	}

	/** SEO H1 зі старого сайту (колонка meta_h1), якщо заповнений. */
	private function h1(&$data, $type, $id) {
		$id = (int)$id;
		if (!$id) return;
		$table = DB_PREFIX . $type . '_description';
		$exists = $this->db->query("SHOW COLUMNS FROM `" . $table . "` LIKE 'meta_h1'");
		if (!$exists->num_rows) return;
		$q = $this->db->query("SELECT meta_h1 FROM `" . $table . "` WHERE " . $type . "_id = '" . $id . "' AND language_id = '" . (int)$this->config->get('config_language_id') . "'");
		if ($q->num_rows && trim($q->row['meta_h1']) !== '') {
			$data['heading_title'] = $q->row['meta_h1'];
		}
	}

	private function productPage(&$data) {
		if (empty($this->request->get['product_id'])) return;
		$q = $this->db->query("SELECT p.quantity, m.name AS brand FROM " . DB_PREFIX . "product p LEFT JOIN " . DB_PREFIX . "manufacturer m ON (m.manufacturer_id = p.manufacturer_id) WHERE p.product_id = '" . (int)$this->request->get['product_id'] . "'");
		if ($q->num_rows) {
			$data['nt_in_stock'] = (int)$q->row['quantity'] > 0;
			$pr = $this->db->query("SELECT price FROM " . DB_PREFIX . "product WHERE product_id = '" . (int)$this->request->get['product_id'] . "'");
			if ($pr->num_rows && (float)$pr->row['price'] <= 0 && empty($data['special'])) $data['price'] = false;
			$data['nt_brand'] = $q->row['brand'];
		}
	}

	private function categoryPage(&$data) {
		// картинки підкатегорій для плиток
		if (!empty($data['categories'])) {
			$this->load->model('catalog/category');
			$this->load->model('tool/image');
			$path = isset($this->request->get['path']) ? (string)$this->request->get['path'] : '';
			$parent = explode('_', $path);
			$subs = $this->model_catalog_category->getCategories((int)end($parent));
			$img = array();
			foreach ($subs as $s) $img[$s['name']] = $s['image'];
			foreach ($data['categories'] as &$c) {
				$name = trim(preg_replace('/\s*\(\d+\)$/', '', $c['name']));
				$c['thumb'] = (!empty($img[$name]) && is_file(DIR_IMAGE . $img[$name])) ? $this->model_tool_image->resize($img[$name], 120, 90) : '';
				$c['title'] = $name;
			}
		}
	}

	/** «Замовити дзвінок»: записує заявку в історію і надсилає лист магазину. */
	public function callback() {
		$json = array();
		$phone = isset($this->request->post['phone']) ? trim((string)$this->request->post['phone']) : '';
		$name = isset($this->request->post['name']) ? trim((string)$this->request->post['name']) : '';
		$page = isset($this->request->post['page']) ? trim((string)$this->request->post['page']) : '';

		if ($this->request->server['REQUEST_METHOD'] != 'POST' || utf8_strlen(preg_replace('/\D+/', '', $phone)) < 10) {
			$json['error'] = 'phone';
		} elseif (!empty($this->session->data['nt_callback_time']) && time() - $this->session->data['nt_callback_time'] < 30) {
			$json['error'] = 'wait';
		} else {
			$this->session->data['nt_callback_time'] = time();
			$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "nt_callback` (`callback_id` INT AUTO_INCREMENT PRIMARY KEY, `name` VARCHAR(64), `phone` VARCHAR(32), `page` VARCHAR(255), `date_added` DATETIME) DEFAULT CHARSET=utf8mb4");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "nt_callback` SET name='" . $this->db->escape(utf8_substr($name, 0, 64)) . "', phone='" . $this->db->escape(utf8_substr($phone, 0, 32)) . "', page='" . $this->db->escape(utf8_substr($page, 0, 255)) . "', date_added=NOW()");

			try {
				$mail = new Mail($this->config->get('config_mail_engine'));
				$mail->parameter = $this->config->get('config_mail_parameter');
				$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
				$mail->smtp_username = $this->config->get('config_mail_smtp_username');
				$mail->smtp_password = html_entity_decode($this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
				$mail->smtp_port = $this->config->get('config_mail_smtp_port');
				$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');
				$mail->setTo($this->config->get('config_email'));
				$mail->setFrom($this->config->get('config_email'));
				$mail->setSender(html_entity_decode($this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
				$mail->setSubject('Замовлення дзвінка: ' . $phone);
				$mail->setText("Ім'я: " . $name . "\nТелефон: " . $phone . "\nСторінка: " . $page . "\nЧас: " . date('d.m.Y H:i'));
				$mail->send();
			} catch (\Exception $e) {
				// заявка вже збережена в базі
			}

			$json['success'] = true;
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}
