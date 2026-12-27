<?php
require __DIR__ . '/lib.php';
$user = current_user();
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
echo 'probe-ok';
