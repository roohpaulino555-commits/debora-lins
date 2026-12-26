<?php
require __DIR__ . '/lib.php';
start_session();

// Confirmação de idade 18+ ANTES de ver o perfil
if (isset($_POST['confirm_age'])) {
    if (!csrf_ok()) { http_response_code(400); exit('Requisição inválida.'); }
    $_SESSION['age18'] = 1;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('age18', '1', ['expires' => time() + 60*60*24*30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: ' . site_url('')); exit;
}
if (!age_confirmed()) {
    head('Débora Lins — Conteúdo exclusivo', 'Perfil oficial da Débora Lins. Conteúdo exclusivo para assinantes, maiores de 18 anos.');
    echo '<main class="agegate"><div class="age-card">'
        . '<div class="age-badge">18+</div>'
        . '<h1>Débora Lins</h1>'
        . '<p>Este perfil tem conteúdo exclusivo para <strong>maiores de 18 anos</strong>.</p>'
        . '<p>Você confirma que tem 18 anos ou mais?</p>'
        . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
        . '<button class="btn-main" name="confirm_age" value="1">Sim, tenho 18 anos ou mais</button></form>'
        . '<a class="age-no" href="https://www.google.com">Não, sair</a>'
        . '</div></main>';
    foot(); exit;
}

$user = current_user();
$sub = has_active_sub($user);
$cover = setting('cover_file');
$avatar = setting('avatar_file');
$bio = setting('bio', 'Bem-vindo ao meu perfil oficial. Aqui você acompanha minhas fotos e vídeos exclusivos, só para assinantes.');
$posts = db()->query("SELECT * FROM posts ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$nPhotos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='photo'")->fetchColumn();
$nVideos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='video'")->fetchColumn();
$nSubs = (int)db()->query("SELECT COUNT(*) FROM users WHERE sub_until > " . time() . " AND COALESCE(is_test,0)=0 AND phone<>'85991886568'")->fetchColumn();

head('Débora Lins (@deboralins)', 'Perfil oficial da Débora Lins: fotos e vídeos curtos exclusivos para assinantes. Plano único de R$ 29,90 por 30 dias.');
echo '<header class="topbar"><span class="brand">Débora Lins</span><nav>';
if ($user) {
    echo '<a href="' . e(site_url('conta.php')) . '">Minha conta</a>';
    if (is_owner($user)) echo '<a href="' . e(site_url('admin/')) . '">Admin</a>';
} else {
    echo '<a href="' . e(site_url('entrar.php')) . '">Entrar</a>';
}
echo '</nav></header>';

echo '<main class="profile">';
echo '<div class="cover" style="' . ($cover ? 'background-image:url(' . e(site_url('uploads/' . $cover)) . ')' : '') . '" role="img" aria-label="Capa do perfil"></div>';
echo '<div class="avatar" ' . ($avatar ? 'style="background-image:url(' . e(site_url('uploads/' . $avatar)) . ')"' : '') . '>' . ($avatar ? '' : 'DL') . '</div>';
echo '<h1>Débora Lins</h1><p class="handle">@deboralins</p>';
echo '<p class="bio">' . e($bio) . '</p>';
echo '<div class="counters"><div><strong>' . $nPhotos . '</strong><span>fotos</span></div>'
   . '<div><strong>' . $nVideos . '</strong><span>vídeos</span></div>'
   . '<div><strong>' . $nSubs . '</strong><span>assinantes</span></div></div>';

if (is_owner_test($user)) {
    echo '<p class="sub-ok">Conta do dono (teste): acesso liberado permanentemente, sem vencimento.</p>';
} elseif ($sub) {
    $daysLeft = sub_days_left($user);
    if ($daysLeft <= 5) {
        echo '<p class="sub-warn"><strong>Seu acesso acaba em ' . $daysLeft . ($daysLeft === 1 ? ' dia' : ' dias') . '</strong> (' . date('d/m/Y', (int)$user['sub_until']) . '). Renove agora e os 30 dias somam a partir do vencimento — você não perde nenhum dia pago.</p>'
           . '<a class="btn-main" href="' . e(site_url('assinar.php')) . '">Renovar por mais 30 dias</a>';
    } else {
        echo '<p class="sub-ok">Seu acesso está ativo até ' . date('d/m/Y', (int)$user['sub_until']) . '.</p>';
    }
} elseif ($user && (int)$user['sub_until'] > 0) {
    echo '<p class="sub-warn">Seu acesso venceu em ' . date('d/m/Y', (int)$user['sub_until']) . '. Pague de novo para voltar a ver tudo desbloqueado.</p>'
       . '<a class="btn-main" href="' . e(site_url('assinar.php')) . '">Pagar e liberar de novo</a>';
} else {
    echo '<a class="btn-main" href="' . e(site_url('assinar.php')) . '">Liberar acesso por 30 dias</a>';
}
echo '<a class="btn-ghost" href="' . e(site_url('chat.php')) . '">Conversar comigo</a>';

echo '<section class="feed">';
if (!$posts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($posts as $p) {
    $locked = (int)$p['locked'] === 1 && !$sub;
    echo '<article class="post">';
    if ($p['kind'] === 'photo') {
        if ($locked) {
            echo '<div class="media locked"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Publicação exclusiva para assinantes" width="400" height="400" loading="lazy"><span class="lock">Assinantes</span></div>';
        } else {
            echo '<div class="media"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Foto da Débora Lins') . '" width="400" height="400" loading="lazy"></div>';
        }
    } else {
        if ($locked) {
            echo '<div class="media locked"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Vídeo exclusivo para assinantes" width="400" height="400" loading="lazy"><span class="lock">Vídeo — Assinantes</span></div>';
        } else {
            echo '<div class="media"><video controls preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="400"></video></div>';
        }
    }
    if ($p['caption']) echo '<p class="caption">' . e($p['caption']) . '</p>';
    if ($locked) echo '<a class="btn-small" href="' . e(site_url('assinar.php')) . '">Liberar para ver</a>';
    echo '</article>';
}
echo '</section></main>';
foot();
