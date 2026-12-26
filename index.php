<?php
require __DIR__ . '/lib.php';
start_session();
if (isset($_POST['confirm_age'])) {
    if (!csrf_ok()) { http_response_code(400); exit('Requisição inválida.'); }
    $_SESSION['age18'] = 1;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('age18', '1', ['expires' => time() + 60*60*24*30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: ' . site_url('')); exit;
}
if (!age_confirmed()) {
    head('Débora Lins — Conteúdo exclusivo', 'Perfil oficial da Débora Lins. Conteúdo exclusivo para assinantes, maiores de 18 anos.');
    $ageAvatar = setting('avatar_file');
    echo '<main class="agegate">'
        . '<div class="age-hero"><div class="age-avatar-wrap">'
        . '<div class="age-avatar" ' . ($ageAvatar ? 'style="background-image:url(' . e(site_url('uploads/' . $ageAvatar)) . ')"' : '') . '>' . ($ageAvatar ? '' : 'DL') . '</div>'
        . '<span class="age-seal" aria-label="Maiores de 18 anos">18+</span></div>'
        . '<h1 class="age-name">Débora Lins</h1><p class="age-handle">@deboralins</p></div>'
        . '<div class="age-card">'
        . '<h2>Conteúdo exclusivo</h2>'
        . '<p>Este perfil é destinado a maiores de 18 anos. Você confirma que tem 18 anos ou mais?</p>'
        . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
        . '<button class="btn-main age-yes" name="confirm_age" value="1">Sim, tenho 18 anos ou mais</button></form>'
        . '<a class="age-no" href="https://www.google.com">Não, sair</a>'
        . '</div>'
        . '<p class="age-terms">Ao entrar, você concorda com os termos do site.</p>'
        . '</main>';
    foot(); exit;
}
$user = current_user();
$sub = has_active_sub($user);
$cover = setting('cover_file');
$avatar = setting('avatar_file');
$bio = setting('bio', 'Bem-vindo ao meu perfil oficial. Aqui você acompanha minhas fotos e vídeos exclusivos, só para assinantes.');
$plan = avulso_plan();
$priceTxt = $plan ? money((int)$plan['price_cents']) : 'R$ 29,90';
$allPosts = db()->query("SELECT * FROM posts WHERE COALESCE(exclusive,0)=0 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$exclusivePosts = db()->query("SELECT * FROM posts WHERE COALESCE(exclusive,0)=1 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$nPhotos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='photo'")->fetchColumn();
$nVideos = (int)db()->query("SELECT COUNT(*) FROM posts WHERE kind='video'")->fetchColumn();
$nSubs = (int)db()->query("SELECT COUNT(*) FROM users WHERE sub_until > " . time() . " AND COALESCE(is_test,0)=0 AND phone<>'85991886568'")->fetchColumn();
// Nº 275: exibição pública = base 190 + reais. $nSubs (real) não muda; admin usa o real.
$nSubsPublic = public_subscribers_count($nSubs);
$aba = $sub ? (($_GET['aba'] ?? '') === 'videos' ? 'videos' : 'fotos') : '';
$posts = $allPosts;
if ($sub && $aba === 'fotos') $posts = array_values(array_filter($allPosts, fn($p) => $p['kind'] === 'photo'));
if ($sub && $aba === 'videos') $posts = array_values(array_filter($allPosts, fn($p) => $p['kind'] === 'video'));

head('Débora Lins (@deboralins)', 'Perfil oficial da Débora Lins: fotos e vídeos exclusivos para assinantes. Acesso de 30 dias por R$ 29,90.');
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
if (!$sub) {
    // VISITANTE: contadores Fotos, Vídeos e Assinantes
    echo '<div class="counters"><div><strong>' . $nPhotos . '</strong><span>Fotos</span></div>'
       . '<div><strong>' . $nVideos . '</strong><span>Vídeos</span></div>'
       . '<div><strong>' . $nSubsPublic . '</strong><span>Assinantes</span></div></div>';
    if (is_owner_test($user)) {
        echo '<p class="sub-ok">Conta do dono (teste): acesso liberado permanentemente, sem vencimento.</p>';
    } elseif ($user && (int)$user['sub_until'] > 0) {
        echo '<p class="sub-warn">Seu acesso venceu em ' . date('d/m/Y', (int)$user['sub_until']) . '.</p>';
    }
    echo '<div class="cta-stack"><a class="btn-main btn-wide" href="' . e(site_url('assinar.php')) . '">Assinar · ' . e($priceTxt) . '</a>'
       . '<p class="cta-note">Acesso a 30 dias de conteúdos diários</p>'
       . '<a class="btn-ghost btn-wide" href="' . e(site_url('chat.php')) . '">Conversar comigo</a></div>';
} else {
    // ASSINANTE: sem botão de assinar e sem número de assinantes
    echo '<div class="counters"><div><strong>' . $nPhotos . '</strong><span>Fotos</span></div>'
       . '<div><strong>' . $nVideos . '</strong><span>Vídeos</span></div></div>';
    if (is_owner_test($user)) {
        echo '<p class="sub-ok">Conta do dono (teste): acesso liberado permanentemente, sem vencimento.</p>';
    } else {
        $daysLeft = sub_days_left($user);
        echo '<p class="sub-ok">Seu acesso está ativo até ' . date('d/m/Y', (int)$user['sub_until']) . ($daysLeft <= 5 ? ' — acaba em ' . $daysLeft . ($daysLeft === 1 ? ' dia' : ' dias') . ', renove na página de assinar para somar mais 30 dias sem perder nenhum dia pago.' : '') . '.</p>';
    }
    echo '<div class="cta-stack"><a class="btn-ghost btn-wide" href="' . e(site_url('chat.php')) . '">Conversar comigo</a></div>';
    echo '<nav class="tabs" id="midias"><a class="' . ($aba === 'fotos' ? 'on' : '') . '" href="' . e(site_url('?aba=fotos#midias')) . '">Fotos</a>'
       . '<a class="' . ($aba === 'videos' ? 'on' : '') . '" href="' . e(site_url('?aba=videos#midias')) . '">Vídeos</a></nav>';
}
if (!$sub) echo '<span id="midias"></span>';
echo '<section class="feed" id="postagens">';
if (!$posts) echo '<p class="empty">Novas publicações chegando por aqui.</p>';
foreach ($posts as $p) {
    // Visitante: grade TODA borrada, sem nenhuma foto aberta.
    $locked = !$sub;
    echo '<article class="post">';
    if ($p['kind'] === 'photo') {
        if ($locked) {
            echo '<div class="media locked blur-light"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Publicação exclusiva para assinantes" width="400" height="400" loading="lazy"><span class="lock">&#128274; Assinantes</span></div>';
        } else {
            echo '<div class="media"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Foto da Débora Lins') . '" width="400" height="400" loading="lazy"></div>';
        }
    } else {
        if ($locked) {
            echo '<div class="media locked blur-light"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Vídeo exclusivo para assinantes" width="400" height="400" loading="lazy"><span class="lock">&#128274; Vídeo — Assinantes</span></div>';
        } else {
            echo '<div class="media"><video controls preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="400"></video></div>';
        }
    }
    if ($p['caption'] && $sub) echo '<p class="caption">' . e($p['caption']) . '</p>';
    echo '</article>';
}
echo '</section>';
// EXCLUSIVO: pago à parte, por item, mesmo para assinante
echo '<section class="exclusive" id="exclusivo"><h2>Exclusivo</h2><p class="hint">Conteúdos especiais vendidos separadamente: você paga só pelo item e ele libera só pra você, mesmo já sendo assinante.</p>';
if (!$exclusivePosts) echo '<p class="empty">Nenhum conteúdo exclusivo à venda agora.</p>';
echo '<div class="feed">';
foreach ($exclusivePosts as $p) {
    $unlocked = has_exclusive_access($user, $p);
    echo '<article class="post">';
    if ($unlocked) {
        if ($p['kind'] === 'photo') echo '<div class="media"><img src="' . e(site_url('media.php?id=' . $p['id'])) . '" alt="' . e($p['caption'] ?: 'Conteúdo exclusivo da Débora Lins') . '" width="400" height="400" loading="lazy"></div>';
        else echo '<div class="media"><video controls preload="metadata" src="' . e(site_url('media.php?id=' . $p['id'])) . '" width="400" height="400"></video></div>';
        if ($p['caption']) echo '<p class="caption">' . e($p['caption']) . '</p>';
    } else {
        echo '<div class="media locked blur-light"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Conteúdo exclusivo à venda" width="400" height="400" loading="lazy"><span class="lock">&#128274; Exclusivo</span></div>';
        if ($p['caption']) echo '<p class="caption">' . e($p['caption']) . '</p>';
        echo '<p class="ex-price">' . money((int)($p['price_cents'] ?? 0)) . '</p>'
           . '<a class="btn-small" href="' . e(site_url('exclusivo.php?id=' . (int)$p['id'])) . '">Liberar por ' . money((int)($p['price_cents'] ?? 0)) . '</a>';
    }
    echo '</article>';
}
echo '</div></section>';
echo '<nav class="bottomtabs"><a href="#postagens">Postagens</a><a href="#midias">Mídias</a><a href="#exclusivo">Exclusivo</a></nav>';
echo '</main>';
foot();
