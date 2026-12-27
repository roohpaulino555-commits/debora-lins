<?php
// Mídia paga NUNCA é servida por link público direto:
// - publicação livre: qualquer visitante com 18+ confirmado
// - publicação bloqueada: só conta logada com assinatura ativa;
//   sem assinatura, entrega apenas a versão BORRADA (thumb)
require __DIR__ . '/lib.php';
if (!age_confirmed()) { http_response_code(403); exit; }
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare("SELECT * FROM posts WHERE id=?"); $st->execute([$id]);
$p = $st->fetch(PDO::FETCH_ASSOC);
if (!$p) { http_response_code(404); exit; }
$user = current_user();
// Nº 285: formato desmarcado no admin não é servido pra ninguém do público
// (nem o borrado) — como se não estivesse no site; o arquivo continua salvo.
if (!format_enabled((string)$p['kind']) && !is_owner($user)) { http_response_code(404); exit; }
$thumb = !empty($_GET['thumb']);
if ((int)($p['exclusive'] ?? 0) === 1) {
    // Exclusivo (nº 274): só quem COMPROU o item vê aberto — nem assinante sem a compra.
    if (!has_exclusive_access($user, $p) && !$thumb) { http_response_code(403); exit('Conteúdo exclusivo: libera só com a compra deste item.'); }
} elseif ((int)$p['locked'] === 1 && !has_active_sub($user) && !$thumb && !is_owner($user)) {
    http_response_code(403); exit('Conteúdo exclusivo para assinantes.');
}
// Visitante (nº 274): grade TODA borrada — sem assinatura, só a miniatura borrada, nunca o original.
if ((int)($p['exclusive'] ?? 0) !== 1 && !has_active_sub($user) && !$thumb && !is_owner($user)) {
    http_response_code(403); exit('Conteúdo exclusivo para assinantes.');
}
$file = $thumb && $p['thumb'] ? $p['thumb'] : $p['file'];
// Nº 296: foto extra do CARROSSEL (idx>=1) — mesmas regras de acesso acima.
$idx = (int)($_GET['idx'] ?? 0);
if ($idx > 0 && !$thumb) {
    $extra = json_decode((string)($p['extra_files'] ?? ''), true);
    if (is_array($extra) && isset($extra[$idx - 1])) $file = $extra[$idx - 1];
    else { http_response_code(404); exit; }
}
// Mídia das publicações fica em data/media/ (pasta protegida, fora do acesso
// público direto): só este script serve, depois de conferir a assinatura.
$path = __DIR__ . '/data/media/' . basename($file);
if (!is_file($path)) { http_response_code(404); exit; }
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = ['webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
         'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime'][$ext] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('X-Robots-Tag: noindex');
readfile($path);
