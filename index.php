<?php
require __DIR__ . '/lib.php';
start_session();
// Nº 354 (dono, 27/12): ENTRADA NOVA PRA TODO MUNDO — substitui os
// nº 301, 307 e 337 e absorve o nº 346. Quem abre o link do site cai
// DIRETO na página do PERFIL dela (esta página: capa, foto do perfil,
// contadores, botão de assinar com o preço do admin e as fotos
// borradas embaixo), em QUALQUER visita, de QUALQUER aparelho.
// Acabou a regra de cair no chat na primeira vez: NENHUMA visita é
// desviada pro chat pela entrada. O chat NÃO some: continua existindo
// e se chega nele pelo botão verde 'Conversar comigo no WhatsApp' do
// perfil (nº 347/350, em perfil-comum.php) e pelo link direto da
// conversa chat.php (nº 304). O endereço principal do site passa a ser
// o próprio perfil (nº 346 absorvido).
// A confirmação de +18, que NÃO some do site, continua na PORTA DO
// CONTEÚDO (idade.php), antes de ver o perfil e a grade.
entry_mark_seen(); // visita conhecida (marcador mantido; não decide mais a entrada)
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
