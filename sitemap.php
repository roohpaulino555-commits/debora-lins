<?php
require __DIR__ . '/lib.php';
header('Content-Type: application/xml; charset=utf-8');
$pages = ['', 'perfil.php', 'presentinho.php', 'chat.php', 'assinar.php', 'midias.php', 'exclusivo-lista.php', 'sobre.php', 'contato.php', 'privacidade.php', 'cookies.php', 'termos.php'];
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
foreach ($pages as $p) echo '<url><loc>' . e(site_url($p)) . '</loc></url>';
echo '</urlset>';
