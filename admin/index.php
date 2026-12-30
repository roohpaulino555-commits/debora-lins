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

// Nº 353 (dono, 27/12): ADMIN SEMPRE ATUALIZADO — regra permanente.
// (a) O painel NUNCA é servido de cache: no-store em toda resposta do
// admin, pra o número que ele vê ser o do banco neste segundo.
// (b) Endpoint AO VIVO (?live=1, só do dono): devolve a foto fresca de
// todos os números (admin_live_snapshot, lib.php) em JSON; a página
// aberta consulta sozinha a cada 15s e atualiza os cartões no lugar,
// sem recarregar, sem trocar de aba e sem perder a rolagem.
// (c) A reconciliação de vendas pendentes roda AQUI, antes de QUALQUER
// soma ou listagem do admin (antes ela rodava no meio da página e a
// receita total/do mês e a lista de assinantes podiam ficar de fora).
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
if (($_GET['live'] ?? '') === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(admin_live_snapshot());
    exit;
}
reconcile_recent_pending_sales();

// Ações
// Nº 297: flash de mensagem (o envio com progresso recarrega a página e a
// mensagem do servidor aparece aqui) + resposta JSON pro envio via XHR.
$msg = (string)($_SESSION['flash_msg'] ?? ''); unset($_SESSION['flash_msg']);
$errMsg = (string)($_SESSION['flash_err'] ?? ''); unset($_SESSION['flash_err']);
$isAjaxUpload = (($_SERVER['HTTP_X_UPLOAD_AJAX'] ?? '') === '1');
// Nº 297: envio MAIOR que o limite total do PHP chega com $_POST/$_FILES
// VAZIOS (era o "carrega e some sem erro") — vira mensagem clara.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $tooBig = 'O envio foi grande demais pro servidor e nada foi publicado. Envie fotos de até 20 MB, uma publicação por vez.';
    if ($isAjaxUpload) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'msg' => $tooBig]); exit; }
    $errMsg = $tooBig;
}
if ($isAjaxUpload && $_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'msg' => 'Sua sessão expirou. Recarregue a página e tente de novo.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $a = $_POST['action'] ?? '';
    if ($a === 'notif_seen') {
        // Nº 323: dono abriu o sininho — marca tudo como lido (o contador
        // de não lidos zera; os avisos continuam na lista e no vigia).
        owner_notifications_mark_seen();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($a === 'profile') {
        set_setting('bio', mb_substr(trim((string)($_POST['bio'] ?? '')), 0, 500));
        $perr = [];
        foreach (['cover' => ['cover_file', 1600, 900, 'capa'], 'avatar' => ['avatar_file', 800, 800, 'foto de perfil']] as $field => [$key, $mw, $mh, $label]) {
            // Nº 297: campo enviado (mesmo com erro do PHP) SEMPRE gera
            // retorno: salvou ou mensagem clara — nunca silêncio.
            if (isset($_FILES[$field]) && (int)($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
                [$saved, $serr] = save_uploaded_image($_FILES[$field], __DIR__ . '/../uploads/' . $field . '-' . time(), $mw, $mh);
                if ($saved) set_setting($key, $saved);
                else $perr[] = ucfirst($label) . ': ' . $serr;
            }
        }
        if ($perr) $errMsg = implode(' ', $perr);
        else $msg = 'Perfil atualizado.';
    } elseif ($a === 'post') {
        $kind = $_POST['kind'] === 'video' ? 'video' : 'photo';
        $locked = !empty($_POST['locked']) ? 1 : 0;
        $isExclusive = !empty($_POST['exclusive']) ? 1 : 0;
        $exPrice = (int)round(((float)str_replace(',', '.', $_POST['ex_price'] ?? '0')) * 100);
        if ($isExclusive) $locked = 1;
        $caption = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 300);
        if (!isset($_FILES['file']) || (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $errMsg = $kind === 'video' ? 'Escolha o vídeo pra publicar — nenhum arquivo foi enviado.' : 'Escolha a foto pra publicar — nenhuma imagem foi enviada.';
        } elseif ((int)$_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            $errMsg = upload_error_message((int)$_FILES['file']['error']);
        } elseif (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $mediaDir = __DIR__ . '/../data/media';
            if (!is_dir($mediaDir)) mkdir($mediaDir, 0775, true);
            if ($kind === 'photo') {
                [$saved, $serr] = save_uploaded_image($_FILES['file'], $mediaDir . '/post-' . time(), 1200, 1200);
                if (!$saved) $errMsg = $serr;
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
                }
            } else {
                $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['mp4', 'webm', 'mov'], true) || $_FILES['file']['size'] > 200 * 1024 * 1024) $errMsg = 'Vídeo inválido (mp4/webm/mov, até 200 MB).';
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
    } elseif ($a === 'post_carousel') {
        // Nº 296: CARROSSEL — várias fotos numa publicação só. A primeira
        // vira a foto principal (com borrado leve); as demais ficam em
        // extra_files (JSON) e são servidas por media.php?idx=N com as
        // mesmas regras de acesso da principal.
        $locked = !empty($_POST['locked']) ? 1 : 0;
        $isExclusive = !empty($_POST['exclusive']) ? 1 : 0;
        $exPrice = (int)round(((float)str_replace(',', '.', $_POST['ex_price'] ?? '0')) * 100);
        if ($isExclusive) $locked = 1;
        $caption = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 300);
        $savedList = [];
        $carErrs = [];
        if (!empty($_FILES['files']['tmp_name']) && is_array($_FILES['files']['tmp_name'])) {
            $mediaDir = __DIR__ . '/../data/media';
            if (!is_dir($mediaDir)) mkdir($mediaDir, 0775, true);
            foreach ($_FILES['files']['tmp_name'] as $fi => $tmpF) {
                // Nº 297: cada foto do carrossel é validada — a que falhar
                // entra na mensagem, nunca some em silêncio.
                $one = ['tmp_name' => $tmpF, 'error' => (int)($_FILES['files']['error'][$fi] ?? UPLOAD_ERR_NO_FILE), 'size' => (int)($_FILES['files']['size'][$fi] ?? 0), 'name' => (string)($_FILES['files']['name'][$fi] ?? '')];
                if ($one['error'] === UPLOAD_ERR_NO_FILE) continue;
                [$sv, $serr] = save_uploaded_image($one, $mediaDir . '/post-' . time() . '-' . $fi . '-' . bin2hex(random_bytes(2)), 1200, 1200);
                if ($sv) $savedList[] = $sv;
                else $carErrs[] = 'Foto ' . ($fi + 1) . ': ' . $serr;
            }
        }
        if ($savedList) {
            $first = $savedList[0];
            $src = imagecreatefromwebp($mediaDir . '/' . $first);
            $w = imagesx($src); $h = imagesy($src);
            $tiny = imagecreatetruecolor(36, 36); imagecopyresampled($tiny, $src, 0, 0, 0, 0, 36, 36, $w, $h);
            $blur = imagecreatetruecolor($w, $h); imagecopyresampled($blur, $tiny, 0, 0, 0, 0, $w, $h, 36, 36);
            $thumbName = 'blur-' . $first; imagewebp($blur, $mediaDir . '/' . $thumbName, 70);
            $extras = array_slice($savedList, 1);
            db()->prepare("INSERT INTO posts (kind, file, thumb, caption, locked, created_at, exclusive, price_cents, extra_files) VALUES ('photo',?,?,?,?,?,?,?,?)")
                ->execute([$first, $thumbName, $caption, $locked, time(), $isExclusive, $exPrice, $extras ? json_encode($extras) : '']);
            $msg = 'Carrossel publicado com ' . count($savedList) . ' fotos.';
            if ($carErrs) $errMsg = implode(' ', $carErrs);
        } else $errMsg = $carErrs ? implode(' ', $carErrs) : 'Nenhuma imagem válida no carrossel. Escolha fotos JPG, PNG ou WebP de até 20 MB.';
    } elseif ($a === 'editpost') {
        // Nº 296: EDITAR publicação pela grade (legenda/bloqueio/exclusivo/preço).
        $locked = !empty($_POST['locked']) ? 1 : 0;
        $isExclusive = !empty($_POST['exclusive']) ? 1 : 0;
        $exPrice = (int)round(((float)str_replace(',', '.', $_POST['ex_price'] ?? '0')) * 100);
        if ($isExclusive) $locked = 1;
        $caption = mb_substr(trim((string)($_POST['caption'] ?? '')), 0, 300);
        db()->prepare("UPDATE posts SET caption=?, locked=?, exclusive=?, price_cents=? WHERE id=?")
            ->execute([$caption, $locked, $isExclusive, $exPrice, (int)$_POST['id']]);
        $msg = 'Publicação atualizada.';
    } elseif ($a === 'delpost') {
        $st = db()->prepare("SELECT * FROM posts WHERE id=?"); $st->execute([(int)$_POST['id']]);
        if ($p = $st->fetch(PDO::FETCH_ASSOC)) {
            @unlink(__DIR__ . '/../data/media/' . basename($p['file']));
            foreach ((array)json_decode((string)($p['extra_files'] ?? ''), true) as $xf) @unlink(__DIR__ . '/../data/media/' . basename((string)$xf));
            if ($p['thumb']) @unlink(__DIR__ . '/../data/media/' . basename($p['thumb']));
            db()->prepare("DELETE FROM posts WHERE id=?")->execute([$p['id']]);
            $msg = 'Publicação apagada.';
        }
    } elseif ($a === 'funnel_site_sync') {
        // Nº 366 (substitui o nº 358): ATUALIZAR AGORA — refaz o par do
        // Presentinho na hora com as 2 últimas imagens publicadas NO
        // PRÓPRIO SITE (Postagens), sem esperar a abertura da página
        // nem a autocorreção horária. O Facebook não é mais a fonte.
        gift_site_sync();
        $st366 = setting('presentinho_site_status', '');
        if ($st366 === 'ok') $msg = 'Atualizado agora: o Presentinho está com as duas últimas imagens publicadas no próprio site (Postagens).';
        elseif ($st366 === 'poucas_fotos') $errMsg = 'Atualização feita, mas o site ainda não tem 2 fotos publicadas nas Postagens — publique mais uma foto pra completar o par.';
        else $errMsg = 'Nenhuma foto publicada nas Postagens do site ainda — publique fotos no site pra o Presentinho montar o par.';
    } elseif ($a === 'self_heal_now') {
        // Nº 342: AUTOCORREÇÃO na hora — roda as verificações que o site
        // já faz sozinho 1x/hora e mostra o que foi corrigido.
        $fixes342 = site_self_heal(true);
        $msg = $fixes342 ? 'Autocorreção rodada agora: ' . implode(' ', $fixes342) : 'Autocorreção rodada agora: estava tudo certo, nada precisou ser corrigido.';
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
        // Nº 319: livepix_url (página genérica) NÃO é mais usado pra vender — não salvar.
        // Nº 325: chaves do app do LivePix salvas PELO DONO aqui no admin —
        // ficam SÓ no banco do servidor (nunca no GitHub/chat). Campo de
        // segredo VAZIO = mantém o que já está salvo. Trocar qualquer
        // chave apaga o token em cache, pra próxima cobrança já nascer
        // com a credencial nova.
        $lpId = trim((string)($_POST['livepix_client_id'] ?? ''));
        $lpSec = trim((string)($_POST['livepix_client_secret'] ?? ''));
        $lpHook = trim((string)($_POST['livepix_webhook_secret'] ?? ''));
        $lpChanged = false;
        if ($lpId !== '' && $lpId !== trim(setting('livepix_client_id', ''))) { set_setting('livepix_client_id', $lpId); $lpChanged = true; }
        if ($lpSec !== '' && $lpSec !== trim(setting('livepix_client_secret', ''))) { set_setting('livepix_client_secret', $lpSec); $lpChanged = true; }
        if ($lpHook !== '' && $lpHook !== trim(setting('livepix_webhook_secret', ''))) { set_setting('livepix_webhook_secret', $lpHook); $lpChanged = true; }
        if ($lpChanged) { set_setting('livepix_token', ''); set_setting('livepix_token_exp', '0'); }
        set_setting('wa_reminders', !empty($_POST['wa_reminders']) ? '1' : '0');
        set_setting('wa_api_url', trim((string)($_POST['wa_api_url'] ?? '')));
        set_setting('wa_api_token', trim((string)($_POST['wa_api_token'] ?? '')));
        set_setting('wa_chip', preg_replace('/\D/', '', (string)($_POST['wa_chip'] ?? '')));
        if (trim(setting('reminder_key', '')) === '') set_setting('reminder_key', bin2hex(random_bytes(16)));
        // Nº 367: link do WhatsApp dela (wa.me) — destino do botão do
        // perfil SÓ pra assinante ativo. Salvo como digitado (o perfil
        // valida o destino antes de abrir qualquer coisa externa).
        set_setting('debora_whatsapp_link', mb_substr(trim((string)($_POST['debora_whatsapp_link'] ?? '')), 0, 500));
        // Nº 438: texto do botão principal de assinatura do perfil.
        // Vazio volta ao padrão 'Ver fotos por {preco}'.
        $btn438 = mb_substr(trim((string)($_POST['subscribe_btn_text'] ?? '')), 0, 120);
        set_setting('subscribe_btn_text', $btn438 !== '' ? $btn438 : 'Ver fotos por {preco}');
        $msg = 'Configurações salvas.';
    } elseif ($a === 'manual_reconcile364') {
        // Nº 364: liberação MANUAL desta compra pelo dono — diagnostica
        // a cobrança na API (resposta exata no Registro), confirma a
        // ambiguidade de pendentes e, havendo pagamento pago de valor
        // exato, casa com ESTE pedido e libera os dias nesta conta.
        $oid364 = (int)($_POST['order_id'] ?? 0);
        $st364 = db()->prepare("SELECT * FROM orders WHERE id=?"); $st364->execute([$oid364]);
        $ord364 = $st364->fetch(PDO::FETCH_ASSOC);
        if (!$ord364) $errMsg = 'Pedido não encontrado pra liberação manual (nº 364).';
        elseif ((string)$ord364['status'] === 'paid') $msg = 'Esse pedido já está pago e liberado (nº 364).';
        else { [$ok364, $m364] = manual_reconcile_order364($ord364); if ($ok364) $msg = $m364; else $errMsg = $m364; }
    } elseif ($a === 'livepix_test') {
        // Nº 327 (dono, 27/12): TESTE REAL de geração de cobrança logo
        // depois de salvar as chaves — cria uma cobrança de R$ 1,00 pela
        // API com as credenciais salvas (config.php ou admin), SEM pedido
        // e SEM cliente: ela nunca libera acesso (o webhook só ativa
        // pedido que existe e confere o valor dele) e serve só pra provar
        // que token + criação de cobrança funcionam de ponta a ponta.
        if (!livepix_configured()) {
            $errMsg = 'Teste do LivePix: ainda faltam as chaves. Cole o Client ID e o Client Secret aqui em Configurações e salve antes de testar.';
        } else {
            $pay = livepix_create_payment(100, site_url('admin/'));
            if ($pay) {
                pay_log('nº 327: teste de cobrança do dono OK — cobrança de R$ 1,00 gerada com as chaves salvas (id ' . $pay['id'] . '), sem pedido e sem liberar acesso.');
                $msg = 'Teste do LivePix OK: a cobrança de R$ 1,00 foi gerada com as chaves salvas. O botão de pagar já consegue gerar a cobrança com o valor do plano salvo no admin. Link da cobrança de teste: ' . $pay['url'];
            } else {
                $errMsg = 'Teste do LivePix FALHOU: a API recusou a geração da cobrança com as chaves salvas. O motivo exato está no “Registro de pagamentos” aqui embaixo — confira se as chaves são do app “Site Débora Lins” e se o app tem permissão de pagamentos.';
            }
        }
    }
    $user = current_user();
    // Nº 297: envio via XHR (com barra de progresso) recebe JSON curto e a
    // página recarrega mostrando esta mensagem como flash — a resposta
    // NUNCA fica pendurada: sucesso ou erro, sempre volta.
    if ($isAjaxUpload) {
        if ($errMsg !== '') $_SESSION['flash_err'] = $errMsg;
        if ($msg !== '') $_SESSION['flash_msg'] = $msg;
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $errMsg === '', 'msg' => $errMsg !== '' ? $errMsg : $msg]);
        exit;
    }
}
// Nº 344 (dono, 27/12): TODA assinatura concluída APARECE aqui — a lista
// NÃO exclui mais a conta de teste do dono (is_test / 85991886568): ela
// entra marcada como TESTE. Receita e estatísticas seguem sem o teste
// (abaixo), pra não inflar número real — mas ESCONDER da listagem, nunca.
$subs = db()->query("SELECT * FROM users WHERE is_owner=0 AND sub_until > 0 ORDER BY sub_until DESC")->fetchAll(PDO::FETCH_ASSOC);
$paidOrders344 = db()->query("SELECT o.uniq, o.amount_cents, o.paid_at, u.phone, COALESCE(u.is_test,0) AS is_test, u.sub_until, COALESCE(p.label, u.plan_label, 'Assinatura') AS label FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN plans p ON p.id=o.plan_id WHERE o.status='paid' AND COALESCE(u.is_owner,0)=0 ORDER BY o.paid_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
$testAccounts = db()->query("SELECT * FROM users WHERE COALESCE(is_test,0)=1 OR phone='85991886568' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
$revenue = (int)db()->query("SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND COALESCE(u.is_test,0)=0 AND u.phone<>'85991886568'")->fetchColumn();
$plans = db()->query("SELECT * FROM plans ORDER BY days")->fetchAll(PDO::FETCH_ASSOC);
$posts = db()->query("SELECT * FROM posts ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$logs = db()->query("SELECT * FROM pay_log ORDER BY id DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
$pending364 = db()->query("SELECT o.*, u.phone FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='pending' AND o.created_at > " . (time() - 7 * 86400) . " ORDER BY o.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
// Nº 369 (dono, 28/12): selo ASSINANTE/NÃO ASSINANTE da base de
// contatos (o estado real da conta: sub_until dentro da validade).
$convBadge330 = function (bool $isSub): string {
    return $isSub
        ? '<span class="a330-badge a330-badge-sub">ASSINANTE</span>'
        : '<span class="a330-badge a330-badge-no">NÃO ASSINANTE</span>';
};
// Nº 331: BASE DE CONTATOS permanente — todo WhatsApp cadastrado
// no site, pra sempre, mesmo com a assinatura vencida. Nº 369: com o
// fim do bate-papo, a base fica na aba Assinantes (cadastro NÃO se apaga).
$contacts331 = contacts_list();
$contactsSub331 = count(array_filter($contacts331, fn($c) => !empty($c['is_sub'])));
// ===== Nº 296 (dono, 26/12): ADMIN EM ABAS no design APROVADO =====
// Visão geral e Conteúdo IDÊNTICAS às imagens de referência
// (debora-design-admin-inicial.webp / debora-design-admin-conteudo.webp).
// Assinantes, Perfil e Configurações seguem a MESMA identidade (regra do
// dono): fundo rosa claro, cartões brancos arredondados, rosa #e3006a,
// círculos rosa claros com ícone, pílulas rosas. Números REAIS (sem a base
// de exibição pública de 192 — admin nunca usa public_subscribers_count).
$nowT = time();
$testFilter = "COALESCE(u.is_test,0)=0 AND u.phone<>'85991886568'";
$monthStart = (int)strtotime(date('Y-m-01 00:00:00', $nowT));
$todayStart = (int)strtotime('today', $nowT);
$yestStart = $todayStart - 86400;
$revMonth = (int)db()->query("SELECT (SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND o.paid_at>=$monthStart AND $testFilter) + (SELECT COALESCE(SUM(x.amount_cents),0) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND x.paid_at>=$monthStart AND $testFilter)")->fetchColumn();
// Nº 345 (dono, 27/12): VENDIDO HOJE — (a) as vendas pendentes recentes
// já foram reconciliadas NO TOPO desta página (nº 353: antes de qualquer
// soma ou listagem, pra receita total, do mês e de hoje nascerem iguais);
// (b) a soma do dia NÃO usa o $testFilter: a compra de TESTE do dono
// também conta (é venda confirmada do dia — nº 344 só a marcava na
// listagem, mas ela sumia deste total); só a conta do dono (is_owner)
// fica fora, como sempre; (c) o valor exibido é o LÍQUIDO do dono:
// soma bruta do dia menos os 5% da taxa do LivePix (net_after_livepix).
$todayFilter345 = "COALESCE(u.is_owner,0)=0";
$revTodayGross345 = (int)db()->query("SELECT (SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND o.paid_at>=$todayStart AND $todayFilter345) + (SELECT COALESCE(SUM(x.amount_cents),0) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND x.paid_at>=$todayStart AND $todayFilter345)")->fetchColumn();
$revToday = net_after_livepix_cents($revTodayGross345);
$revYest = (int)db()->query("SELECT (SELECT COALESCE(SUM(o.amount_cents),0) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND o.paid_at>=$yestStart AND o.paid_at<$todayStart AND $testFilter) + (SELECT COALESCE(SUM(x.amount_cents),0) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND x.paid_at>=$yestStart AND x.paid_at<$todayStart AND $testFilter)")->fetchColumn();
$salesCount = (int)db()->query("SELECT (SELECT COUNT(*) FROM orders o JOIN users u ON u.id=o.user_id WHERE o.status='paid' AND $testFilter) + (SELECT COUNT(*) FROM exclusive_purchases x JOIN users u ON u.id=x.user_id WHERE x.status='paid' AND $testFilter)")->fetchColumn();
// Nº 305: visitas e cliques no botão de comprar — REAIS, contados pelo site (site_stats).
$stats305 = site_stats_numbers();
// Nº 338: FUNIL de compra — cliques em comprar, idas ao checkout e pagamentos reais, hoje e no total.
$funnel338 = funnel_numbers();
$activeSubs = count(array_filter($subs, fn($s) => (int)$s['sub_until'] > $nowT));
$expiring5 = count(array_filter($subs, fn($s) => (int)$s['sub_until'] > $nowT && (int)$s['sub_until'] <= $nowT + 5 * 86400));
$lastSales = db()->query("SELECT phone, label, amount_cents, paid_at FROM (
    SELECT u.phone AS phone, COALESCE(pl.label, u.plan_label, 'Assinatura') AS label, o.amount_cents AS amount_cents, o.paid_at AS paid_at
      FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN plans pl ON pl.id=o.plan_id
     WHERE o.status='paid' AND $testFilter
    UNION ALL
    SELECT u.phone, 'Item exclusivo', x.amount_cents, x.paid_at
      FROM exclusive_purchases x JOIN users u ON u.id=x.user_id
     WHERE x.status='paid' AND $testFilter
  ) ORDER BY paid_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
$nPhotosA = count(array_filter($posts, fn($p) => $p['kind'] === 'photo'));
$nVideosA = count(array_filter($posts, fn($p) => $p['kind'] === 'video'));
$nExclA = count(array_filter($posts, fn($p) => (int)($p['exclusive'] ?? 0) === 1));
$editId = (int)($_GET['edit'] ?? 0);
$editPost = null;
if ($editId > 0) { foreach ($posts as $pp) if ((int)$pp['id'] === $editId) $editPost = $pp; }

// Ícones SVG (desenhos, sem emoji) no traço do template
$ic = function (string $paths, int $sz = 22): string {
    return '<svg viewBox="0 0 24 24" width="' . $sz . '" height="' . $sz . '" fill="none" stroke="#e3006a" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
};
$iHome = $ic('<path d="M3.5 10.8L12 3.8l8.5 7V20a1.5 1.5 0 0 1-1.5 1.5h-4.5v-6h-5v6H5A1.5 1.5 0 0 1 3.5 20z"/>', 21);
$iImg = $ic('<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="M4 18l5.2-5.2a1.8 1.8 0 0 1 2.6 0L17 18"/>', 21);
$iPeople = $ic('<circle cx="9" cy="8.5" r="3.2"/><path d="M3.5 19.5c.6-3 2.8-4.5 5.5-4.5s4.9 1.5 5.5 4.5"/><circle cx="17" cy="9.5" r="2.6"/><path d="M15.5 15.2c2.3.2 4.3 1.6 5 4.3"/>', 21);
$iPerson = $ic('<circle cx="12" cy="8" r="3.6"/><path d="M5 20c.8-3.6 3.6-5.4 7-5.4s6.2 1.8 7 5.4"/>', 21);
$iPage = $ic('<path d="M6 3.5h8L19 8.5V20a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 20V5A1.5 1.5 0 0 1 6 3.5z"/><path d="M13.5 3.5v5.5H19" stroke-width="1.6"/><path d="M8.5 13h7M8.5 16.5h7" stroke-width="1.6"/>', 21);
$iGift = $ic('<rect x="4" y="10" width="16" height="10" rx="1.6"/><rect x="3" y="6.8" width="18" height="3.6" rx="1.4"/><path d="M12 6.8v13.2M12 6.8c-2 0-4.4-.9-4.4-2.5 0-1.4 1.4-2.1 2.4-1.6 1.2.6 2 2.3 2 4.1zm0 0c2 0 4.4-.9 4.4-2.5 0-1.4-1.4-2.1-2.4-1.6-1.2.6-2 2.3-2 4.1z" stroke-width="1.5"/>', 21);
$iGear = $ic('<circle cx="12" cy="12" r="3.2"/><path d="M12 2.8l1.2 2.7 2.9-.7 1 2.8 2.9.8-.7 2.9 2.2 2-2.2 2 .7 2.9-2.9.8-1 2.8-2.9-.7L12 21.2l-1.2-2.7-2.9.7-1-2.8-2.9-.8.7-2.9-2.2-2 2.2-2L4 5.8l2.9-.8 1-2.8 2.9.7z" stroke-width="1.4"/>', 21);
$iBell = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#e3006a" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 16.5v-5a6 6 0 0 1 12 0v5l1.2 2.7a.6.6 0 0 1-.5.8H5.3a.6.6 0 0 1-.5-.8z"/><path d="M10 21a2.2 2.2 0 0 0 4 0"/></svg>';
$iMoney = $ic('<rect x="2.8" y="6" width="13" height="12" rx="2"/><circle cx="9.3" cy="12" r="2.6"/><path d="M18.5 9.5h1.2a1.5 1.5 0 0 1 1.5 1.5v6a1.5 1.5 0 0 1-1.5 1.5h-1.2"/><path d="M5.8 9.2h.01M12.8 14.8h.01" stroke-width="2.6"/>');
$iBag = $ic('<path d="M5 8h14l-1.2 12a1.8 1.8 0 0 1-1.8 1.6H8A1.8 1.8 0 0 1 6.2 20z"/><path d="M8.5 10.5V6.8a3.5 3.5 0 0 1 7 0v3.7"/>');
$iClock = $ic('<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>');
$iChart = $ic('<path d="M4 20V10M9.5 20V4.5M15 20v-8M20 20V7" stroke-width="2.4"/><path d="M3.5 6.5L9 3.8l4 2.4 5.5-3.4" stroke-width="1.7"/>', 26);
$iEye = $ic('<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>');
$iClick = $ic('<path d="M9 9.5V6a1.5 1.5 0 0 1 3 0V5a1.5 1.5 0 0 1 3 0v5.5l3.2 1.6c.8.4 1.2 1.3.9 2.2l-1.3 4A3 3 0 0 1 15 20.5H10a3 3 0 0 1-2.6-1.4L4.6 14a1.6 1.6 0 0 1 2.2-2.1L9 13z" stroke-width="1.6"/>');
$iReceipt = $ic('<path d="M6 3.5h12V20l-2-1.4L14 20l-2-1.4L10 20l-2-1.4L6 20z"/><path d="M9 8h6M9 11.5h6" stroke-width="1.7"/>', 20);
$iLockSm = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#5b4a52" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#5b4a52" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/></svg>';
$iPlaySm = '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path fill="#fff" d="M8.5 5.8v12.4c0 .8.9 1.3 1.6.9l10-6.2c.6-.4.6-1.4 0-1.8l-10-6.2c-.7-.4-1.6.1-1.6.9z"/></svg>';
$iLayers = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#5b4a52" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2.5" fill="#fff"/><path d="M4.5 15.5v-9A2.5 2.5 0 0 1 7 4h9"/></svg>';
$iTrash = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6.5h16M9.5 6V4.5A1.5 1.5 0 0 1 11 3h2a1.5 1.5 0 0 1 1.5 1.5V6M6.5 6.5l1 13A1.5 1.5 0 0 0 9 21h6a1.5 1.5 0 0 0 1.5-1.5l1-13"/></svg>';
$iUpload = $ic('<circle cx="12" cy="12" r="9" stroke-width="1.6"/><path d="M12 16V8.5M8.8 11.3L12 8l3.2 3.3M8 16.5h8" stroke-width="1.7"/>', 44);
$iChatIc = $ic('<path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5c-1.4 0-2.8-.3-4-.9L3 20l.9-5.5A8.5 8.5 0 1 1 21 11.5z"/>', 20);
$iSpark = $ic('<path d="M12 3.5l1.9 5.6 5.6 1.9-5.6 1.9L12 18.5l-1.9-5.6L4.5 11l5.6-1.9z"/>');
$iCheckSm = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 12.5l5 5L19.5 7"/></svg>';
$avatarF = trim(setting('avatar_file', ''));

head('Admin — Débora Lins', 'Painel do dono do site Débora Lins.');
echo '<main class="admin admin296">';
// Nº 321 (dono, 27/12): clicar no sino ABRE a caixinha de notificações.
// Nº 323 (dono, 27/12): o sino vira a CENTRAL DE AVISOS DO DONO de verdade
// — a lista vem da tabela DURÁVEL owner_notifications (lib.php), gravada
// na hora do evento: cadastro novo, assinatura paga confirmada e item
// exclusivo vendido, cada um com QUEM foi (celular, o identificador que
// o site guarda) e QUANDO. O selo mostra o número de NÃO LIDOS; abrir a
// caixinha marca como lido (action notif_seen, script no fim da página).
// É a MESMA tabela que o vigia da Central (nº 249) consome pelo canal
// protegido vigia-notificacoes.php pra avisar no chat e no WhatsApp.
// Os resumos de vencimento/hoje continuam embaixo, como contexto.
$notifs323 = owner_notifications_list(12);
$notifUnread323 = owner_notifications_unread();
$notifSeen323 = (int)setting('owner_notif_seen_id', '0');
echo '<header class="a296-head"><div class="a296-id"><div class="a296-mono" ' . ($avatarF ? 'style="background-image:url(' . e(site_url('uploads/' . $avatarF)) . ')"' : '') . '>' . ($avatarF ? '' : 'DL') . '</div>'
   . '<div><h1>Admin — Débora Lins</h1><p>Painel da criadora · <span id="liveStamp353">dados ao vivo</span></p></div></div>'
   . '<div class="a296-bellwrap"><button type="button" class="a296-bell" id="notifBtn" aria-label="Notificações" aria-haspopup="true" aria-expanded="false" aria-controls="notifPanel">' . $iBell . ($notifUnread323 > 0 ? '<span class="a296-dot a323-dot">' . $notifUnread323 . '</span>' : '') . '</button>'
   . '<div class="a296-notif" id="notifPanel" hidden role="menu" aria-label="Notificações"><p class="a296-notif-t">Notificações</p>';
if (!$notifs323) echo '<p class="a296-notif-i"><strong>Nenhum aviso ainda.</strong><span>Quando entrar um novo inscrito ou uma assinatura paga for confirmada, cai aqui na hora, com quem foi e quando.</span></p>';
foreach ($notifs323 as $n323) echo '<p class="a296-notif-i' . ((int)$n323['id'] > $notifSeen323 ? ' a323-new' : '') . '"><strong>' . e($n323['title']) . '</strong><span>' . e($n323['body']) . '</span></p>';
if ($expiring5 > 0) echo '<p class="a296-notif-i"><strong>' . $expiring5 . ($expiring5 === 1 ? ' assinante vence' : ' assinantes vencem') . ' em até 5 dias</strong><span>Confira na aba Assinantes.</span></p>';
echo '<p class="a296-notif-i"><strong>Hoje: <span data-live="visits_today">' . $stats305['visits_today'] . '</span> visitas · <span data-live="buy_today">' . $stats305['buy_today'] . '</span> cliques em comprar</strong><span>Vendido hoje: <span data-live="rev_today_net">' . money($revToday) . '</span> · Assinantes ativos: <span data-live="active_subs">' . $activeSubs . '</span></span></p>'
   . '<div class="a296-notif-opts"><button type="button" data-goto="geral">Visão geral</button><button type="button" data-goto="assinantes">Assinantes</button><button type="button" data-goto="conteudo">Conteúdo</button></div>'
   . '</div></div></header>';
if ($msg) echo '<p class="ok">' . e($msg) . '</p>';
if ($errMsg) echo '<p class="err">' . e($errMsg) . '</p>';
if (!livepix_configured()) echo '<p class="err">Pagamento (nº 325): a API do LivePix ainda não está ligada — faltam o Client ID e o Client Secret do app “Site Débora Lins”. Cole os dois em Configurações &gt; Configurações e pagamento (ficam só no servidor) ou no config.php do servidor. Sem isso o site NÃO vende (e nunca manda ninguém pra página genérica de valor livre).</p>';

echo '<nav class="a296-tabs" role="tablist" aria-label="Áreas do admin">'
   . '<button type="button" class="a296-tab on" data-atab="geral">' . $iHome . '<span>Visão geral</span></button>'
   . '<button type="button" class="a296-tab" data-atab="conteudo">' . $iImg . '<span>Conteúdo</span></button>'
   . '<button type="button" class="a296-tab" data-atab="assinantes">' . $iPeople . '<span>Assinantes</span></button>'
   . '<button type="button" class="a296-tab" data-atab="perfil">' . $iPerson . '<span>Perfil</span></button>'
   . '<button type="button" class="a296-tab" data-atab="paginas">' . $iPage . '<span>Páginas</span></button>'
   . '<button type="button" class="a296-tab" data-atab="config">' . $iGear . '<span>Configurações</span></button></nav>';

// Nº 348 (dono, 27/12): FUNIL DE COMPRAS aprovado — EXATAMENTE como o
// desenho files/design-mockups/debora-design-funil-compra.webp: cartão
// branco, título 'Funil de compras' + selo Análises, subtítulo curto,
// TRÊS quadradinhos rosa LADO A LADO com setinhas entre eles (1 mão
// tocando: Clicaram no botão; 2 recibo: Foram pro checkout; 3 dinheiro:
// Pagaram de verdade), cada um com Hoje e Total em números grandes, e
// embaixo DUAS linhas de leitura separadas. Números REAIS do site
// (funnel_numbers(), nº 338). Substitui o funil empilhado do nº 338,
// cujo texto saiu todo grudado.
$funnelSteps348 = [
    ['n' => '1', 'ico' => $iClick, 'label' => 'Clicaram no botão', 'today' => $funnel338['buy_today'], 'total' => $funnel338['buy_total'], 'kt' => 'funnel_buy_today', 'ktt' => 'funnel_buy_total'],
    ['n' => '2', 'ico' => $iReceipt, 'label' => 'Foram pro checkout', 'today' => $funnel338['checkout_today'], 'total' => $funnel338['checkout_total'], 'kt' => 'funnel_checkout_today', 'ktt' => 'funnel_checkout_total'],
    ['n' => '3', 'ico' => $iMoney, 'label' => 'Pagaram de verdade', 'today' => $funnel338['paid_today'], 'total' => $funnel338['paid_total'], 'kt' => 'funnel_paid_today', 'ktt' => 'funnel_paid_total'],
];
$funnelBoxes348 = [];
foreach ($funnelSteps348 as $fs348) {
    $funnelBoxes348[] = '<div class="a348-box"><span class="a348-n">' . $fs348['n'] . '</span><span class="a348-ico">' . $fs348['ico'] . '</span><strong class="a348-label">' . $fs348['label'] . '</strong><div class="a348-nums"><div><span>Hoje</span><strong data-live="' . $fs348['kt'] . '">' . $fs348['today'] . '</strong></div><div><span>Total</span><strong data-live="' . $fs348['ktt'] . '">' . $fs348['total'] . '</strong></div></div></div>';
}
$lostToday348 = max(0, (int)$funnel338['buy_today'] - (int)$funnel338['checkout_today']);
$lostTotal348 = max(0, (int)$funnel338['buy_total'] - (int)$funnel338['checkout_total']);
$pctToday348 = (int)$funnel338['buy_today'] > 0 ? round((int)$funnel338['checkout_today'] / (int)$funnel338['buy_today'] * 100) : null;
$pctTotal348 = (int)$funnel338['buy_total'] > 0 ? round((int)$funnel338['checkout_total'] / (int)$funnel338['buy_total'] * 100) : null;
$read1_348 = '<p class="a348-read">' . $lostTotal348 . ($lostTotal348 === 1 ? ' pessoa clicou' : ' pessoas clicaram') . ' e não foram pro checkout no total. Hoje: ' . $lostToday348 . '.</p>';
$read2_348 = ($pctTotal348 !== null || $pctToday348 !== null)
    ? '<p class="a348-read">De quem clicou, ' . ($pctTotal348 !== null ? $pctTotal348 . '% chegaram no checkout no total' : '') . ($pctTotal348 !== null && $pctToday348 !== null ? ' e ' : '') . ($pctToday348 !== null ? $pctToday348 . '% hoje' : '') . '.</p>'
    : '<p class="a348-read">De quem clicou, ninguém chegou no checkout ainda.</p>';
// Nº 377 (dono, 28/12): ENGAJAMENTO COMPLETO na Visão geral — entradas,
// visualizações de página, impressões e cliques em CADA botão, hoje e
// total, ao vivo (data-live eng_* vem de engagement_numbers() no
// snapshot do nº 353). Antes o admin só via a visita única/dia e o
// clique em comprar: o portão de idade não contava, quem voltava no
// mesmo dia não contava de novo e WhatsApp/Presentinho/navegação não
// contavam — era a subcontagem que o dono desconfiava.
$eng377 = engagement_numbers();
$engRows377 = [
    ['Entradas (visitas novas)', 'eng_entry_all'],
    ['Visualizações de página', 'eng_view_all'],
    ['Impressões de publicações', 'eng_imp_all'],
    ['Cliques em Assinar', 'eng_click_assinar'],
    ['Cliques no WhatsApp', 'eng_click_whatsapp'],
    ['Cliques em comprar', 'eng_click_buy'],
    ['Cliques no Presentinho (Vem ver tudo)', 'eng_click_presentinho'],
    ['Cliques em revelar foto (Presentinho)', 'eng_click_revelar'],
    ['Cliques em "Sim, tenho 18 anos"', 'eng_click_idade_sim'],
    ['Cliques em Entrar/conta', 'eng_click_entrar'],
    ['Navegação: Postagens', 'eng_click_nav_postagens'],
    ['Navegação: Mídias', 'eng_click_nav_midias'],
    ['Navegação: Exclusivo', 'eng_click_nav_exclusivo'],
    ['Todos os cliques somados', 'eng_click_all'],
];
$engHtml377 = '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iEye . '</span><h2>Engajamento completo</h2><span class="a296-pill a296-pill-r">Análises</span></div>'
    . '<p class="a348-intro">Tudo que acontece no site, contado na hora: cada entrada, cada página aberta, cada publicação exibida e cada clique. Conta quem entra pelo Messenger, pelo link direto e pela página Presentinho.</p>'
    . '<div class="a348-nums" style="display:block">';
foreach ($engRows377 as $er377) {
    $engHtml377 .= '<div style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid #f6dbe7"><span>' . $er377[0] . '</span><span>Hoje <strong data-live="' . $er377[1] . '_today">' . (int)($eng377[$er377[1] . '_today'] ?? 0) . '</strong> · Total <strong data-live="' . $er377[1] . '_total">' . (int)($eng377[$er377[1] . '_total'] ?? 0) . '</strong></span></div>';
}
$engHtml377 .= '</div>';
if (!empty($eng377['eng_pages'])) {
    $pageNames377 = ['perfil' => 'Perfil/Postagens', 'idade' => 'Portão de idade', 'presentinho' => 'Presentinho', 'assinar' => 'Assinar (checkout)', 'midias' => 'Mídias', 'exclusivo' => 'Exclusivo', 'entrar' => 'Entrar', 'confirmar' => 'Confirmar pagamento', 'conta' => 'Conta', 'institucional' => 'Páginas do rodapé'];
    $engHtml377 .= '<h3 class="a296-sub">Visualizações por página</h3>';
    foreach ($eng377['eng_pages'] as $pg377 => $pv377) {
        $engHtml377 .= '<div style="display:flex;justify-content:space-between;gap:10px;padding:6px 0;border-bottom:1px solid #f6dbe7"><span>' . ($pageNames377[$pg377] ?? $pg377) . '</span><span>Hoje <strong>' . (int)$pv377['today'] . '</strong> · Total <strong>' . (int)$pv377['total'] . '</strong></span></div>';
    }
}
$engHtml377 .= '<p class="hint">A contagem completa começou no pedido nº 377 (28/12): os números de engajamento valem daqui pra frente, sem inventar o passado. A "visita" antiga (1 por pessoa por dia) continua nos cartões acima.</p></div>';
$funnelHtml338 = '<div class="a296-card a348-card"><div class="a296-cardhead"><span class="a296-hico">' . $iChart . '</span><h2>Funil de compras</h2><span class="a296-pill a296-pill-r">Análises</span></div>'
    . '<p class="a348-intro">O caminho de quem compra, pra você ver onde as pessoas desistem.</p>'
    . '<div class="a348-row">' . implode('<span class="a348-arrow" aria-hidden="true">&rarr;</span>', $funnelBoxes348) . '</div>'
    . '<div class="a348-reads" id="funnelReads353">' . $read1_348 . $read2_348 . '</div></div>';

// ---------- ABA VISÃO GERAL (idêntica à imagem) ----------
echo '<section data-panel="geral"><div class="a296-stats">'
   . '<div class="a296-stat"><span class="a296-ico">' . $iMoney . '</span><span class="a296-lab">Receita confirmada</span><strong class="a296-num" data-live="rev_month">' . money($revMonth) . '</strong><span class="a296-pill">Este mês</span></div>'
   . '<div class="a296-stat"><span class="a296-ico">' . $iBag . '</span><span class="a296-lab">Vendas</span><strong class="a296-num" data-live="sales_count">' . $salesCount . '</strong><span class="a296-pill">Total</span></div>'
   . '<div class="a296-stat"><span class="a296-ico">' . $iPeople . '</span><span class="a296-lab">Assinantes ativos</span><strong class="a296-num" data-live="active_subs">' . $activeSubs . '</strong><span class="a296-pill">Agora</span></div>'
   . '<div class="a296-stat"><span class="a296-ico">' . $iClock . '</span><span class="a296-lab">Vence em até 5 dias</span><strong class="a296-num" data-live="expiring5">' . $expiring5 . '</strong><span class="a296-pill">A vencer</span></div>'
   . '<div class="a296-stat"><span class="a296-ico">' . $iEye . '</span><span class="a296-lab">Visitas hoje</span><strong class="a296-num" data-live="visits_today">' . $stats305['visits_today'] . '</strong><span class="a296-pill">Total: <span data-live="visits_total">' . $stats305['visits_total'] . '</span></span></div>'
   . '<div class="a296-stat"><span class="a296-ico">' . $iClick . '</span><span class="a296-lab">Cliques em comprar hoje</span><strong class="a296-num" data-live="buy_today">' . $stats305['buy_today'] . '</strong><span class="a296-pill">Total: <span data-live="buy_total">' . $stats305['buy_total'] . '</span></span></div>'
   . '</div>'
   . '<div class="a296-card a296-today"><span class="a296-ico a296-ico-big">' . $iChart . '</span><div><span class="a296-lab">Vendido hoje (líquido)</span><strong class="a296-num a296-num-big" data-live="rev_today_net">' . money($revToday) . '</strong><span class="a296-pill a296-pill-l">Já sem os 5% do LivePix &middot; Ontem: <span data-live="rev_yest">' . money($revYest) . '</span></span></div></div>'
   . $funnelHtml338
   . $engHtml377
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iReceipt . '</span><h2>Últimas vendas</h2><button type="button" class="a296-link" data-goto="assinantes">Ver todas &rsaquo;</button></div>';
echo '<div id="lastSales353">';
if (!$lastSales) {
    echo '<div class="a296-empty"><span class="a296-empty-ico">' . $ic('<path d="M6 3.5h12V20l-2-1.4L14 20l-2-1.4L10 20l-2-1.4L6 20z"/><path d="M9 8h6M9 11.5h6M9 15h3" stroke-width="1.6"/>', 40) . '</span><p class="a296-empty-t">Nenhuma venda ainda.</p><p class="a296-empty-s">Quando alguém assinar, aparece aqui:<br>nome, plano e valor.</p></div>';
} else {
    foreach ($lastSales as $ls) echo '<p class="a296-row"><strong>' . e($ls['phone']) . '</strong><span>' . e($ls['label']) . '</span><strong>' . money((int)$ls['amount_cents']) . '</strong><small>' . date('d/m H:i', (int)$ls['paid_at']) . '</small></p>';
}
echo '</div>';
echo '</div>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iImg . '</span><h2>Resumo do conteúdo</h2><button type="button" class="a296-link" data-goto="conteudo">Gerenciar &rsaquo;</button></div>'
   . '<div class="a296-summary"><div><span class="a296-ico">' . $iImg . '</span><strong>' . $nPhotosA . '</strong><span>Fotos</span></div>'
   . '<div><span class="a296-ico">' . $ic('<rect x="3.5" y="5" width="17" height="14" rx="3"/><path d="M10.2 9.3v5.4l4.8-2.7z" fill="#e3006a" stroke="none"/>') . '</span><strong>' . $nVideosA . '</strong><span>Vídeos</span></div>'
   . '<div><span class="a296-ico">' . $iSpark . '</span><strong>' . $nExclA . '</strong><span>no Exclusivo</span></div></div></div></section>';

// ---------- ABA CONTEÚDO (idêntica à imagem) ----------
echo '<section data-panel="conteudo"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iImg . '</span><h2>Conteúdo</h2><span class="a296-pill a296-pill-r">' . count($posts) . ' publicações</span></div>'
   . '<form method="post" class="a296-formats"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="formats">'
   . '<span>Mostrar no site:</span>'
   . '<label class="a296-chk"><input type="checkbox" name="fmt_video" value="1" ' . (format_enabled('video') ? 'checked' : '') . '><span class="a296-box">' . $iCheckSm . '</span> Vídeo</label>'
   . '<label class="a296-chk"><input type="checkbox" name="fmt_photo" value="1" ' . (format_enabled('photo') ? 'checked' : '') . '><span class="a296-box">' . $iCheckSm . '</span> Imagem</label>'
   . '<button class="a296-mini">Salvar</button></form>'
   . '<p class="hint">Desmarcar esconde o formato do site na hora — nada é apagado.</p>'
   . '<h3 class="a296-sub">Nova publicação</h3>'
   . '<div class="a296-ptypes" role="group" aria-label="Tipo de publicação">'
   . '<button type="button" class="a296-ptype on" data-ptype="foto">' . $iImg . ' Foto única</button>'
   . '<button type="button" class="a296-ptype" data-ptype="carrossel">' . $ic('<rect x="8" y="8" width="12" height="12" rx="2.5"/><path d="M4.5 15.5v-9A2.5 2.5 0 0 1 7 4h9"/>', 18) . ' Carrossel</button>'
   . '<button type="button" class="a296-ptype" data-ptype="video">' . $ic('<circle cx="12" cy="12" r="8.5"/><path d="M10.2 9.3v5.4l4.8-2.7z" fill="#e3006a" stroke="none"/>', 18) . ' Vídeo</button></div>'
   . '<form method="post" enctype="multipart/form-data" id="npForm"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" id="npAction" value="post"><input type="hidden" name="kind" id="npKind" value="photo">'
   . '<div id="npSingle"><label>Arquivo<input type="file" name="file" id="npFile" accept="image/*"></label></div>'
   . '<div id="npMulti" hidden><label>Fotos do carrossel (na ordem)<input type="file" name="files[]" id="npFiles" accept="image/*" multiple></label></div>'
   . '<label>Legenda<input type="text" name="caption" maxlength="300"></label>'
   . '<label class="chk"><input type="checkbox" name="locked" value="1" checked> Bloqueado (só assinantes veem)</label>'
   . '<label class="chk"><input type="checkbox" name="exclusive" value="1"> Exclusivo (pago à parte, por item — nem assinante vê sem comprar)</label>'
   . '<label>Preço do item exclusivo (R$)<input type="text" name="ex_price" placeholder="preço do item"></label>'
   . '<button class="a296-bigbtn">+ Nova publicação</button></form></div>';

if ($editPost) {
    $exF = json_decode((string)($editPost['extra_files'] ?? ''), true);
    $exN = is_array($exF) ? count($exF) : 0;
    echo '<div class="a296-card" id="editar"><div class="a296-cardhead"><span class="a296-hico">' . $iImg . '</span><h2>Editar publicação #' . (int)$editPost['id'] . '</h2><a class="a296-link" href="' . e(site_url('admin/?tab=conteudo')) . '">Cancelar</a></div>'
       . '<p class="hint">' . ($editPost['kind'] === 'video' ? 'Vídeo' : 'Foto') . ($exN ? ' · carrossel com ' . ($exN + 1) . ' fotos' : '') . ' · publicada em ' . date('d/m/Y', (int)$editPost['created_at']) . '</p>'
       . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="editpost"><input type="hidden" name="id" value="' . (int)$editPost['id'] . '">'
       . '<label>Legenda<input type="text" name="caption" maxlength="300" value="' . e($editPost['caption']) . '"></label>'
       . '<label class="chk"><input type="checkbox" name="locked" value="1" ' . ((int)$editPost['locked'] ? 'checked' : '') . '> Bloqueado (só assinantes veem)</label>'
       . '<label class="chk"><input type="checkbox" name="exclusive" value="1" ' . ((int)($editPost['exclusive'] ?? 0) ? 'checked' : '') . '> Exclusivo (pago à parte, por item)</label>'
       . '<label>Preço do item exclusivo (R$)<input type="text" name="ex_price" value="' . number_format(((int)($editPost['price_cents'] ?? 0)) / 100, 2, ',', '.') . '"></label>'
       . '<button class="a296-bigbtn">Salvar alterações</button></form></div>';
}

echo '<div class="a296-card"><div class="a296-cardhead"><h2>Grade de conteúdo</h2><button type="button" class="a296-link" id="gradeToggle">Ver tudo &rsaquo;</button></div><div class="a296-grid">';
foreach ($posts as $i2 => $p) {
    $exF = json_decode((string)($p['extra_files'] ?? ''), true);
    $exN = is_array($exF) ? count($exF) : 0;
    $isCar = $exN > 0;
    echo '<div class="a296-item"' . ($i2 >= 6 ? ' data-extra="1" hidden' : '') . '><div class="a296-thumb">'
       . '<img src="' . e(site_url('media.php?id=' . (int)$p['id'] . ($p['kind'] === 'video' ? '&thumb=1' : ''))) . '" alt="' . e($p['caption'] ?: 'Publicação') . '" width="200" height="200" loading="lazy">';
    if ((int)($p['exclusive'] ?? 0) === 1) echo '<span class="a296-badge a296-badge-ex">&#9733; Exclusivo ' . money((int)($p['price_cents'] ?? 0)) . '</span>';
    elseif ($p['kind'] === 'video') echo '<span class="a296-badge a296-badge-play">' . $iPlaySm . '</span>';
    elseif ($isCar) echo '<span class="a296-badge a296-badge-w">' . $iLayers . '</span><span class="a296-count">1/' . ($exN + 1) . '</span>';
    elseif ((int)$p['locked']) echo '<span class="a296-badge a296-badge-w">' . $iLockSm . '</span>';
    echo '</div><div class="a296-item-btns"><a class="a296-edit" href="' . e(site_url('admin/?tab=conteudo&edit=' . (int)$p['id'])) . '">Editar</a>'
       . '<form method="post" class="a296-del" onsubmit="return confirm(\'Apagar esta publicação?\')"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="delpost"><input type="hidden" name="id" value="' . (int)$p['id'] . '"><button type="submit">' . $iTrash . ' Apagar</button></form></div></div>';
}
if (!$posts) echo '<p>Nenhuma publicação ainda.</p>';
echo '</div><p class="a296-note">&#9432;&nbsp; Toque em Editar para alterar ou Apagar para remover.</p></div>';

echo '</section>';

// ---------- ABA ASSINANTES (mesma identidade) ----------
echo '<section data-panel="assinantes"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPeople . '</span><h2>Assinaturas concluídas (pagamento confirmado)</h2><span class="a296-pill a296-pill-r">' . count($paidOrders344) . '</span></div>'
   . '<p class="hint">Toda assinatura com pagamento confirmado aparece aqui (nº 344), dizendo <strong>quem é o assinante</strong> (WhatsApp), o plano e a validade — inclusive a assinatura de <strong>teste do dono</strong>, marcada como TESTE. Receita e estatísticas continuam sem contar o teste.</p>';
if (!$paidOrders344) echo '<p>Nenhuma assinatura paga registrada ainda — nem de cliente, nem de teste. Se um Pix foi pago e não está aqui, ele não virou pedido pago no site: confira o Registro de pagamentos abaixo (webhook/reconciliação nº 344).</p>';
foreach ($paidOrders344 as $po344) echo '<p class="a296-row"><strong>' . e($po344['phone']) . '</strong>' . (((int)$po344['is_test'] === 1 || (string)$po344['phone'] === '85991886568') ? '<span class="a296-pill">TESTE</span>' : '') . '<span>' . e($po344['label']) . ' · ' . money((int)$po344['amount_cents']) . '</span><span>pago em ' . ((int)$po344['paid_at'] ? date('d/m/Y H:i', (int)$po344['paid_at']) : '—') . '</span><span>válido até ' . ((int)$po344['sub_until'] ? date('d/m/Y', (int)$po344['sub_until']) : '—') . '</span>' . ((int)$po344['sub_until'] > $nowT ? '<span class="a296-pill">Ativo</span>' : '<span class="a296-pill a296-pill-off">Vencido</span>') . '</p>';
echo '</div><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPeople . '</span><h2>Assinantes</h2><span class="a296-pill a296-pill-r">' . $activeSubs . ' ativos</span></div>';
if (!$subs) echo '<p>Nenhum assinante ainda.</p>';
foreach ($subs as $s) echo '<p class="a296-row"><strong>' . e($s['phone']) . '</strong>' . (((int)($s['is_test'] ?? 0) === 1 || (string)$s['phone'] === '85991886568') ? '<span class="a296-pill">TESTE</span>' : '') . '<span>' . e($s['plan_label']) . '</span><span>até ' . ((int)$s['sub_until'] ? date('d/m/Y', (int)$s['sub_until']) : '—') . '</span>' . ((int)$s['sub_until'] > $nowT ? '<span class="a296-pill">Ativo</span>' : '<span class="a296-pill a296-pill-off">Vencido</span>') . '</p>';
echo '</div><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPerson . '</span><h2>Conta do dono/teste</h2></div>';
if (!$testAccounts) echo '<p>Conta do dono/teste (celular 85991886568) ainda não cadastrada — ao ser criada com esse celular, ela é marcada automaticamente.</p>';
foreach ($testAccounts as $t) echo '<p>' . e($t['phone']) . ' — <strong>conta do dono/teste</strong> — acesso grátis permanente, sem vencimento — <em>não entra na receita nem nas estatísticas de vendas; se fizer assinatura pelo fluxo real (nº 344), ela APARECE na lista de assinaturas concluídas acima, marcada como TESTE, com plano e validade</em></p>';
echo '</div>';
$reminders = db()->query("SELECT r.*, u.phone FROM reminders r JOIN users u ON u.id=r.user_id ORDER BY r.id DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
echo '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iClock . '</span><h2>Lembretes de vencimento (WhatsApp)</h2></div>';
if (!$reminders) echo '<p>Nenhum lembrete gerado ainda.</p>';
foreach ($reminders as $r) echo '<p class="a296-row"><strong>' . e($r['phone']) . '</strong><span>' . ($r['kind'] === 'd3' ? '3 dias antes' : 'dia do vencimento') . '</span><span>vence ' . date('d/m/Y', (int)$r['sub_until']) . '</span><strong>' . e($r['status']) . '</strong></p>';
echo '</div><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPeople . '</span><h2>Base de contatos (WhatsApp)</h2><span class="a296-pill a296-pill-r">' . count($contacts331) . (count($contacts331) === 1 ? ' contato' : ' contatos') . '</span></div>'
   . '<p class="hint">Todo WhatsApp cadastrado no site fica guardado <strong>pra sempre</strong> nesta base, mesmo se a assinatura vencer (o contato fica, só o selo muda pra NÃO ASSINANTE): <strong>' . count($contacts331) . ' contatos</strong> · ' . $contactsSub331 . ' assinantes · ' . (count($contacts331) - $contactsSub331) . ' não assinantes. Nº 369: com o fim do bate-papo do site, a base de contatos ficou nesta aba — cadastro de cliente NÃO foi apagado.</p>';
if (!$contacts331) echo '<p>Nenhum contato ainda — o primeiro cadastro do site já entra aqui sozinho.</p>';
foreach ($contacts331 as $ct331) {
    $subTxt331 = !empty($ct331['is_sub'])
        ? ' · assinatura ativa até ' . date('d/m/Y', (int)$ct331['sub_until'])
        : ((int)($ct331['sub_until'] ?? 0) > 0 ? ' · assinatura vencida em ' . date('d/m/Y', (int)$ct331['sub_until']) : ' · ainda não assinou');
    echo '<p class="a296-row"><strong>' . e($ct331['phone']) . '</strong> ' . $convBadge330(!empty($ct331['is_sub'])) . '<span>' . e($ct331['origin_label']) . $subTxt331 . ' · na base desde ' . date('d/m/Y', (int)$ct331['first_at']) . '</span></p>';
}
echo '</div></section>';

// ---------- ABA PÁGINAS (nº 357, ajustada pelo nº 366): páginas de funil ----------
// Área própria pra gerenciar as páginas de funil. A primeira é a
// Página Presentinho, com o link final pra ele mandar no Messenger.
// Nº 366 (dono, 28/12, substitui a fonte do nº 358): as fotos NÃO são
// escolhidas aqui — são SEMPRE as duas últimas imagens publicadas NO
// PRÓPRIO SITE (Postagens deste admin), atualizadas sozinhas pelo
// site. Aqui ele só ACOMPANHA o par atual (miniaturas + de quando
// são) e pode forçar a atualização na hora.
$giftPair366 = gift_site_sync();
$giftCount = 0; foreach ($giftPair366 as $gp366) if (($gp366['file'] ?? '') !== '') $giftCount++;
$giftSiteStatus = setting('presentinho_site_status', '');
$giftSiteLast = (int)setting('presentinho_site_last_sync', '0');
$giftSlot = function (string $title, array $slot) {
    $file = (string)($slot['file'] ?? ''); $ts = (int)($slot['date'] ?? 0); $isSite = !empty($slot['site']);
    $html = '<div class="a318-slot"><h3 class="a318-slot-t">' . $title . '</h3>';
    if ($file !== '') {
        $html .= '<p class="a318-thumb"><img class="admin-preview-img a318-img" src="' . e(site_url('uploads/' . $file) . ($ts > 0 ? '?v=' . $ts : '')) . '" alt="' . e($title) . ' atual" width="220" height="220" loading="lazy"></p>'
              . '<p class="hint a318-cur">' . ($isSite ? 'Veio das Postagens do próprio site' : 'Reserva local (some assim que o site tiver 2 fotos publicadas)') . ($ts > 0 ? ' — postada em <strong>' . date('d/m/Y \à\s H:i', $ts) . '</strong>' : '') . '. É ESSA foto que o Presentinho mostra (borrada até o toque).</p>';
    } else {
        $html .= '<p class="a318-empty">Nenhuma foto neste lugar ainda.</p><p class="hint">Assim que tiver fotos publicadas nas Postagens do site, ela aparece aqui sozinha.</p>';
    }
    return $html . '</div>';
};
$giftUrl = divulgacao_link('presentinho');
$messengerUrl439 = divulgacao_link('messenger');
$siteDivulgacaoUrl = divulgacao_link('');
echo '<section data-panel="paginas"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPage . '</span><h2>Páginas de funil</h2><span class="a296-pill a296-pill-r">2 páginas</span></div>'
   . '<p class="hint">Páginas soltas do site, feitas pra receber quem chega de fora (Messenger, comentários) e levar pro perfil. Pegue o link de cada uma aqui.</p>'
   . '<p class="hint"><strong>Link de divulgação do site (nº 360):</strong> é sempre o endereço <strong>direto</strong> do site, <strong>sem encurtador</strong> (nada de l1nq — ele escondia o destino da pessoa):</p>'
   . '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:4px 0 10px"><code id="siteLink360" style="font-size:15px;word-break:break-all;background:#fff0f6;border:1px solid #f8bbd0;border-radius:10px;padding:9px 12px">' . e($siteDivulgacaoUrl) . '</code>'
   . '<button type="button" class="a296-mini" id="siteCopy360">Copiar link</button>'
   . '<a class="a296-mini" style="text-decoration:none" href="' . e($siteDivulgacaoUrl) . '" target="_blank" rel="noopener">Abrir site &rsaquo;</a></p>'
   . '<script>(function(){var b=document.getElementById("siteCopy360"),c=document.getElementById("siteLink360");if(!b||!c)return;b.addEventListener("click",function(){var t=c.textContent.trim();function done(){b.textContent="Link copiado!";setTimeout(function(){b.textContent="Copiar link"},2000);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){done();});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy")}catch(e){}ta.remove();done();}});})();</script></div>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iGift . '</span><h2>Página Presentinho</h2><span class="a296-pill">' . $giftCount . ' de 2 fotos</span></div>'
   . '<p class="hint">A página abre com “Seu presentinho foi entregue” e as duas fotos borradas. A pessoa toca numa foto pra revelar, tem <strong>30 segundos</strong> pra olhar e as fotos borram e trancam de novo. Embaixo, o botão <strong>“Vem ver tudo agora”</strong> leva pro perfil dela, onde ela assina e paga pelo fluxo normal.</p>'
   . '<p class="hint"><strong>De onde vêm as fotos (regra nova, nº 366):</strong> as duas fotos são <strong>sempre as duas últimas imagens publicadas NO PRÓPRIO SITE</strong> — o conteúdo das suas <strong>Postagens</strong> aqui do admin, da mais recente pra trás. Postou foto nova no site, o par atualiza junto, sozinho — você não escolhe nem envia foto aqui, e o Facebook não é mais a fonte. Abaixo está o <strong>par atual</strong>, só pra você acompanhar.</p>'
   . '<p class="hint"><strong>Link pra mandar no Messenger:</strong> endereço <strong>direto</strong> desta página no domínio do site, <strong>sem encurtador</strong> (nº 360):</p>'
   . '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:4px 0 10px"><code id="giftLink357" style="font-size:15px;word-break:break-all;background:#fff0f6;border:1px solid #f8bbd0;border-radius:10px;padding:9px 12px">' . e($giftUrl) . '</code>'
   . '<button type="button" class="a296-mini" id="giftCopy357">Copiar link</button>'
   . '<a class="a296-mini" style="text-decoration:none" href="' . e($giftUrl) . '" target="_blank" rel="noopener">Abrir página &rsaquo;</a></p>'
   . '<div class="a318-grid">'
   . $giftSlot('Foto 1 — a mais recente do site', $giftPair366[0] ?? ['file' => '', 'date' => 0, 'site' => false])
   . $giftSlot('Foto 2 — a segunda mais recente do site', $giftPair366[1] ?? ['file' => '', 'date' => 0, 'site' => false])
   . '</div>';
if ($giftSiteStatus === 'ok') {
    echo '<p class="hint">Atualização <strong>funcionando</strong>' . ($giftSiteLast > 0 ? ' — última atualização em ' . date('d/m/Y \à\s H:i', $giftSiteLast) : '') . '. Postou foto nova nas Postagens do site, o par troca sozinho (na abertura da página e na conferência horária do site).</p>';
} elseif ($giftSiteStatus === 'poucas_fotos') {
    echo '<p class="err">O site ainda não tem 2 fotos publicadas nas Postagens — o Presentinho precisa de duas. Publique pelo menos 2 fotos no site e atualize de novo.</p>';
} elseif ($giftSiteStatus === 'sem_fotos') {
    echo '<p class="err">Nenhuma foto publicada nas Postagens do site ainda. Publique fotos no site pra o Presentinho montar o par.</p>';
}
echo '<form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="funnel_site_sync"><button class="a296-bigbtn">Atualizar agora com as fotos do site</button></form>'
   . '</div>'
   . '<script>(function(){var b=document.getElementById("giftCopy357"),c=document.getElementById("giftLink357");if(!b||!c)return;b.addEventListener("click",function(){var t=c.textContent.trim();function done(){b.textContent="Link copiado!";setTimeout(function(){b.textContent="Copiar link"},2000);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){done();});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy")}catch(e){}ta.remove();done();}});})();</script>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPage . '</span><h2>Link do Messenger</h2></div>'
   . '<p class="hint">Link <strong>exclusivo pro Messenger</strong> (nº 439): quem abre cai direto no <strong>perfil</strong> dela, e a visita conta como visita ao perfil. A diferença é só a <strong>prévia</strong>: quando o link é colado no Messenger ou em outra rede, a foto que aparece é a foto própria deste link — não a prévia do perfil nem a do Presentinho, que continuam como estavam.</p>'
   . '<p class="hint"><strong>Link pra mandar no Messenger:</strong> endereço <strong>direto</strong> desta página no domínio do site, <strong>sem encurtador</strong> (nº 360):</p>'
   . '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:4px 0 10px"><code id="messengerLink439" style="font-size:15px;word-break:break-all;background:#fff0f6;border:1px solid #f8bbd0;border-radius:10px;padding:9px 12px">' . e($messengerUrl439) . '</code>'
   . '<button type="button" class="a296-mini" id="messengerCopy439">Copiar link</button>'
   . '<a class="a296-mini" style="text-decoration:none" href="' . e($messengerUrl439) . '" target="_blank" rel="noopener">Abrir página &rsaquo;</a></p></div>'
   . '<script>(function(){var b=document.getElementById("messengerCopy439"),c=document.getElementById("messengerLink439");if(!b||!c)return;b.addEventListener("click",function(){var t=c.textContent.trim();function done(){b.textContent="Link copiado!";setTimeout(function(){b.textContent="Copiar link"},2000);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){done();});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy")}catch(e){}ta.remove();done();}});})();</script>'
   . '</section>';

// ---------- ABA PERFIL (mesma identidade) ----------
$coverF = trim(setting('cover_file', ''));
echo '<section data-panel="perfil"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPerson . '</span><h2>Perfil (capa, foto e bio)</h2></div>'
   . '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="profile">'
   . '<label>Bio<textarea name="bio" maxlength="500">' . e(setting('bio', '')) . '</textarea></label>'
   . '<label>Capa (foto não explícita)<input type="file" name="cover" accept="image/*"></label>' . ($coverF ? '<p class="hint">Capa atual: ' . e($coverF) . '</p>' : '')
   . '<label>Foto de perfil (não explícita)<input type="file" name="avatar" accept="image/*"></label>' . ($avatarF ? '<p class="hint">Foto atual: ' . e($avatarF) . '</p>' : '')
   . '<button class="a296-bigbtn">Salvar perfil</button></form></div></section>';

// ---------- ABA CONFIGURAÇÕES (mesma identidade) ----------
echo '<section data-panel="config"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iBag . '</span><h2>Pacotes de assinatura</h2></div>';
foreach ($plans as $pl) echo '<form method="post" class="plan-edit"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="plan"><input type="hidden" name="id" value="' . (int)$pl['id'] . '">'
   . '<input name="label" value="' . e($pl['label']) . '"><input name="days" type="number" value="' . (int)$pl['days'] . '" title="dias"><input name="price" value="' . number_format($pl['price_cents'] / 100, 2, ',', '.') . '" title="preço R$">'
   . '<label class="chk"><input type="checkbox" name="active" value="1" ' . ($pl['active'] ? 'checked' : '') . '> ativo</label><button>Salvar</button></form>';
echo '<form method="post" class="plan-edit"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="plan">'
   . '<input name="label" placeholder="Novo pacote"><input name="days" type="number" placeholder="dias"><input name="price" placeholder="preço R$"><button>Criar pacote</button></form></div>';

if (trim(setting('reminder_key', '')) === '') set_setting('reminder_key', bin2hex(random_bytes(16)));
echo '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iGear . '</span><h2>Configurações e pagamento</h2></div><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="settings">'
   . '<p class="hint"><strong>Pagamento (nº 319/320/325/326): cobrança pela API do LivePix, valor travado no preço do admin. REGRA PERMANENTE (nº 326): mudou o preço aqui, cobrança, botão de assinar, página de vendas, checkout, termos/FAQ e os textos do site acompanham sozinhos — nenhum preço fica fixo no código; o mesmo vale pros preços dos itens do Exclusivo.</strong> ' . (livepix_configured() ? 'API ligada: cada compra cria a cobrança com o valor ATUAL do plano salvo aqui no admin (ou do preço do item do Exclusivo) amarrada ao pedido da pessoa, e ela paga nessa cobrança, sem poder mudar o valor. Mudou o preço aqui, as próximas cobranças já saem com o valor novo.' : 'API NÃO ligada: cole abaixo o Client ID e o Client Secret do app “Site Débora Lins” do LivePix — eles ficam guardados SÓ no servidor deste site, nunca no GitHub nem no chat.') . '</p>'
   . '<h3>Chaves do app do LivePix (Site Débora Lins)</h3>'
   . '<p class="hint">' . (livepix_configured() ? 'Status (nº 327): chaves SALVAS no servidor — Client ID ' . e(livepix_mask(livepix_client_id())) . ' · Client Secret ' . e(livepix_mask(livepix_client_secret())) . '. Mascarado de propósito: depois de salva, a chave inteira nunca aparece em tela nenhuma. Pra trocar, cole a chave nova no campo e salve; deixar o campo vazio mantém a que está salva.' : 'Status (nº 327): chaves AINDA NÃO salvas — sem elas o site NÃO vende. Cole o Client ID e o Client Secret do app “Site Débora Lins” nos campos abaixo e clique em Salvar configurações.') . '</p>'
   . '<label>Client ID<input type="password" name="livepix_client_id" value="" autocomplete="off" placeholder="' . (livepix_client_id() !== '' ? 'Já salvo (' . e(livepix_mask(livepix_client_id())) . ') — deixe vazio pra manter' : 'Client ID do app no LivePix') . '"></label>'
   . '<label>Client Secret<input type="password" name="livepix_client_secret" value="" autocomplete="new-password" placeholder="' . (livepix_client_secret() !== '' ? 'Já salvo (' . e(livepix_mask(livepix_client_secret())) . ') — deixe vazio pra manter' : 'Client Secret do app no LivePix') . '"></label>'
   . '<label>Segredo do webhook (se você criou um no LivePix)<input type="password" name="livepix_webhook_secret" value="" autocomplete="new-password" placeholder="' . ((trim((string)(cfg()['livepix_webhook_secret'] ?? '')) !== '' || trim(setting('livepix_webhook_secret', '')) !== '') ? 'Já salvo — deixe vazio pra manter' : 'Opcional') . '"></label>'
   . '<p class="hint">O app precisa ter permissão de pagamentos (ler e criar cobranças). Se a cobrança falhar, o motivo exato da API fica no “Registro de pagamentos” aqui embaixo. Trocar as chaves vale na hora: o token antigo é apagado e a próxima compra já usa as novas.</p>'
   . '<p class="hint">A página genérica do LivePix (valor livre) não é mais usada pra vender. Só o pagamento confirmado DAQUELA cobrança e DAQUELE valor libera o período do plano atual; outro valor não libera nada. Evento de assinatura do LivePix é ignorado pelo webhook.</p>'
   . '<p class="hint">Endereço do aviso automático (webhook), para cadastrar no provedor: <code>' . e(site_url('webhook-livepix.php')) . '</code></p>'
   . '<h3>Botão de assinatura do perfil (nº 438)</h3>'
   . '<label>Texto do botão de assinatura<input type="text" name="subscribe_btn_text" maxlength="120" value="' . e(function_exists('subscribe_btn_template') ? subscribe_btn_template() : setting('subscribe_btn_text', 'Ver fotos por {preco}')) . '"></label>'
   . '<p class="hint">É o texto do botão principal de assinar do perfil. Use {preco} pra mostrar o preço atual automaticamente (ex.: Ver fotos por {preco}). Salvou, aparece na hora no perfil.</p>'
   . '<h3>WhatsApp da Débora (botão do perfil, nº 367)</h3>'
   . '<label>Link do WhatsApp da Débora<input type="url" name="debora_whatsapp_link" value="' . e(setting('debora_whatsapp_link', '')) . '" placeholder="https://wa.me/55..."></label>'
   . '<p class="hint">É o destino do botão verde “Conversar comigo no WhatsApp” do perfil, SÓ pra quem é assinante ativo: assinante clica e abre esse WhatsApp. Quem não é assinante (ou está deslogado) clica no mesmo botão e vai pro checkout (assinar), nunca pra cá. Cole aqui o link wa.me quando o número novo estiver pronto; enquanto estiver vazio, o botão do assinante não abre nada externo.</p>'
   . '<h3>Lembrete de vencimento no WhatsApp (3 dias antes e no dia)</h3>'
   . '<label class="chk"><input type="checkbox" name="wa_reminders" value="1" ' . (setting('wa_reminders', '1') === '1' ? 'checked' : '') . '> Lembretes ligados</label>'
   . '<label>Número do chip WhatsApp (o que o dono vai providenciar)<input type="tel" name="wa_chip" value="' . e(setting('wa_chip', '')) . '" maxlength="15" placeholder="(85) 99999-9999"></label>'
   . '<label>Endereço (URL) da API desse chip<input type="url" name="wa_api_url" value="' . e(setting('wa_api_url', '')) . '" placeholder="https://.../send"></label>'
   . '<label>Token da API do chip<input type="password" name="wa_api_token" value="' . e(setting('wa_api_token', '')) . '" autocomplete="off"></label>'
   . '<p class="hint">Sem a URL da API preenchida, os lembretes ficam registrados como “na fila” — nada é fingido como enviado. Endereço do cron dos lembretes: <code>' . e(site_url('lembretes.php?key=' . setting('reminder_key', ''))) . '</code> (rodar 1x ao dia).</p>'
   . '<button class="a296-bigbtn">Salvar configurações</button></form>'
   . '<form method="post" style="margin-top:12px"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="livepix_test"><button class="a296-bigbtn" type="submit">Testar cobrança do LivePix (R$ 1,00)</button><p class="hint">Depois de salvar as chaves, clique aqui: o site gera uma cobrança de teste de R$ 1,00 com as chaves salvas, só pra provar que a geração funciona com o valor certo. Essa cobrança de teste não é de nenhum cliente, não entra em nenhum pedido e não libera acesso pra ninguém.</p></form></div>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iReceipt . '</span><h2>Pedidos pendentes — diagnóstico e liberação manual (nº 364)</h2></div>'
   . '<p class="hint">Se um Pix foi pago e não liberou: com vários pendentes do mesmo valor, o automático não escolhe entre contas (ambiguidade). Toque em liberar no pedido CERTO: o site consulta a API do LivePix na hora, grava a resposta exata no Registro abaixo e, confirmado o pagamento de valor exato, libera os dias do plano na conta daquele pedido.</p>';
foreach ($pending364 as $po364) echo '<form method="post" style="margin:8px 0"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="manual_reconcile364"><input type="hidden" name="order_id" value="' . (int)$po364['id'] . '"><p><strong>' . e($po364['uniq']) . '</strong> · ' . e($po364['phone']) . ' · ' . e(money((int)$po364['amount_cents'])) . ' · ' . date('d/m H:i', (int)$po364['created_at']) . ($po364['provider_id'] ? ' · cobrança ' . e($po364['provider_id']) : ' · sem cobrança guardada') . ' <button type="submit">Diagnosticar e liberar manualmente</button></p></form>';
if (!$pending364) echo '<p>Nenhum pedido pendente nos últimos 7 dias.</p>';
echo '</div>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iReceipt . '</span><h2>Registro de pagamentos</h2></div>';
foreach ($logs as $l) echo '<p>' . e($l['msg']) . ' <small>' . date('d/m H:i', (int)$l['created_at']) . '</small></p>';
if (!$logs) echo '<p>Nenhum registro ainda.</p>';
echo '</div></section></main>';
echo '<script>'
   . '(function(){var tabs=document.querySelectorAll(".a296-tab"),panels=document.querySelectorAll("[data-panel]");'
   . 'function show(name){tabs.forEach(function(b){b.classList.toggle("on",b.getAttribute("data-atab")===name)});'
   . 'panels.forEach(function(s){s.style.display=(s.getAttribute("data-panel")===name)?"":"none"});'
   . 'try{localStorage.removeItem("dlAdminTab")}catch(e){}}'
   . 'window.dlShowTab=show;'
   . 'tabs.forEach(function(b){b.addEventListener("click",function(){show(b.getAttribute("data-atab"))})});'
   . 'document.querySelectorAll("[data-goto]").forEach(function(b){b.addEventListener("click",function(){show(b.getAttribute("data-goto"))})});'
   . 'var nb321=document.getElementById("notifBtn"),np321=document.getElementById("notifPanel");'
   . 'if(nb321&&np321){nb321.addEventListener("click",function(ev){ev.stopPropagation();var open=np321.hidden;np321.hidden=!open;nb321.setAttribute("aria-expanded",open?"true":"false");'
   . 'if(open){var dot=nb321.querySelector(".a323-dot");if(dot){dot.remove();try{var fd=new FormData();fd.append("csrf","' . e(csrf()) . '");fd.append("action","notif_seen");fetch(location.href,{method:"POST",body:fd,keepalive:true}).catch(function(){})}catch(e){}}}});'
   . 'np321.addEventListener("click",function(ev){if(ev.target.closest&&ev.target.closest("[data-goto]")){np321.hidden=true;nb321.setAttribute("aria-expanded","false")}});'
   . 'document.addEventListener("click",function(ev){if(!np321.hidden&&!np321.contains(ev.target)){np321.hidden=true;nb321.setAttribute("aria-expanded","false")}});'
   . 'document.addEventListener("keydown",function(ev){if(ev.key==="Escape"&&!np321.hidden){np321.hidden=true;nb321.setAttribute("aria-expanded","false")}});}'
   . 'var last="geral";try{localStorage.removeItem("dlAdminTab")}catch(e){}'
   . 'var q=new URLSearchParams(location.search);if(q.get("tab"))last=q.get("tab");'
   . 'if(!document.querySelector(".a296-tab[data-atab=\\""+last+"\\"]"))last="geral";show(last);'
   . 'var gt=document.getElementById("gradeToggle");'
   . 'if(gt){var extras=document.querySelectorAll("[data-extra]");if(!extras.length)gt.style.display="none";'
   . 'gt.addEventListener("click",function(){var open=extras.length&&extras[0].hidden;extras.forEach(function(x){x.hidden=!open});gt.innerHTML=open?"Ver menos &rsaquo;":"Ver tudo &rsaquo;";});}'
   . 'var pt=document.querySelectorAll(".a296-ptype"),npA=document.getElementById("npAction"),npK=document.getElementById("npKind"),npS=document.getElementById("npSingle"),npM=document.getElementById("npMulti"),npF=document.getElementById("npFile"),npFs=document.getElementById("npFiles");'
   . 'pt.forEach(function(b){b.addEventListener("click",function(){pt.forEach(function(x){x.classList.toggle("on",x===b)});var t=b.getAttribute("data-ptype");'
   . 'if(t==="carrossel"){npA.value="post_carousel";npK.value="photo";npS.hidden=true;npM.hidden=false;npF.required=false;npFs.required=true;}'
   . 'else if(t==="video"){npA.value="post";npK.value="video";npS.hidden=false;npM.hidden=true;npF.accept="video/*,.mp4,.webm,.mov";npF.required=true;npFs.required=false;}'
   . 'else{npA.value="post";npK.value="photo";npS.hidden=false;npM.hidden=true;npF.accept="image/*";npF.required=true;npFs.required=false;}})});'
   . '})();</script>';
// Nº 297: ENVIO COM PROGRESSO DE VERDADE — todo formulário com arquivo do
// admin envia por XHR mostrando % real, com timeout de 120s e mensagens
// claras (arquivo grande/inválido é barrado ANTES de enviar). Sem JS, o
// formulário segue o envio normal e o servidor responde com a mensagem.
echo '<script>(function(){'
   . 'var MAXI=20*1024*1024;'
   . 'function fmt(b){return (b/1048576).toFixed(1).replace(".",",")+" MB"}'
   . 'document.querySelectorAll("form[enctype]").forEach(function(form){'
   . 'form.addEventListener("submit",function(ev){'
   . 'var files=[];form.querySelectorAll("input[type=file]").forEach(function(inp){for(var i=0;i<inp.files.length;i++)files.push(inp.files[i]);});'
   . 'if(!files.length)return;'
   . 'for(var i=0;i<files.length;i++){var f=files[i];'
   . 'if(/image/.test(f.type)&&f.size>MAXI){ev.preventDefault();showErr(form,"A imagem \\""+f.name+"\\" é grande demais ("+fmt(f.size)+"). Envie uma foto de até 20 MB.");return;}'
   . 'if(/\\.(heic|heif)$/i.test(f.name)){ev.preventDefault();showErr(form,"A foto \\""+f.name+"\\" está no formato do iPhone (HEIC), que o site não aceita. Envie um JPG/PNG dela (um print funciona).");return;}}'
   . 'ev.preventDefault();send(form,files);});});'
   . 'function box(form){var b=form.querySelector(".upbox");if(!b){b=document.createElement("div");b.className="upbox";b.innerHTML="<div class=\\"upbar\\"><span></span></div><p class=\\"upmsg\\"></p>";form.appendChild(b);}b.hidden=false;return b;}'
   . 'function showErr(form,text){var b=box(form);b.classList.add("uperr");b.querySelector(".upmsg").textContent=text;b.querySelector(".upbar span").style.width="0";var btn=form.querySelector("button");if(btn){btn.disabled=false;}}'
   . 'function send(form,files){var b=box(form);b.classList.remove("uperr");var bar=b.querySelector(".upbar span"),msg=b.querySelector(".upmsg");'
   . 'var btn=form.querySelector("button");if(btn)btn.disabled=true;msg.textContent="Enviando... 0%";bar.style.width="0";'
   . 'var xhr=new XMLHttpRequest();xhr.open("POST",location.href);xhr.setRequestHeader("X-Upload-Ajax","1");xhr.timeout=120000;'
   . 'xhr.upload.onprogress=function(e){if(e.lengthComputable){var p=Math.round(e.loaded*100/e.total);bar.style.width=p+"%";msg.textContent="Enviando... "+p+"% ("+fmt(e.loaded)+" de "+fmt(e.total)+")";}};'
   . 'xhr.onload=function(){var r=null;try{r=JSON.parse(xhr.responseText);}catch(e){}'
   . 'if(r&&r.ok){bar.style.width="100%";msg.textContent=r.msg||"Pronto! Atualizando...";setTimeout(function(){location.reload();},600);}'
   . 'else if(r&&r.msg){showErr(form,r.msg);}'
   . 'else{showErr(form,"O servidor não respondeu direito (código "+xhr.status+"). Tente de novo.");}};'
   . 'xhr.onerror=function(){showErr(form,"O envio falhou — confira sua internet e tente de novo. Nada foi publicado.");};'
   . 'xhr.ontimeout=function(){showErr(form,"O envio demorou demais (mais de 2 minutos) e foi cancelado. Tente com uma foto menor ou numa internet melhor.");};'
   . 'xhr.send(new FormData(form));}'
   . '})();</script>';
// Nº 353: ATUALIZAÇÃO AO VIVO do painel — a cada 15s (e ao voltar pra
// aba/janela) busca ?live=1 com cache desligado e troca SÓ os números
// marcados com data-live, as leituras do funil e a lista de últimas
// vendas — sem recarregar a página, sem trocar de aba, sem perder a
// rolagem nem o que o dono está fazendo. Falha de rede é silenciosa:
// a próxima rodada tenta de novo e os números da tela seguem os últimos
// confirmados pelo servidor.
echo '<script>(function(){'
   . 'var stamp=document.getElementById("liveStamp353");'
   . 'function setLive(k,v){document.querySelectorAll("[data-live=\\""+k+"\\"]").forEach(function(el){el.textContent=v;});}'
   . 'function reads(d){var box=document.getElementById("funnelReads353");if(!box)return;'
   . 'var lt=Math.max(0,d.funnel_buy_total-d.funnel_checkout_total),ld=Math.max(0,d.funnel_buy_today-d.funnel_checkout_today);'
   . 'var pt=d.funnel_buy_total>0?Math.round(d.funnel_checkout_total/d.funnel_buy_total*100):null,pd=d.funnel_buy_today>0?Math.round(d.funnel_checkout_today/d.funnel_buy_today*100):null;'
   . 'var r1=document.createElement("p");r1.className="a348-read";r1.textContent=lt+(lt===1?" pessoa clicou":" pessoas clicaram")+" e não foram pro checkout no total. Hoje: "+ld+".";'
   . 'var r2=document.createElement("p");r2.className="a348-read";'
   . 'r2.textContent=(pt!==null||pd!==null)?("De quem clicou, "+(pt!==null?pt+"% chegaram no checkout no total":"")+(pt!==null&&pd!==null?" e ":"")+(pd!==null?pd+"% hoje":"")+"."):"De quem clicou, ninguém chegou no checkout ainda.";'
   . 'box.textContent="";box.appendChild(r1);box.appendChild(r2);}'
   . 'function sales(d){var box=document.getElementById("lastSales353");if(!box||!d.last_sales)return;'
   . 'var key=JSON.stringify(d.last_sales);if(box.getAttribute("data-k")===key)return;box.setAttribute("data-k",key);box.textContent="";'
   . 'if(!d.last_sales.length){var p=document.createElement("p");p.textContent="Nenhuma venda ainda.";box.appendChild(p);return;}'
   . 'd.last_sales.forEach(function(s){var row=document.createElement("p");row.className="a296-row";'
   . 'var a=document.createElement("strong");a.textContent=s.phone;var b=document.createElement("span");b.textContent=s.label;'
   . 'var c=document.createElement("strong");c.textContent=s.amount;var e=document.createElement("small");e.textContent=s.when;'
   . 'row.appendChild(a);row.appendChild(b);row.appendChild(c);row.appendChild(e);box.appendChild(row);});}'
   . 'function tick(){if(document.hidden)return;'
   . 'fetch(location.pathname+"?live=1",{cache:"no-store",credentials:"same-origin",headers:{"Accept":"application/json"}})'
   . '.then(function(r){return r.ok?r.json():null;}).then(function(d){if(!d)return;'
   . 'Object.keys(d).forEach(function(k){if(typeof d[k]==="number"||typeof d[k]==="string")setLive(k,d[k]);});'
   . 'reads(d);sales(d);if(stamp)stamp.textContent="ao vivo · atualizado às "+d.server_time;}).catch(function(){});}'
   . 'setInterval(tick,15000);'
   . 'document.addEventListener("visibilitychange",function(){if(!document.hidden)tick();});'
   . 'window.addEventListener("focus",tick);'
   . '})();</script>';
foot();
