<?php
// Nº 346 (dono, 27/12) + Nº 354: LINK DIRETO E FIXO DO PERFIL — /perfil
// Endereço fixo da VITRINE dela (capa, foto, contadores, grade e o
// botão Assinar). O nº 354 absorveu o nº 346: o endereço PRINCIPAL do
// site (index) também passou a ser o perfil, pra todo mundo. Quem abre
// /perfil (reescrito pra esta página pelo .htaccess) ou perfil.php cai
// SEMPRE no perfil, nunca no chat e nunca direto no checkout
// (assinar.php) — a compra continua sendo pelo botão Assinar desta
// página, e o chat se alcança pelo botão WhatsApp do perfil ou pelo
// link direto chat.php.
// A confirmação de idade 18+ continua na porta do conteúdo: sem ela,
// a pessoa passa por idade.php e volta pra cá (perfil.php entra na
// lista fechada de destinos de age_next_path(), em lib.php).
require __DIR__ . '/lib.php';
start_session();
entry_mark_seen(); // abrir o perfil direto já conta como visita conhecida
if (!age_confirmed()) { header('Location: ' . age_gate_url('perfil.php')); exit; }
$user = current_user();
track_visit(); // visita real do site (1 por visitante/dia)
$paginaAtual = 'postagens';
require __DIR__ . '/perfil-comum.php';
// Mesma seção de Postagens do index (nº 313): feed em COLUNA.
echo '<section class="postagens-sec" id="postagens"><h2 class="section-title">Postagens</h2>';
echo '<div class="feed feed-vertical' . ($sub ? ' feed-unlocked' : ' feed-locked') . '">';
if (!$allPosts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($allPosts as $p) { echo $renderPost313($p); }
echo '</div></section>';
require __DIR__ . '/perfil-rodape.php';
