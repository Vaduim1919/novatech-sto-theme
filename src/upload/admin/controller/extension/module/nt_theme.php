<?php
/**
 * Novatech-STO — налаштування теми, увімкнення/повернення теми, оновлення з GitHub.
 */
class ControllerExtensionModuleNtTheme extends Controller {
	const DEFAULT_UPDATE_URL = 'https://raw.githubusercontent.com/Vaduim1919/novatech-sto-theme/main/latest.json';
	const DIRECTORY = 'novatech';

	private $error = array();
	private $route = 'extension/module/nt_theme';
	private $fields = array('status', 'phone', 'hours', 'address', 'viber', 'telegram', 'head_code', 'tiles', 'hits', 'articles', 'update_url',
		'seo_title_uk-ua', 'seo_text_uk-ua', 'seo_title_ru-ru', 'seo_text_ru-ru');

	private function link($action = '', $extra = '') {
		return $this->url->link($this->route . ($action ? '/' . $action : ''), 'user_token=' . $this->session->data['user_token'] . $extra, true);
	}

	private function currentDirectory() {
		return ($this->config->get('config_theme') == 'default') ? $this->config->get('theme_default_directory') : $this->config->get('config_theme');
	}

	public function index() {
		$this->load->language($this->route);
		$this->load->model('setting/setting');
		$this->load->model($this->route);
		$this->document->setTitle($this->language->get('heading_title'));
		$this->ensureEvents();

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = array();
			foreach ($this->fields as $f) {
				$v = isset($this->request->post['module_nt_theme_' . $f]) ? $this->request->post['module_nt_theme_' . $f] : '';
				$post['module_nt_theme_' . $f] = is_string($v) ? html_entity_decode($v, ENT_QUOTES, 'UTF-8') : $v;
			}
			$slides = array();
			if (!empty($this->request->post['slides']) && is_array($this->request->post['slides'])) {
				foreach ($this->request->post['slides'] as $s) {
					$row = array();
					foreach (array('tag', 'title', 'text', 'button', 'link', 'image') as $k) {
						$row[$k] = isset($s[$k]) ? trim(html_entity_decode((string)$s[$k], ENT_QUOTES, 'UTF-8')) : '';
					}
					if ($row['title'] !== '') $slides[] = $row;
				}
			}
			$post['module_nt_theme_slides'] = $slides;
			$post['module_nt_theme_prev_theme'] = (string)$this->config->get('module_nt_theme_prev_theme');
			$post['module_nt_theme_prev_directory'] = (string)$this->config->get('module_nt_theme_prev_directory');
			$this->model_setting_setting->editSetting('module_nt_theme', $post);
			$this->clearCache();
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->link());
		}

		$data = array();
		foreach (array('heading_title', 'text_edit', 'text_enabled', 'text_disabled', 'button_save', 'button_cancel') as $k) $data[$k] = $this->language->get($k);
		$data['t'] = $this->language->all();

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->link())
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : (isset($this->session->data['nt_theme_error']) ? $this->session->data['nt_theme_error'] : '');
		unset($this->session->data['nt_theme_error']);
		$data['success'] = isset($this->session->data['success']) ? $this->session->data['success'] : '';
		unset($this->session->data['success']);

		foreach ($this->fields as $f) {
			$data['v'][$f] = $this->config->get('module_nt_theme_' . $f);
		}
		if ($data['v']['phone'] === null || $data['v']['phone'] === '') $data['v']['phone'] = $this->config->get('config_telephone');
		if (!$data['v']['update_url']) $data['v']['update_url'] = self::DEFAULT_UPDATE_URL;

		$slides = (array)$this->config->get('module_nt_theme_slides');
		while (count($slides) < 3) $slides[] = array('tag' => '', 'title' => '', 'text' => '', 'button' => '', 'link' => '', 'image' => '');
		$this->load->model('tool/image');
		foreach ($slides as &$s) {
			$s['thumb'] = (!empty($s['image']) && is_file(DIR_IMAGE . $s['image'])) ? $this->model_tool_image->resize($s['image'], 100, 100) : $this->model_tool_image->resize('no_image.png', 100, 100);
		}
		$data['slides'] = $slides;
		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

		$data['active'] = $this->currentDirectory() == self::DIRECTORY;
		$data['version'] = $this->model_extension_module_nt_theme->getVersion();
		$data['backups'] = $this->model_extension_module_nt_theme->getBackups();
		$data['action'] = $this->link();
		$data['activate'] = $this->link('activate');
		$data['restore'] = $this->link('restore');
		$data['check_update'] = str_replace('&amp;', '&', $this->link('checkUpdate'));
		$data['update'] = str_replace('&amp;', '&', $this->link('update'));
		$data['upload'] = $this->link('upload');
		$data['rollback'] = $this->link('rollback');
		$data['callbacks'] = $this->callbacks();
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/nt_theme', $data));
	}

	private function callbacks() {
		$q = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "nt_callback'");
		if (!$q->num_rows) return array();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "nt_callback` ORDER BY callback_id DESC LIMIT 20")->rows;
	}

	/** Увімкнути тему Novatech (попередню тему запам'ятовуємо для кнопки «Повернути»). */
	public function activate() {
		$this->load->language($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->session->data['nt_theme_error'] = $this->language->get('error_permission');
			$this->response->redirect($this->link());
		}
		$this->load->model('setting/setting');
		if ($this->currentDirectory() != self::DIRECTORY) {
			$this->saveValue('module_nt_theme_prev_theme', (string)$this->config->get('config_theme'));
			$this->saveValue('module_nt_theme_prev_directory', (string)$this->config->get('theme_default_directory'));
		}
		$this->model_setting_setting->editSettingValue('config', 'config_theme', 'default');
		$this->saveSetting('theme_default', 'theme_default_directory', self::DIRECTORY);
		// розміри зображень для карток
		foreach (array('theme_default_image_product_width' => 228, 'theme_default_image_product_height' => 228, 'theme_default_image_category_width' => 120, 'theme_default_image_category_height' => 90, 'theme_default_product_limit' => 24) as $k => $v) {
			if (!$this->config->get($k)) $this->saveSetting('theme_default', $k, $v);
		}
		$this->ensureEvents();
		$this->clearCache();
		$this->session->data['success'] = $this->language->get('text_activated');
		$this->response->redirect($this->link());
	}

	public function restore() {
		$this->load->language($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->session->data['nt_theme_error'] = $this->language->get('error_permission');
		} else {
			$this->doRestore();
			$this->session->data['success'] = $this->language->get('text_restored');
		}
		$this->response->redirect($this->link());
	}

	private function doRestore() {
		$this->load->model('setting/setting');
		$theme = (string)$this->config->get('module_nt_theme_prev_theme');
		$dir = (string)$this->config->get('module_nt_theme_prev_directory');
		$this->model_setting_setting->editSettingValue('config', 'config_theme', $theme ? $theme : 'default');
		$this->saveSetting('theme_default', 'theme_default_directory', ($dir && $dir != self::DIRECTORY) ? $dir : 'default');
		$this->clearCache();
	}

	private function saveSetting($code, $key, $value) {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE store_id = '0' AND `key` = '" . $this->db->escape($key) . "'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET store_id = '0', `code` = '" . $this->db->escape($code) . "', `key` = '" . $this->db->escape($key) . "', `value` = '" . $this->db->escape($value) . "', serialized = '0'");
	}

	private function saveValue($key, $value) {
		$this->saveSetting('module_nt_theme', $key, $value);
	}

	private function ensureEvents() {
		$this->load->model('setting/event');
		if (!$this->model_setting_event->getEventByCode('nt_theme')) {
			$this->model_setting_event->addEvent('nt_theme', 'catalog/view/*/before', 'extension/module/nt_theme/view', 1, 501);
		}
		if (!$this->model_setting_event->getEventByCode('nt_theme_security')) {
			$this->model_setting_event->addEvent('nt_theme_security', 'admin/controller/common/security/before', 'extension/module/nt_theme/security', 1, 0);
		}
	}

	/**
	 * Вимикає вікно «перенесіть storage» на дашборді: на хостингу з open_basedir перенести її неможливо,
	 * а перевірка батьківських папок дає Warning. Папка system/ закрита .htaccess (403).
	 * Непорожній результат події підміняє вивід контролера common/security.
	 */
	public function security(&$route = '', &$args = array()) {
		if (is_file(DIR_SYSTEM . '.htaccess') || is_file(DIR_STORAGE . '.htaccess')) {
			return ' ';
		}
		return null;
	}

	/* ---------------- оновлення з GitHub ---------------- */

	private function json($data) {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($data));
	}

	private function errorText($code, $detail = '') {
		$text = $this->language->get('error_upd_' . $code);
		if ($text == 'error_upd_' . $code) $text = $this->language->get('error_upd_generic') . ' (' . $code . ')';
		return $text . ($detail ? ' — ' . $detail : '');
	}

	private function manifestUrl() {
		$url = trim(html_entity_decode((string)$this->config->get('module_nt_theme_update_url'), ENT_QUOTES, 'UTF-8'));
		return $url ? $url : self::DEFAULT_UPDATE_URL;
	}

	public function checkUpdate() {
		$this->load->language($this->route);
		$this->load->model($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) return $this->json(array('error' => $this->language->get('error_permission')));
		$res = $this->model_extension_module_nt_theme->checkManifest($this->manifestUrl());
		if (isset($res['error'])) return $this->json(array('error' => $this->errorText($res['error'], isset($res['detail']) ? $res['detail'] : '')));
		$res['message'] = $res['newer'] ? sprintf($this->language->get('text_upd_available'), $res['version'], $res['current']) : sprintf($this->language->get('text_upd_latest'), $res['current']);
		return $this->json($res);
	}

	public function update() {
		$this->load->language($this->route);
		$this->load->model($this->route);
		if (!$this->user->hasPermission('modify', $this->route) || $this->request->server['REQUEST_METHOD'] != 'POST') return $this->json(array('error' => $this->language->get('error_permission')));
		$m = $this->model_extension_module_nt_theme->checkManifest($this->manifestUrl());
		if (isset($m['error'])) return $this->json(array('error' => $this->errorText($m['error'], isset($m['detail']) ? $m['detail'] : '')));
		$dl = $this->model_extension_module_nt_theme->fetch($m['zip'], ModelExtensionModuleNtTheme::MAX_ZIP);
		if (isset($dl['error'])) return $this->json(array('error' => $this->errorText($dl['error'], isset($dl['detail']) ? $dl['detail'] : '')));
		$tmp = tempnam(sys_get_temp_dir(), 'ntt');
		file_put_contents($tmp, $dl['body']);
		$res = $this->model_extension_module_nt_theme->installZip($tmp, $m['sha256']);
		@unlink($tmp);
		if (isset($res['error'])) return $this->json(array('error' => $this->errorText($res['error'], isset($res['detail']) ? $res['detail'] : '')));
		$this->ensureEvents();
		$this->clearCache();
		return $this->json(array('success' => sprintf($this->language->get('text_upd_done'), $res['version'], $res['files']) . ($res['skipped'] ? ' ' . sprintf($this->language->get('text_upd_skipped'), count($res['skipped'])) : '')));
	}

	public function upload() {
		$this->load->language($this->route);
		$this->load->model($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->session->data['nt_theme_error'] = $this->language->get('error_permission');
		} elseif (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
			$this->session->data['nt_theme_error'] = $this->errorText('nofile');
		} else {
			$res = $this->model_extension_module_nt_theme->installZip($this->request->files['file']['tmp_name']);
			if (isset($res['error'])) {
				$this->session->data['nt_theme_error'] = $this->errorText($res['error'], isset($res['detail']) ? $res['detail'] : '');
			} else {
				$this->clearCache();
				$this->session->data['success'] = sprintf($this->language->get('text_upd_done'), $res['version'], $res['files']);
			}
		}
		$this->response->redirect($this->link());
	}

	public function rollback() {
		$this->load->language($this->route);
		$this->load->model($this->route);
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->session->data['nt_theme_error'] = $this->language->get('error_permission');
		} else {
			$res = $this->model_extension_module_nt_theme->rollback(isset($this->request->get['backup']) ? $this->request->get['backup'] : '');
			if (isset($res['error'])) {
				$this->session->data['nt_theme_error'] = $this->errorText($res['error']);
			} else {
				$this->clearCache();
				$this->session->data['success'] = sprintf($this->language->get('text_upd_rolled'), $res['version']);
			}
		}
		$this->response->redirect($this->link());
	}

	private function clearCache() {
		foreach ((array)glob(DIR_CACHE . 'template/*/*') as $file) if (is_file($file)) @unlink($file);
		foreach ((array)glob(DIR_CACHE . 'cache.nt_theme.*') as $file) if (is_file($file)) @unlink($file);
	}

	public function install() {
		$this->load->model('setting/setting');
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('nt_theme');
		$this->model_setting_event->deleteEventByCode('nt_theme_security');
		$this->ensureEvents();

		$this->model_setting_setting->editSetting('module_nt_theme', array(
			'module_nt_theme_status'   => 1,
			'module_nt_theme_phone'    => '096 881 18 33',
			'module_nt_theme_hours'    => 'Пн–Пт 9:00–18:00 · Сб 10:00–15:00',
			'module_nt_theme_address'  => (string)$this->config->get('config_address'),
			'module_nt_theme_viber'    => '',
			'module_nt_theme_telegram' => '',
			'module_nt_theme_head_code' => '',
			'module_nt_theme_tiles'    => '',
			'module_nt_theme_hits'     => '',
			'module_nt_theme_articles' => '',
			'module_nt_theme_slides'   => array(),
			'module_nt_theme_update_url' => self::DEFAULT_UPDATE_URL,
			'module_nt_theme_prev_theme' => '',
			'module_nt_theme_prev_directory' => ''
		));
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('nt_theme');
		$this->model_setting_event->deleteEventByCode('nt_theme_security');
		if ($this->currentDirectory() == self::DIRECTORY) {
			$this->doRestore();
		}
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}
		return !$this->error;
	}
}
