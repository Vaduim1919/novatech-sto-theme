<?php
/**
 * Установник переносу Novatech-STO на OpenCart 3.
 * 1) імпортує базу з novatech.sql;  2) записує config.php і admin/config.php;
 * 3) копіює картинки зі старого сайту;  4) видаляє себе і файл бази.
 * Працює лише поки сайт ще не налаштований (config.php порожній).
 */
@set_time_limit(120);
@ini_set('memory_limit', '256M');
session_start();
header('Content-Type: text/html; charset=utf-8');

$root = __DIR__ . '/';
$sql_file = $root . 'novatech.sql';
$configured = is_file($root . 'config.php') && strpos((string)file_get_contents($root . 'config.php'), 'DB_DATABASE') !== false;

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function out($a) { header('Content-Type: application/json'); echo json_encode($a); exit; }
function db() {
	$c = $_SESSION['nt_db'];
	$m = @new mysqli($c['host'], $c['user'], $c['pass'], $c['name'], (int)$c['port']);
	if ($m->connect_errno) out(array('error' => 'Не вдалося підключитися до бази: ' . $m->connect_error));
	$m->set_charset('utf8mb4');
	$m->query("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO'");
	return $m;
}

$action = isset($_GET['a']) ? $_GET['a'] : '';

if ($configured && !in_array($action, array('images', 'imglink', 'finish'))) {
	echo '<p style="font:16px sans-serif;padding:30px">Сайт уже налаштований. Видаліть файл <b>nt-install.php</b>.</p>';
	exit;
}

function old_db() {
	$f = dirname(__DIR__) . '/config.php';
	if (!is_file($f)) return null;
	$src = file_get_contents($f);
	$r = array();
	foreach (array('DB_HOSTNAME' => 'host', 'DB_USERNAME' => 'user', 'DB_PASSWORD' => 'pass', 'DB_DATABASE' => 'name', 'DB_PORT' => 'port', 'DB_PREFIX' => 'prefix') as $k => $v) {
		if (preg_match("/define\\(\\s*'" . $k . "'\\s*,\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*\\)/", $src, $m)) $r[$v] = stripslashes($m[1]);
	}
	return (isset($r['host'], $r['user'], $r['name'])) ? $r : null;
}

/* крок 1: перевірка доступу до бази */
if ($action === 'connect' && $_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!empty($_POST['use_old'])) {
		$o = old_db();
		if (!$o) out(array('error' => 'Не знайдено config.php старого сайту в папці вище.'));
		if (isset($o['prefix']) && $o['prefix'] == 'oc_') out(array('error' => 'Старий сайт уже використовує префікс oc_ — потрібна окрема база.'));
		$_SESSION['nt_db'] = array('host' => $o['host'], 'port' => isset($o['port']) ? (int)$o['port'] : 3306, 'user' => $o['user'], 'pass' => isset($o['pass']) ? $o['pass'] : '', 'name' => $o['name']);
	} else {
		$_SESSION['nt_db'] = array(
			'host' => trim($_POST['host']), 'port' => (int)($_POST['port'] ?: 3306), 'user' => trim($_POST['user']),
			'pass' => (string)$_POST['pass'], 'name' => trim($_POST['name'])
		);
	}
	$_SESSION['nt_url'] = rtrim(trim($_POST['url']), '/') . '/';
	$_SESSION['nt_offset'] = 0;
	$m = db();
	if (!is_file($sql_file)) out(array('error' => 'Не знайдено файл novatech.sql поруч з установником.'));
	out(array('ok' => true, 'size' => filesize($sql_file)));
}

