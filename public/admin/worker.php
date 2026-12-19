<?php
// Lanciato in secondo piano dal backoffice:  php worker.php <id-album>
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/lavoro.php';
$id = $argv[1] ?? '';
if (preg_match('/^[a-z0-9-]{1,80}$/', $id)) {
    esegui_lavoro($id);
}
