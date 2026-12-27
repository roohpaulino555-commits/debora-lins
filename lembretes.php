<?php
// Lembretes de vencimento no WhatsApp — nº 270.
// Roda pelo cron do servidor (CLI) ou por URL com a chave do admin:
//   lembretes.php?key=<chave gerada no admin>
// Manda lembrete 3 dias antes e no dia do vencimento, uma vez por vencimento
// (tabela reminders, UNIQUE por usuário+tipo+vencimento: nunca repete).
// Sem a API do chip configurada no admin, registra 'na_fila' pra conferência.
require __DIR__ . '/lib.php';
if (PHP_SAPI !== 'cli') {
    $key = (string)($_GET['key'] ?? '');
    $saved = trim(setting('reminder_key', ''));
    if ($saved === '' || !hash_equals($saved, $key)) { http_response_code(403); exit('forbidden'); }
}
if (setting('wa_reminders', '1') !== '1') { exit("lembretes desligados no admin\n"); }
$now = time();
$sent = 0;
$users = db()->query("SELECT * FROM users WHERE is_owner=0 AND COALESCE(is_test,0)=0 AND phone<>'85991886568' AND sub_until > 0")->fetchAll(PDO::FETCH_ASSOC);
foreach ($users as $u) {
    $until = (int)$u['sub_until'];
    $expDay = date('Y-m-d', $until);
    $kind = null;
    if ($expDay === date('Y-m-d', $now + 3 * 86400)) $kind = 'd3';
    elseif ($expDay === date('Y-m-d', $now)) $kind = 'd0';
    if (!$kind) continue;
    $st = db()->prepare("SELECT id FROM reminders WHERE user_id=? AND kind=? AND sub_until=?");
    $st->execute([$u['id'], $kind, $until]);
    if ($st->fetchColumn()) continue; // já lembrou deste vencimento
    $link = site_url('assinar.php');
    $msg = $kind === 'd3'
        ? 'Oi! Seu acesso ao perfil da Débora Lins acaba em 3 dias (' . date('d/m', $until) . '). Para não ficar sem ver, renove aqui: ' . $link . ' — pagando agora, os ' . plan_days_txt() . ' somam a partir do vencimento, sem perder nenhum dia.'
        : 'Oi! Seu acesso ao perfil da Débora Lins vence hoje (' . date('d/m', $until) . '). Renove aqui para continuar vendo tudo: ' . $link;
    $status = send_whatsapp_reminder($u, $msg);
    db()->prepare("INSERT OR IGNORE INTO reminders (user_id, kind, sub_until, status, created_at) VALUES (?,?,?,?,?)")
        ->execute([$u['id'], $kind, $until, $status, $now]);
    pay_log('lembrete WhatsApp ' . $kind . ' para ' . $u['phone'] . ': ' . $status);
    $sent++;
}
echo 'lembretes processados: ' . $sent . "\n";
