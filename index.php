<?php
require __DIR__ . '/lib.php';
start_session();
// Nº 301 (dono, 27/12): NOVA ENTRADA — quem clica no link do site cai
// DIRETO NA CONVERSA: a primeira página passa a ser o chat (chat.php),
// SEM a tela de +18 na frente. Visitante sem conta é mandado pra conversa.
// Nº 307 (dono, 27/12) complementa: conversa só na PRIMEIRA visita —
// da segunda em diante a entrada vai direto pra página de compra.
// Quem JÁ TEM CONTA (login persistente) e entra direto no perfil segue o
// fluxo normal desta página — e a confirmação de +18, que NÃO some do
// site, aparece aqui na PORTA DO CONTEÚDO (idade.php), antes da grade.
$entryUser = current_user();
// Nº 307 (dono, 27/12): o CHAT é só pra PRIMEIRA vez. Quem já entrou
// antes neste aparelho/navegador (cookie persistente — ver
// entry_seen_before() em lib.php) ou já tem conta sem assinatura ativa
// entra DIRETO na página de compra (assinar.php, que mantém a porta
// +18 dela), sem passar pela conversa de novo. Assinante, dono e conta
// de teste seguem o fluxo normal do perfil abaixo, sem chat (nº 283).
$entryPrivileged = $entryUser && (has_active_sub($entryUser) || is_owner($entryUser) || is_owner_test($entryUser));
if (!$entryPrivileged) {
    if ($entryUser || entry_seen_before()) { header('Location: ' . site_url('assinar.php')); exit; }
    entry_mark_seen();
    header('Location: ' . site_url('chat.php')); exit;
}
if (!age_confirmed()) { header('Location: ' . age_gate_url('')); exit; }
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
$paginaAtual = 'postagens';
require __DIR__ . '/perfil-comum.php';
// Nº 313 (dono, 27/12): POSTAGENS = feed em COLUNA (uma publicação debaixo
// da outra, uma foto por vez, estilo feed do Instagram) — NÃO é grade.
echo '<section class="postagens-sec" id="postagens"><h2 class="section-title">Postagens</h2>';
echo '<div class="feed feed-vertical' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$allPosts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($allPosts as $p) { echo $renderPost313($p); }
echo '</div></section>';
require __DIR__ . '/perfil-rodape.php';
