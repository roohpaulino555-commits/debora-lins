<?php
require __DIR__ . '/lib.php';
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\nDisallow: /admin/\nDisallow: /data/\nDisallow: /uploads/\nDisallow: /media.php\nSitemap: " . site_url('sitemap.xml') . "\n";
