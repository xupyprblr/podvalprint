<?php
/**
 * Общие отметки чек-листов (dev.podvalny.by/check-list/).
 *
 * Хранит только «ключ пункта → отмечен»: ключ — хэш текста пункта, по нему
 * содержимое чек-листа не восстановить. Доступ — по токену, который браузер
 * выводит из пароля вместе с ключом расшифровки; здесь лежит лишь SHA-256 токена.
 * Файл с отметками — вне папки сайта, деплой его не трогает.
 *
 * GET  → {"v": {"<ключ>": 1, …}}
 * POST {"k": "<ключ>", "v": true|false} → то же
 */
declare(strict_types=1);

const PODVAL_CL_AUTH_HASH = '8a538b4710b63512a6a3af0d4e137506ecb7af5687e2658054de88aa0ab1801f';
const PODVAL_CL_MAX_KEYS  = 5000;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

function podval_cl_out(int $code, array $body): void {
	http_response_code($code);
	echo json_encode($body, JSON_UNESCAPED_UNICODE);
	exit;
}

$token = (string) ($_SERVER['HTTP_X_CHECKLIST_AUTH'] ?? '');
if (!preg_match('/^[0-9a-f]{64}$/', $token) || !hash_equals(PODVAL_CL_AUTH_HASH, hash('sha256', $token))) {
	podval_cl_out(403, ['error' => 'forbidden']);
}

// <корень хостинга>/www/<сайт>/check-list → <корень хостинга>/www/.podval-checklists
$dir  = dirname(__DIR__, 2) . '/.podval-checklists';
$file = $dir . '/state.json';
if (!is_dir($dir)) {
	if (!@mkdir($dir, 0700, true)) {
		podval_cl_out(500, ['error' => 'storage']);
	}
	@file_put_contents($dir . '/.htaccess', "Require all denied\n");
}

$fh = @fopen($file, 'c+');
if (!$fh) {
	podval_cl_out(500, ['error' => 'storage']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
flock($fh, $method === 'POST' ? LOCK_EX : LOCK_SH);
$raw   = stream_get_contents($fh);
$state = json_decode($raw ?: '{}', true);
if (!is_array($state)) {
	$state = [];
}

if ($method === 'POST') {
	$in = json_decode((string) file_get_contents('php://input'), true);
	$k  = is_array($in) ? (string) ($in['k'] ?? '') : '';
	if (!preg_match('/^[a-z0-9-]{1,40}:[0-9a-f]{10}$/', $k)) {
		flock($fh, LOCK_UN);
		podval_cl_out(400, ['error' => 'bad key']);
	}
	if (!empty($in['v'])) {
		if (count($state) >= PODVAL_CL_MAX_KEYS && !isset($state[$k])) {
			flock($fh, LOCK_UN);
			podval_cl_out(413, ['error' => 'too many']);
		}
		$state[$k] = 1;
	} else {
		unset($state[$k]);
	}
	ftruncate($fh, 0);
	rewind($fh);
	fwrite($fh, json_encode($state));
	fflush($fh);
} elseif ($method !== 'GET') {
	flock($fh, LOCK_UN);
	podval_cl_out(405, ['error' => 'method']);
}

flock($fh, LOCK_UN);
fclose($fh);
podval_cl_out(200, ['v' => (object) $state]);