/* крок 2: імпорт частинами (щоб не впертися в ліміт часу хостингу) */
if ($action === 'import') {
	$m = db();
	$f = fopen($sql_file, 'r');
	fseek($f, (int)$_SESSION['nt_offset']);
	$start = microtime(true);
	$buf = '';
	while (!feof($f) && microtime(true) - $start < 20) {
		$line = fgets($f);
		if ($line === false) break;
		if ($buf === '' && (strncmp($line, '--', 2) === 0 || trim($line) === '')) continue;
		$buf .= $line;
		if (substr(rtrim($line), -1) === ';') {
			if (!$m->query($buf)) {
				out(array('error' => 'Помилка SQL: ' . $m->error . ' — ' . substr($buf, 0, 200)));
			}
			$buf = '';
			$_SESSION['nt_offset'] = ftell($f);
		}
	}
	$done = feof($f) && $buf === '';
	$size = filesize($sql_file);
	fclose($f);
	out(array('ok' => true, 'done' => $done, 'progress' => $size ? round($_SESSION['nt_offset'] / $size * 100) : 100));
}

/* крок 3: запис конфігурації */
if ($action === 'config') {
	$c = $_SESSION['nt_db'];
	$host = parse_url($_SESSION['nt_url'], PHP_URL_HOST) . (parse_url($_SESSION['nt_url'], PHP_URL_PORT) ? ':' . parse_url($_SESSION['nt_url'], PHP_URL_PORT) : '');
	$export = function ($v) { return var_export($v, true); };
	$common = "// Novatech-STO: адреса сайту визначається за доменом (робочий і тестовий), щоб після перемикання нічого не правити\n"
		. "\$nt_hosts = array('novatech-sto.com.ua', 'www.novatech-sto.com.ua', " . $export($host) . ");\n"
		. "\$nt_host = (isset(\$_SERVER['HTTP_HOST']) && in_array(strtolower(\$_SERVER['HTTP_HOST']), \$nt_hosts)) ? strtolower(\$_SERVER['HTTP_HOST']) : " . $export($host) . ";\n"
		. "if (\$nt_host == 'www.novatech-sto.com.ua') \$nt_host = 'novatech-sto.com.ua';\n"
		. "\$nt_https = \$nt_host == 'novatech-sto.com.ua' || (!empty(\$_SERVER['HTTPS']) && \$_SERVER['HTTPS'] != 'off') || (isset(\$_SERVER['HTTP_X_FORWARDED_PROTO']) && \$_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https');\n"
		. "\$nt_dir = isset(\$_SERVER['SCRIPT_NAME']) ? str_replace('\\\\', '/', dirname(\$_SERVER['SCRIPT_NAME'])) : '/';\n"
		. "if (basename(__DIR__) == 'admin') \$nt_dir = dirname(\$nt_dir);\n"
		. "\$nt_dir = rtrim(\$nt_dir, '/') . '/';\n"
		. "if (\$nt_dir != '/' && !headers_sent()) header('X-Robots-Tag: noindex, nofollow'); // тестова копія в підпапці не індексується\n"
		. "\$nt_base = (\$nt_https ? 'https://' : 'http://') . \$nt_host . \$nt_dir;\n";
	$db = "define('DB_DRIVER', 'mysqli');\ndefine('DB_HOSTNAME', " . $export($c['host']) . ");\ndefine('DB_USERNAME', " . $export($c['user']) . ");\ndefine('DB_PASSWORD', " . $export($c['pass']) . ");\ndefine('DB_DATABASE', " . $export($c['name']) . ");\ndefine('DB_PORT', " . $export((string)$c['port']) . ");\ndefine('DB_PREFIX', 'oc_');\n";

	$cat = "<?php\n" . $common
		. "define('HTTP_SERVER', \$nt_base);\ndefine('HTTPS_SERVER', \$nt_base);\n"
		. "define('DIR_APPLICATION', __DIR__ . '/catalog/');\ndefine('DIR_SYSTEM', __DIR__ . '/system/');\ndefine('DIR_IMAGE', str_replace('\\\\', '/', realpath(__DIR__ . '/image') ?: __DIR__ . '/image') . '/');\n"
		. "define('DIR_STORAGE', DIR_SYSTEM . 'storage/');\ndefine('DIR_LANGUAGE', DIR_APPLICATION . 'language/');\ndefine('DIR_TEMPLATE', DIR_APPLICATION . 'view/theme/');\n"
		. "define('DIR_CONFIG', DIR_SYSTEM . 'config/');\ndefine('DIR_CACHE', DIR_STORAGE . 'cache/');\ndefine('DIR_DOWNLOAD', DIR_STORAGE . 'download/');\n"
		. "define('DIR_LOGS', DIR_STORAGE . 'logs/');\ndefine('DIR_MODIFICATION', DIR_STORAGE . 'modification/');\ndefine('DIR_SESSION', DIR_STORAGE . 'session/');\ndefine('DIR_UPLOAD', DIR_STORAGE . 'upload/');\n"
		. $db . "define('OPENCART_SERVER', 'https://www.opencart.com/');\n";

	$adm = "<?php\n" . $common
		. "define('HTTP_SERVER', \$nt_base . 'admin/');\ndefine('HTTPS_SERVER', \$nt_base . 'admin/');\n"
		. "define('HTTP_CATALOG', \$nt_base);\ndefine('HTTPS_CATALOG', \$nt_base);\n"
		. "define('DIR_APPLICATION', __DIR__ . '/');\ndefine('DIR_SYSTEM', dirname(__DIR__) . '/system/');\ndefine('DIR_IMAGE', str_replace('\\\\', '/', realpath(dirname(__DIR__) . '/image') ?: dirname(__DIR__) . '/image') . '/');\n"
		. "define('DIR_STORAGE', DIR_SYSTEM . 'storage/');\ndefine('DIR_CATALOG', dirname(__DIR__) . '/catalog/');\ndefine('DIR_LANGUAGE', DIR_APPLICATION . 'language/');\n"
		. "define('DIR_TEMPLATE', DIR_APPLICATION . 'view/template/');\ndefine('DIR_CONFIG', DIR_SYSTEM . 'config/');\ndefine('DIR_CACHE', DIR_STORAGE . 'cache/');\n"
		. "define('DIR_DOWNLOAD', DIR_STORAGE . 'download/');\ndefine('DIR_LOGS', DIR_STORAGE . 'logs/');\ndefine('DIR_MODIFICATION', DIR_STORAGE . 'modification/');\n"
		. "define('DIR_SESSION', DIR_STORAGE . 'session/');\ndefine('DIR_UPLOAD', DIR_STORAGE . 'upload/');\n"
		. $db . "define('OPENCART_SERVER', 'https://www.opencart.com/');\n";

	if (!@file_put_contents($root . 'config.php', $cat) || !@file_put_contents($root . 'admin/config.php', $adm)) {
		out(array('error' => 'Немає прав на запис config.php — дайте папці сайту права 755.'));
	}
	out(array('ok' => true));
}

