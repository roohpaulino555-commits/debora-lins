<?php
require __DIR__ . '/lib.php';
start_session();
// Nº 301 (dono, 27/12): NOVA ENTRADA — quem clica no link do site cai
// DIRETO NA CONVERSA: a primeira página passa a ser o chat (chat.php),
// SEM a tela de +18 na frente. Visitante sem conta é mandado pra conversa.
// Nº 307 (dono, 27/12) complementa: conversa só na PRIMEIRA visita.
// Nº 337 (dono, 27/12) ESCLARECE o nº 307: da segunda vez em diante a
// entrada cai na página do PERFIL (esta página: fotos/perfil com o
// botão de assinar, que leva ao checkout) — NÃO no chat de novo e
// NÃO direto no checkout (assinar.php).
// Quem JÁ TEM CONTA (login persistente) e entra direto no perfil segue o
// fluxo normal desta página — e a confirmação de +18, que NÃO some do
// site, aparece aqui na PORTA DO CONTEÚDO (idade.php), antes da grade.
$entryUser = current_user();
// Nº 307 + Nº 337 (dono, 27/12): o CHAT é só pra PRIMEIRA vez neste
// aparelho/celular (reconhecimento em entry_seen_before() em lib.php).
// Primeira vez (sem conta e nunca entrou): marca o aparelho e vai pro
// chat. Da segunda vez em diante (aparelho já reconhecido OU conta já
// criada neste aparelho): segue o fluxo normal do PERFIL abaixo, sem
// chat e sem pular direto pro checkout — quem quiser comprar usa o
// botão Assinar do perfil, que leva à página de compra. Assinante,
// dono e conta de teste seguem o fluxo normal do perfil, sem chat
// (nº 283).
$entryPrivileged = $entryUser && (has_active_sub($entryUser) || is_owner($entryUser) || is_owner_test($entryUser));
if (!$entryPrivileged) {
    if (!$entryUser && !entry_seen_before()) {
        entry_mark_seen();
        header('Location: ' . site_url('chat.php')); exit;
    }
    // Segunda entrada em diante (nº 337): cai no PERFIL (abaixo).
    entry_mark_seen();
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
