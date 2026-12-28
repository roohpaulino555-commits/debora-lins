<?php
// Nº 346 (dono, 27/12) + Nº 354: LINK DIRETO E FIXO DO PERFIL — /perfil
// Endereço fixo da VITRINE dela (capa, foto, contadores, grade e o
// botão Assinar). O nº 354 absorveu o nº 346: o endereço PRINCIPAL do
// site (index) também passou a ser o perfil, pra todo mundo. Quem abre
// /perfil (reescrito pra esta página pelo .htaccess) ou perfil.php cai
// SEMPRE no perfil, nunca direto no checkout (assinar.php) — a
// compra continua sendo pelo botão Assinar desta página. Nº 369: o
// bate-papo do site acabou; a conversa é só pelo botão WhatsApp do
// perfil (assinante ativo abre o WhatsApp dela, nº 367).
// A confirmação de idade 18+ continua na porta do conteúdo: sem ela,
// a pessoa passa por idade.php e volta pra cá (perfil.php entra na
// lista fechada de destinos de age_next_path(), em lib.php).
require __DIR__ . '/lib.php';
start_session();
entry_mark_seen(); // abrir o perfil direto já conta como visita conhecida
if (!age_confirmed()) { header('Location: ' . age_gate_url('perfil.php')); exit; }
$user = current_user();
track_visit(); // visita real do site (1 por visitante/dia)
track_page('perfil'); // nº 377: entrada + visualização de página (toda abertura)
$paginaAtual = 'postagens';
require __DIR__ . '/perfil-comum.php';
// Mesma seção de Postagens do index (nº 313): feed em COLUNA.
// Nº 375 (dono, 28/12): título grande 'Postagens' REMOVIDO — quem ocupa
// esse lugar é a fileira de ícones nova no topo (perfil-comum.php).
echo '<section class="postagens-sec" id="postagens">';
echo '<div class="feed feed-vertical' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$allPosts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($allPosts as $p) { echo $renderPost313($p); }
echo '</div></section>';
track_impressions('postagens', is_array($allPosts) ? count($allPosts) : 0); // nº 377: cada publicação exibida = 1 impressão
require __DIR__ . '/perfil-rodape.php';