/* крок 4а: посилання на картинки старого сайту (миттєво) */
if ($action === 'imglink') {
	if (empty($_SESSION['nt_db'])) out(array('error' => 'Сесія завершилась — відкрийте установник заново.'));
	$old = dirname(__DIR__) . '/image';
	if (!is_dir($old . '/catalog')) out(array('error' => 'Не знайдено папку image старого сайту.'));
	if (!is_link($root . 'image')) {
		if (is_dir($root . 'image')) {
			// службові картинки пакета переносимо в стару папку, якщо їх там немає
			foreach (array('no_image.png', 'placeholder.png', 'profile.png') as $f) if (!is_file($old . '/' . $f) && is_file($root . 'image/' . $f)) @copy($root . 'image/' . $f, $old . '/' . $f);
			if (!@rename($root . 'image', $root . 'image_pkg')) out(array('error' => 'Не вдалося перейменувати папку image.'));
		}
		if (!@symlink($old, $root . 'image')) { @rename($root . 'image_pkg', $root . 'image'); out(array('error' => 'Хостинг не дозволяє посилання — скористайтеся копіюванням.')); }
	}
	out(array('ok' => true));
}

/* крок 4: картинки зі старого сайту (частинами) */
if ($action === 'images') {
	if (empty($_SESSION['nt_db'])) out(array('error' => 'Сесія завершилась — відкрийте установник заново.'));
	$src = rtrim(isset($_POST['src']) ? $_POST['src'] : '', '/') . '/';
	if (!is_dir($src)) out(array('error' => 'Папку не знайдено: ' . $src));
	$list_file = $root . 'system/storage/nt_images.list';
	if (empty($_SESSION['nt_img_pos']) || !is_file($list_file)) {
		$fh = fopen($list_file, 'w');
		$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
		$n = 0;
		foreach ($it as $file) {
			$rel = substr($file->getPathname(), strlen($src));
			if (strpos($rel, 'cache/') === 0) continue; // кеш OpenCart згенерує заново
			fwrite($fh, $rel . "\n"); $n++;
		}
		fclose($fh);
		$_SESSION['nt_img_pos'] = 0; $_SESSION['nt_img_total'] = $n; $_SESSION['nt_img_done'] = 0;
	}
	$fh = fopen($list_file, 'r'); fseek($fh, $_SESSION['nt_img_pos']);
	$start = microtime(true);
	while (!feof($fh) && microtime(true) - $start < 20) {
		$rel = rtrim((string)fgets($fh), "\n");
		if ($rel === '') continue;
		$dst = $root . 'image/' . $rel;
		if (!is_file($dst)) { @mkdir(dirname($dst), 0755, true); @copy($src . $rel, $dst); }
		$_SESSION['nt_img_done']++;
		$_SESSION['nt_img_pos'] = ftell($fh);
	}
	$done = feof($fh); fclose($fh);
	if ($done) { @unlink($list_file); $_SESSION['nt_img_pos'] = 0; }
	out(array('ok' => true, 'done' => $done, 'copied' => $_SESSION['nt_img_done'], 'total' => $_SESSION['nt_img_total']));
}

