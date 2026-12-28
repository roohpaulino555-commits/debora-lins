<?php
require __DIR__ . '/lib.php';
start_session();
// Nº 354 (dono, 27/12): ENTRADA NOVA PRA TODO MUNDO — substitui os
// nº 301, 307 e 337 e absorve o nº 346. Quem abre o link do site cai
// DIRETO na página do PERFIL dela (esta página: capa, foto do perfil,
// contadores, botão de assinar com o preço do admin e as fotos
// borradas embaixo), em QUALQUER visita, de QUALQUER aparelho.
// Nº 369 (dono, 28/12): o BATE-PAPO do site ACABOU — a página da
// conversa (chat.php) foi desativada e apagada, e nenhuma entrada
// leva pra ela. A conversa agora é só no WhatsApp: pelo botão verde
// 'Conversar comigo no WhatsApp' do perfil (nº 347/367, em
// perfil-comum.php). O endereço principal do site é o próprio perfil.
// A confirmação de +18, que NÃO some do site, continua na PORTA DO
// CONTEÚDO (idade.php), antes de ver o perfil e a grade.
entry_mark_seen(); // visita conhecida (marcador mantido; não decide mais a entrada)
if (!age_confirmed()) { header('Location: ' . age_gate_url('')); exit; }
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
track_page('perfil'); // nº 377: entrada + visualização de página (toda abertura)
$paginaAtual = 'postagens';
require __DIR__ . '/perfil-comum.php';
// Nº 313 (dono, 27/12): POSTAGENS = feed em COLUNA (uma publicação debaixo
// da outra, uma foto por vez, estilo feed do Instagram) — NÃO é grade.
// Nº 375 (dono, 28/12): título grande 'Postagens' REMOVIDO — quem ocupa
// esse lugar é a fileira de ícones nova no topo (perfil-comum.php).
echo '<section class="postagens-sec" id="postagens">';
echo '<div class="feed feed-vertical' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$allPosts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($allPosts as $p) { echo $renderPost313($p); }
echo '</div></section>';
track_impressions('postagens', is_array($allPosts) ? count($allPosts) : 0); // nº 377: cada publicação exibida = 1 impressão
require __DIR__ . '/perfil-rodape.php';
