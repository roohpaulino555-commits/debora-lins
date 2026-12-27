<?php
// Nº 309 (dono, 27/12): destino do botão 'Entrar na minha conta' da
// conversa. O botão carrega a sessão da conta recém-criada com segurança:
// o link traz um token de USO ÚNICO (guardado no banco só como hash
// SHA-256, válido por 7 dias — ver chat_login_link_for() em lib.php).
// Trocou o token: entra JÁ LOGADO na conta (login_user: sessão + login
// persistente) e cai no perfil/destino da compra, sem digitar o login de
// novo. Sem token válido (usado, vencido ou adulterado) NUNCA entra por
// aqui: quem já está logado neste aparelho segue logado; quem não está
// vai pra página normal de entrar (WhatsApp + senha).
require __DIR__ . '/lib.php';
$dest = '';
$r = chat_login_consume((string)($_GET['t'] ?? ''));
if ($r) {
    login_user((int)$r['user_id']);
    $dest = (string)($r['dest'] ?? '');
}
$u = current_user();
if (!$u) { header('Location: ' . site_url('entrar.php')); exit; }
// Destino gravado no link (validado na criação por safe_next_path):
// página da assinatura ou do item do Exclusivo; sem destino, o perfil
// (nº 337: a página inicial mostra o perfil pra quem já entrou/tem
// conta, assinante ou não — a compra é pelo botão Assinar do perfil).
header('Location: ' . ($dest !== '' ? site_url($dest) : site_url(''))); exit;
