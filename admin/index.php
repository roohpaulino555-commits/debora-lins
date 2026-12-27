<?php
// Admin do dono — SÓ a conta do dono entra. Conta comum e visitante: acesso negado.
// A senha do dono é criada por ELE nesta tela (setup), nunca por chat/cofre/fila.
require dirname(__DIR__) . '/lib.php';
start_session();
$user = current_user();

// SETUP: primeira vez, o dono cria a senha dele aqui, com o e-mail do admin.
if (!owner_exists()) {
    head('Criar acesso do dono — Débora Lins', 'Configuração inicial do admin.');
    $err = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $pass = (string)($_POST['pass'] ?? '');
        if ($email !== strtolower(cfg()['owner_email'])) $err = 'Use o e-mail do dono: ' . cfg()['owner_email'];
        elseif (strlen($pass) < 8) $err = 'A senha do admin precisa de pelo menos 8 caracteres.';
        else {
            db()->prepare("INSERT INTO users (phone, pass_hash, is_owner, created_at) VALUES (?,?,1,?)")
                ->execute([$email, password_hash($pass, PASSWORD_DEFAULT), time()]);
            login_user((int)db()->lastInsertId());
            header('Location: ' . site_url('admin/')); exit;
        }
    }
    echo '<main class="auth"><h1>Primeiro acesso do dono</h1><p>Crie aqui a sua senha de administrador. Ela fica só com você.</p>';
    if ($err) echo '<p class="err">' . e($err) . '</p>';
    echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
       . '<label>E-mail do dono<input type="email" name="email" required value="' . e(cfg()['owner_email']) . '"></label>'
       . '<label>Crie sua senha<input type="password" name="pass" required></label>'
       . '<button class="btn-main">Criar meu acesso</button></form></main>';
    foot(); exit;
}
if (!$user) { header('Location: ' . site_url('entrar.php')); exit; }
if (!is_owner($user)) { http_response_code(403); head('Acesso negado', 'Área restrita.'); echo '<main class="auth"><h1>Acesso negado</h1><p>Esta área é só do dono do site.</p></main>'; foot(); exit; }