/* крок 5: прибирання */
if ($action === 'finish') {
	@unlink($sql_file);
	foreach (glob($root . 'system/storage/cache/*') ?: array() as $f) if (is_file($f) && basename($f) != 'index.html') @unlink($f);
	@unlink(__FILE__);
	session_destroy();
	out(array('ok' => true));
}

$guess_src = realpath($root . '../www/image') ?: '';
$guess_url = 'https://' . (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'novatech-sto.com.ua') . rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/') . '/';
?><!DOCTYPE html>
<html lang="uk"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Установка Novatech-STO на OpenCart 3</title>
<meta name="robots" content="noindex">
<style>
body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f8;color:#1c2430;margin:0;padding:24px}
.box{max-width:640px;margin:0 auto;background:#fff;border-radius:14px;padding:28px;box-shadow:0 2px 12px rgba(0,0,0,.06)}
h1{font-size:22px;margin:0 0 6px}label{display:block;font-weight:600;margin:12px 0 4px;font-size:14px}
input{width:100%;box-sizing:border-box;height:42px;border:1px solid #cfd6de;border-radius:10px;padding:0 12px;font-size:15px}
button{margin-top:18px;height:46px;padding:0 22px;border:0;border-radius:10px;background:#c2410c;color:#fff;font-weight:700;font-size:15px;cursor:pointer}
button:disabled{opacity:.5}.muted{color:#5b6573;font-size:13px}.err{color:#b91c1c;font-weight:600}.ok{color:#15803d;font-weight:600}
.bar{height:10px;background:#eef2f6;border-radius:5px;overflow:hidden;margin-top:12px}.bar i{display:block;height:100%;width:0;background:#c2410c}
.step{display:none}.step.on{display:block}
</style></head><body><div class="box">
<h1>Установка Novatech-STO на OpenCart 3</h1>
<p class="muted">Дані бази вводяться тут, на вашому сайті, і нікуди не передаються.</p>

<div class="step on" id="s1">
<?php $o = old_db(); if ($o) { ?>
<label style="font-weight:400"><input type="checkbox" id="use_old" checked style="width:auto;height:auto"> Використати базу старого сайту (<?php echo h($o['name']); ?>). Нові таблиці з префіксом <b>oc_</b>, старі (<b><?php echo h(isset($o['prefix']) ? $o['prefix'] : ''); ?></b>) не змінюються.</label>
<?php } ?>
<div id="dbf"<?php if ($o) echo ' style="display:none"'; ?>>
<label>Сервер бази (хост)</label><input id="host" value="novate01.mysql.ukraine.com.ua">
<label>Порт</label><input id="port" value="3306">
<label>Назва бази (нова, порожня)</label><input id="name">
<label>Користувач бази</label><input id="user">
<label>Пароль бази</label><input id="pass" type="password" autocomplete="off">
</div>
<label>Адреса цього сайту</label><input id="url" value="<?php echo h($guess_url); ?>">
<button id="go">Почати установку</button>
<div id="m1"></div>
</div>

<div class="step" id="s2">
<p><b>Імпорт бази…</b> <span id="pct">0%</span></p><div class="bar"><i id="pbar"></i></div><div id="m2"></div>
</div>

<div class="step" id="s3">
<p class="ok">База імпортована, налаштування записані.</p>
<label>Папка з картинками старого сайту</label><input id="src" value="<?php echo h($guess_src); ?>">
<p class="muted">Зазвичай це /home/novate01/novatech-sto.com.ua/www/image</p>
<button id="lnk">Підключити картинки старого сайту (миттєво)</button>
<button id="img" style="background:#1c2430">Скопіювати картинки</button> <span id="imgs" class="muted"></span>
<div class="bar"><i id="ibar"></i></div><div id="m3"></div>
</div>

<div class="step" id="s4">
<p class="ok">Готово! Установник і файл бази видалено.</p>
<p><a id="site" href="/">Відкрити сайт</a> · <a href="admin/">Адмінка</a> (логін і пароль — ті самі, що на старому сайті)</p>
</div>
</div>
<script>
function $(i){return document.getElementById(i)}
function post(a,data){var f=new FormData();for(var k in data)f.append(k,data[k]);return fetch('?a='+a,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json()})}
function err(box,t){$(box).innerHTML='<p class="err"></p>';$(box).firstChild.textContent=t}
function show(n){document.querySelectorAll('.step').forEach(function(s){s.classList.remove('on')});$('s'+n).classList.add('on')}
$('go').onclick=function(){
  this.disabled=true;
  post('connect',{use_old:($('use_old')&&$('use_old').checked)?1:'',host:$('host').value,port:$('port').value,name:$('name').value,user:$('user').value,pass:$('pass').value,url:$('url').value}).then(function(j){
    if(j.error){err('m1',j.error);$('go').disabled=false;return}
    show(2);step();
  })
};
function step(){post('import',{}).then(function(j){
  if(j.error){err('m2',j.error);return}
  $('pct').textContent=j.progress+'%';$('pbar').style.width=j.progress+'%';
  if(j.done){post('config',{}).then(function(c){if(c.error){err('m2',c.error);return}show(3)})}else step();
}).catch(function(){setTimeout(step,2000)})}
$('img').onclick=function(){this.disabled=true;copy()};
$('lnk').onclick=function(){this.disabled=true;post('imglink',{}).then(function(j){if(j.error){err('m3',j.error);$('lnk').disabled=false;return}post('finish',{}).then(function(){show(4)})}).catch(function(){err('m3','Помилка зв\'язку — оновіть сторінку');$('lnk').disabled=false})};
if($('use_old'))$('use_old').onchange=function(){$('dbf').style.display=this.checked?'none':''};
function copy(){post('images',{src:$('src').value}).then(function(j){
  if(j.error){err('m3',j.error);$('img').disabled=false;return}
  $('imgs').textContent=j.copied+' з '+j.total;$('ibar').style.width=(j.total?Math.round(j.copied/j.total*100):100)+'%';
  if(j.done){post('finish',{}).then(function(){show(4)})}else copy();
}).catch(function(){setTimeout(copy,2000)})}
</script>
</body></html>
