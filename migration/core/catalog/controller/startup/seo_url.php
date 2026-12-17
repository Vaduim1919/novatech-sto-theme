<?php
// Novatech: SEO-адреси обробляє модуль extension/module/nt_seo (оновлюється разом з темою з GitHub).
// Якщо модуля немає — працює стандартна логіка OpenCart 3.
class ControllerStartupSeoUrl extends Controller {
	public function index() {
		if (is_file(DIR_APPLICATION . 'controller/extension/module/nt_seo.php')) {
			$result = $this->load->controller('extension/module/nt_seo/startup');
			if ($result instanceof Action) {
				return $result;
			}
			return;
		}

		if ($this->config->get('config_seo_url')) {
			$this->url->addRewrite($this);
		}
	}

	public function rewrite($link) {
		return $link;
	}
}