// Ações
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $a = $_POST['action'] ?? '';
    if ($a === 'profile') {
        set_setting('bio', mb_substr(trim((string)($_POST['bio'] ?? '')), 0, 500));
        foreach (['cover' => ['cover_file', 1600, 900], 'avatar' => ['avatar_file', 800, 800]] as $field => [$key, $mw, $mh]) {
            if (!empty($_FILES[$field]['tmp_name']) && is_uploaded_file($_FILES[$field]['tmp_name'])) {
                if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
                $dest = __DIR__ . '/../uploads/' . $field . '-' . time();
                $saved = optimize_image($_FILES[$field]['tmp_name'], $dest, $mw, $mh);
                if ($saved) set_setting($key, $saved);
            }
        }
        $msg = 'Perfil atualizado.';
    } elseif ($a === 'post') {
        $kind = $_POST['kind'] === 'video' ? 'video' : 'photo';
        $locked = !empty($_POST['locked']) ? 1 : 0;
        $isExclusive = !empty($_POST['exclusive']) ? 1 : 0;
        $exPrice = (int)round(((float)str_replace(',', '.', $_POST['ex_price'] ?? '0')) * 100);
        if ($isExclusive) $locked = 1;
        $caption = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 300);
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $mediaDir = __DIR__ . '/../data/media';
            if (!is_dir($mediaDir)) mkdir($mediaDir, 0775, true);
            if ($kind === 'photo') {
                $saved = optimize_image($_FILES['file']['tmp_name'], $mediaDir . '/post-' . time(), 1200, 1200);
                if ($saved) {
                    // miniatura com borrado LEVE (nº 274: deixa entrever, sem abrir)
                    $src = imagecreatefromwebp($mediaDir . '/' . $saved);
                    $w = imagesx($src); $h = imagesy($src);
                    $tiny = imagecreatetruecolor(36, 36); imagecopyresampled($tiny, $src, 0, 0, 0, 0, 36, 36, $w, $h);
                    $blur = imagecreatetruecolor($w, $h); imagecopyresampled($blur, $tiny, 0, 0, 0, 0, $w, $h, 36, 36);
                    $thumbName = 'blur-' . $saved; imagewebp($blur, $mediaDir . '/' . $thumbName, 70);
                    db()->prepare("INSERT INTO posts (kind, file, thumb, caption, locked, created_at, exclusive, price_cents) VALUES ('photo',?,?,?,?,?,?,?)")
                        ->execute([$saved, $thumbName, $caption, $locked, time(), $isExclusive, $exPrice]);
                    $msg = 'Foto publicada.';
                } else $msg = 'Arquivo de imagem inválido.';
            } else {
                $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['mp4', 'webm', 'mov'], true) || $_FILES['file']['size'] > 200 * 1024 * 1024) $msg = 'Vídeo inválido (mp4/webm/mov, até 200 MB).';
                else {
                    $name = 'video-' . time() . '.' . $ext;
                    move_uploaded_file($_FILES['file']['tmp_name'], $mediaDir . '/' . $name);
                    // pôster borrado genérico para o feed de quem não assina
                    $canvas = imagecreatetruecolor(600, 600);
                    $pink = imagecolorallocate($canvas, 120, 60, 90); imagefill($canvas, 0, 0, $pink);
                    $thumbName = 'blur-' . pathinfo($name, PATHINFO_FILENAME) . '.webp';
                    imagewebp($canvas, $mediaDir . '/' . $thumbName, 70);
                    db()->prepare("INSERT INTO posts (kind, file, thumb, caption, locked, created_at, exclusive, price_cents) VALUES ('video',?,?,?,?,?,?,?)")
                        ->execute([$name, $thumbName, $caption, $locked, time(), $isExclusive, $exPrice]);
                    $msg = 'Vídeo publicado.';
                }
            }
        }
    } elseif ($a === 'delpost') {
        $st = db()->prepare("SELECT * FROM posts WHERE id=?"); $st->execute([(int)$_POST['id']]);
        if ($p = $st->fetch(PDO::FETCH_ASSOC)) {
            @unlink(__DIR__ . '/../data/media/' . basename($p['file']));
            if ($p['thumb']) @unlink(__DIR__ . '/../data/media/' . basename($p['thumb']));
            db()->prepare("DELETE FROM posts WHERE id=?")->execute([$p['id']]);
            $msg = 'Publicação apagada.';
        }
    } elseif ($a === 'chat_preview') {
        // Nº 293 (dono, 26/12): PRÉVIA DO CHAT — o dono define AQUI a foto
        // (de gostinho, NÃO explícita) que a Débora MANDA na conversa no
        // momento certo do papo, seguida de 'e aí, quer ver mais um
        // pouquinho, amor?', conduzindo pra assinatura. Trocar aqui troca
        // na hora a foto que a conversa usa (setting chat_preview_file,
        // arquivo em uploads/ como capa/avatar — fora do deploy).
        $oldPrev = trim(setting('chat_preview_file', ''));
        $delOld = function () use ($oldPrev) {
            if ($oldPrev !== '' && str_starts_with(basename($oldPrev), 'chatprev-')) @unlink(__DIR__ . '/../uploads/' . basename($oldPrev));
        };
        if (!empty($_POST['remove_preview'])) {
            $delOld();
            set_setting('chat_preview_file', '');
            $msg = 'Prévia do chat removida. A conversa volta a provocar só nas palavras até você definir outra foto.';
        } elseif (!empty($_FILES['preview_file']['tmp_name']) && is_uploaded_file($_FILES['preview_file']['tmp_name'])) {
            if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
            $saved = optimize_image($_FILES['preview_file']['tmp_name'], __DIR__ . '/../uploads/chatprev-' . time(), 900, 900);
            if ($saved) { $delOld(); set_setting('chat_preview_file', $saved); $msg = 'Prévia do chat salva. É essa foto que a Débora vai mandar na conversa, no momento certo do papo.'; }
            else $msg = 'Arquivo de imagem inválido. Envie uma foto (jpg, png ou webp).';
        } elseif ((int)($_POST['preview_post_id'] ?? 0) > 0) {
            $st = db()->prepare("SELECT * FROM posts WHERE id=? AND kind='photo'"); $st->execute([(int)$_POST['preview_post_id']]);
            $pp = $st->fetch(PDO::FETCH_ASSOC);
            $srcF = $pp ? __DIR__ . '/../data/media/' . basename((string)$pp['file']) : '';
            if ($pp && is_file($srcF)) {
                if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
                $saved = optimize_image($srcF, __DIR__ . '/../uploads/chatprev-' . time(), 900, 900);
                if ($saved) { $delOld(); set_setting('chat_preview_file', $saved); $msg = 'Prévia do chat salva a partir da publicação #' . (int)$pp['id'] . '. É essa foto que a Débora vai mandar na conversa.'; }
                else $msg = 'Não consegui usar essa publicação como prévia. Tente enviar a foto pelo campo de envio.';
            } else $msg = 'Publicação não encontrada. Escolha uma foto já publicada ou envie uma nova.';
        } else $msg = 'Escolha uma foto: envie um arquivo novo ou selecione uma foto já publicada.';
    } elseif ($a === 'formats') {
        // Nº 285: caixinhas VÍDEO e IMAGEM — vale na hora, só exibição.
        set_setting('format_video_enabled', !empty($_POST['fmt_video']) ? '1' : '0');
        set_setting('format_photo_enabled', !empty($_POST['fmt_photo']) ? '1' : '0');
        $msg = 'Formatos salvos. Vale na hora no site inteiro; nada foi apagado.';
    } elseif ($a === 'plan') {
        $label = mb_substr(trim((string)($_POST['label'] ?? '')), 0, 60);
        $days = max(1, (int)($_POST['days'] ?? 0));
        $price = (int)round(((float)str_replace(',', '.', $_POST['price'] ?? '0')) * 100);
        if (!empty($_POST['id'])) db()->prepare("UPDATE plans SET label=?, days=?, price_cents=?, active=? WHERE id=?")
            ->execute([$label, $days, $price, !empty($_POST['active']) ? 1 : 0, (int)$_POST['id']]);
        elseif ($label && $price > 0) db()->prepare("INSERT INTO plans (label, days, price_cents, active) VALUES (?,?,?,1)")->execute([$label, $days, $price]);
        $msg = 'Pacote salvo. Vale na hora no site e no checkout; quem já pagou não perde nada.';
    } elseif ($a === 'settings') {
        set_setting('livepix_url', trim((string)($_POST['livepix_url'] ?? '')));
        set_setting('wa_reminders', !empty($_POST['wa_reminders']) ? '1' : '0');
        set_setting('wa_api_url', trim((string)($_POST['wa_api_url'] ?? '')));
        set_setting('wa_api_token', trim((string)($_POST['wa_api_token'] ?? '')));
        set_setting('wa_chip', preg_replace('/\D/', '', (string)($_POST['wa_chip'] ?? '')));
        if (trim(setting('reminder_key', '')) === '') set_setting('reminder_key', bin2hex(random_bytes(16)));
        set_setting('chat_enabled', !empty($_POST['chat_enabled']) ? '1' : '0');
        set_setting('chat_tone', in_array($_POST['chat_tone'] ?? '', ['provocante', 'carinhosa', 'direta'], true) ? $_POST['chat_tone'] : 'provocante');
        $msg = 'Configurações salvas.';
    }
    $user = current_user();
}
$subs = db()->query("SELECT * FROM users WHERE is_owner=0 AND COALESCE(is_test,0)=0 AND phone<>'85991886568' AND sub_until > 0 ORDER BY sub_until DESC")->fetchAll(PDO::FETCH_ASSOC);
$testAccounts = db()->query("SELECT * FROM users WHERE COALESCE(is_test,0)=1 OR phone='85991886568' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$revenue = (int)db()->query("SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND COALESCE(u.is_test,0)=0 AND u.phone<>'85991886568'")->fetchColumn();
$plans = db()->query("SELECT * FROM plans ORDER BY days")->fetchAll(PDO::FETCH_ASSOC);
$posts = db()->query("SELECT * FROM posts ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$logs = db()->query("SELECT * FROM pay_log ORDER BY id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
$chats = db()->query("SELECT cm.*, u.phone FROM chat_messages cm JOIN users u ON u.id=cm.user_id ORDER BY cm.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);

head('Admin — Débora Lins', 'Painel do dono do site Débora Lins.');
echo '<main class="admin"><h1>Admin — Débora Lins</h1>';
if ($msg) echo '<p class="ok">' . e($msg) . '</p>';
// Nº 293: admin reorganizado em ABAS — Geral | Conteúdo (onde mora a
// Prévia do chat) | Pacotes e pagamento | Conversas. Só exibição: cada
// seção continua sendo o mesmo formulário/ação de antes, dentro da aba.
echo '<nav class="admin-tabs" role="tablist" aria-label="Áreas do admin">'
   . '<button type="button" class="atab on" data-atab="geral">Geral</button>'
   . '<button type="button" class="atab" data-atab="conteudo">Conteúdo</button>'
   . '<button type="button" class="atab" data-atab="pacotes">Pacotes e pagamento</button>'
   . '<button type="button" class="atab" data-atab="conversas">Conversas</button></nav>';
echo '<section data-panel="geral"><h2>Visão geral</h2><p>Receita confirmada: <strong>' . money($revenue) . '</strong> · Assinantes ativos: <strong>' . count(array_filter($subs, fn($s) => (int)$s['sub_until'] > time())) . '</strong></p>'
   . (trim(setting('livepix_url', '')) === '' ? '<p class="err">Pagamento: falta colar o link da sua página de pagamento (LivePix) em Configurações — é o único passo pendente para começar a vender.</p>' : '<p class="ok">Pagamento ligado e confirmando sozinho pelo aviso automático.</p>') . '</section>';

echo '<section data-panel="conteudo"><h2>Formatos no site</h2><p class="hint">Marque o que aparece no site. Desmarcar esconde aquele formato na hora de tudo que é público (perfil, abas, Exclusivo) — nada é apagado e o conteúdo continua salvo aqui no admin. Marcar de novo traz de volta.</p>'
   . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="formats">'
   . '<label class="chk"><input type="checkbox" name="fmt_video" value="1" ' . (format_enabled('video') ? 'checked' : '') . '> Vídeo</label>'
   . '<label class="chk"><input type="checkbox" name="fmt_photo" value="1" ' . (format_enabled('photo') ? 'checked' : '') . '> Imagem</label>'
   . '<button class="btn-main">Salvar formatos</button></form></section>';

echo '<section data-panel="conteudo"><h2>Perfil (capa, foto e bio)</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="profile">'
   . '<label>Bio<textarea name="bio" maxlength="500">' . e(setting('bio', '')) . '</textarea></label>'
   . '<label>Capa (foto não explícita)<input type="file" name="cover" accept="image/*"></label>'
   . '<label>Foto de perfil (não explícita)<input type="file" name="avatar" accept="image/*"></label>'
   . '<button class="btn-main">Salvar perfil</button></form></section>';

$prevFile = trim(setting('chat_preview_file', ''));
$photoPosts = array_values(array_filter($posts, fn($p) => ($p['kind'] ?? '') === 'photo'));
echo '<section data-panel="conteudo"><h2>Prévia do chat</h2>'
   . '<p class="hint">É a foto de gostinho (não explícita) que a Débora MANDA na conversa, no momento certo do papo — logo depois ela pergunta “e aí, quer ver mais um pouquinho, amor?” e conduz pra assinatura. Trocar a foto aqui troca na hora a prévia que a conversa usa.</p>';
if ($prevFile !== '') echo '<p><img class="admin-preview-img" src="' . e(site_url('uploads/' . $prevFile)) . '" alt="Prévia do chat atual" width="220" height="220" loading="lazy"></p><p class="hint">Prévia atual: ' . e($prevFile) . '</p>';
else echo '<p class="err">Nenhuma prévia definida ainda: sem ela, a conversa só provoca nas palavras e não manda foto nenhuma.</p>';
echo '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="chat_preview">'
   . '<label>Enviar uma foto nova de prévia<input type="file" name="preview_file" accept="image/*"></label>';
if ($photoPosts) {
    echo '<label>Ou escolher uma foto já publicada<select name="preview_post_id"><option value="0">— nenhuma —</option>';
    foreach ($photoPosts as $pp) echo '<option value="' . (int)$pp['id'] . '">#' . (int)$pp['id'] . ' — ' . e($pp['caption'] !== '' ? $pp['caption'] : 'foto sem legenda') . ' (' . date('d/m/Y', (int)$pp['created_at']) . ')</option>';
    echo '</select></label>';
}
echo '<button class="btn-main">Salvar prévia do chat</button></form>';
if ($prevFile !== '') echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="chat_preview"><input type="hidden" name="remove_preview" value="1"><button>Remover prévia</button></form>';
echo '</section>';

echo '<section data-panel="conteudo"><h2>Nova publicação</h2><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="post">'
   . '<label>Tipo<select name="kind"><option value="photo">Foto</option><option value="video">Vídeo</option></select></label>'
   . '<label>Arquivo<input type="file" name="file" required></label>'
   . '<label>Legenda<input type="text" name="caption" maxlength="300"></label>'
   . '<label class="chk"><input type="checkbox" name="locked" value="1" checked> Bloqueado (só assinantes veem)</label>'
   . '<label class="chk"><input type="checkbox" name="exclusive" value="1"> Exclusivo (pago à parte, por item — nem assinante vê sem comprar)</label>'
   . '<label>Preço do item exclusivo (R$)<input type="text" name="ex_price" placeholder="ex.: 19,90"></label>'
   . '<button class="btn-main">Publicar</button></form>'
   . '<h3>Publicações</h3>';
foreach ($posts as $p) echo '<p>#' . (int)$p['id'] . ' ' . e($p['kind']) . ' — ' . ((int)($p['exclusive'] ?? 0) ? 'EXCLUSIVO ' . money((int)($p['price_cents'] ?? 0)) : ((int)$p['locked'] ? 'bloqueado' : 'livre')) . ' — ' . e($p['caption']) . ' <form method="post" class="inline"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="delpost"><input type="hidden" name="id" value="' . (int)$p['id'] . '"><button>Apagar</button></form></p>';
echo '</section>';

echo '<section data-panel="pacotes"><h2>Pacotes de assinatura</h2>';
foreach ($plans as $pl) echo '<form method="post" class="plan-edit"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="' . (int)$pl['id'] . '">'
   . '<input name="label" value="' . e($pl['label']) . '"><input name="days" type="number" value="' . (int)$pl['days'] . '" title="dias"><input name="price" value="' . number_format($pl['price_cents'] / 100, 2, ',', '.') . '" title="preço R$">'
   . '<label class="chk"><input type="checkbox" name="active" value="1" ' . ($pl['active'] ? 'checked' : '') . '> ativo</label><button>Salvar</button></form>';
echo '<form method="post" class="plan-edit"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="plan">'
   . '<input name="label" placeholder="Novo pacote"><input name="days" type="number" placeholder="dias"><input name="price" placeholder="preço R$"><button>Criar pacote</button></form></section>';

echo '<section data-panel="geral"><h2>Conta do dono/teste</h2>';
if (!$testAccounts) echo '<p>Conta do dono/teste (celular 85991886568) ainda não cadastrada — ao ser criada com esse celular, ela é marcada automaticamente.</p>';
foreach ($testAccounts as $t) echo '<p>' . e($t['phone']) . ' — <strong>conta do dono/teste</strong> — acesso grátis permanente, sem vencimento — <em>não conta como assinante pagante, não entra na receita nem nas estatísticas de vendas</em></p>';
echo '</section>';

echo '<section data-panel="geral"><h2>Assinantes</h2>';
if (!$subs) echo '<p>Nenhum assinante ainda.</p>';
foreach ($subs as $s) echo '<p>' . e($s['phone']) . ' — ' . e($s['plan_label']) . ' — válido até ' . ((int)$s['sub_until'] ? date('d/m/Y', (int)$s['sub_until']) : '—') . ((int)$s['sub_until'] > time() ? ' (ativo)' : ' (vencido)') . '</p>';
echo '</section>';

if (trim(setting('reminder_key', '')) === '') set_setting('reminder_key', bin2hex(random_bytes(16)));
$reminders = db()->query("SELECT r.*, u.phone FROM reminders r JOIN users u ON u.id=r.user_id ORDER BY r.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
echo '<section data-panel="pacotes"><h2>Configurações e pagamento</h2><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="settings">'
   . '<label>Link da página de PAGAMENTO ÚNICO (LivePix, R$ 29,90 — NÃO é link de assinatura)<input type="url" name="livepix_url" value="' . e(setting('livepix_url', '')) . '" placeholder="https://livepix.gg/..."></label>'
   . '<p class="hint">Modelo avulso (nº 270): o botão Pagar/Renovar abre essa página de pagamento único; só o pagamento confirmado libera +30 dias. Evento de assinatura do LivePix é ignorado pelo webhook.</p>'
   . '<p class="hint">Endereço do aviso automático (webhook), para cadastrar no provedor: <code>' . e(site_url('webhook-livepix.php')) . '</code></p>'
   . '<h3>Lembrete de vencimento no WhatsApp (3 dias antes e no dia)</h3>'
   . '<label class="chk"><input type="checkbox" name="wa_reminders" value="1" ' . (setting('wa_reminders', '1') === '1' ? 'checked' : '') . '> Lembretes ligados</label>'
   . '<label>Número do chip WhatsApp (o que o dono vai providenciar)<input type="tel" name="wa_chip" value="' . e(setting('wa_chip', '')) . '" placeholder="85 99999-9999"></label>'
   . '<label>Endereço (URL) da API desse chip<input type="url" name="wa_api_url" value="' . e(setting('wa_api_url', '')) . '" placeholder="https://.../send"></label>'
   . '<label>Token da API do chip<input type="password" name="wa_api_token" value="' . e(setting('wa_api_token', '')) . '" autocomplete="off"></label>'
   . '<p class="hint">Sem a URL da API preenchida, os lembretes ficam registrados como “na fila” abaixo — nada é fingido como enviado. Endereço do cron dos lembretes: <code>' . e(site_url('lembretes.php?key=' . setting('reminder_key', ''))) . '</code> (rodar 1x ao dia).</p>'
   . '<label class="chk"><input type="checkbox" name="chat_enabled" value="1" ' . (setting('chat_enabled', '1') === '1' ? 'checked' : '') . '> Bate-papo com a Débora ligado</label>'
   . '<label>Tom do bate-papo<select name="chat_tone"><option value="provocante">Provocante</option><option value="carinhosa">Carinhosa</option><option value="direta">Direta</option></select></label>'
   . '<button class="btn-main">Salvar configurações</button></form></section>';

echo '<section data-panel="geral"><h2>Lembretes de vencimento (WhatsApp)</h2>';
if (!$reminders) echo '<p>Nenhum lembrete gerado ainda.</p>';
foreach ($reminders as $r) echo '<p>' . e($r['phone']) . ' — ' . ($r['kind'] === 'd3' ? '3 dias antes' : 'dia do vencimento') . ' — vence ' . date('d/m/Y', (int)$r['sub_until']) . ' — <strong>' . e($r['status']) . '</strong> <small>' . date('d/m H:i', (int)$r['created_at']) . '</small></p>';
echo '</section>';

echo '<section data-panel="conversas"><h2>Conversas do bate-papo</h2>';
if (!$chats) echo '<p>Nenhuma conversa ainda.</p>';
foreach ($chats as $cm) echo '<p><strong>' . e($cm['phone']) . '</strong> [' . e($cm['sender'] === 'user' ? 'assinante' : 'Débora') . '] ' . e($cm['sender'] === 'preview' ? '[foto da prévia do chat enviada: ' . $cm['body'] . ']' : $cm['body']) . ' <small>' . date('d/m H:i', (int)$cm['created_at']) . '</small></p>';
echo '</section>';

echo '<section data-panel="pacotes"><h2>Registro de pagamentos</h2>';
foreach ($logs as $l) echo '<p>' . e($l['msg']) . ' <small>' . date('d/m H:i', (int)$l['created_at']) . '</small></p>';
echo '</section></main>';
echo '<script>document.querySelector("select[name=chat_tone]").value="' . e(setting('chat_tone', 'provocante')) . '";'
   . '(function(){var tabs=document.querySelectorAll(".atab"),panels=document.querySelectorAll("[data-panel]");'
   . 'function show(name){tabs.forEach(function(b){b.classList.toggle("on",b.getAttribute("data-atab")===name)});'
   . 'panels.forEach(function(s){s.style.display=(s.getAttribute("data-panel")===name)?"":"none"});'
   . 'try{localStorage.setItem("dlAdminTab",name)}catch(e){}}'
   . 'tabs.forEach(function(b){b.addEventListener("click",function(){show(b.getAttribute("data-atab"))})});'
   . 'var last="geral";try{last=localStorage.getItem("dlAdminTab")||"geral"}catch(e){}'
   . 'if(!document.querySelector(".atab[data-atab=\\""+last+"\\"]"))last="geral";show(last);})();</script>';
foot();
