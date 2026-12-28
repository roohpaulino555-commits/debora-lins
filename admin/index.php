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
    if ($a === 'sim_send') {
        // Nº 343: SIMULADOR — o dono fala como cliente e a Débora
        // responde pela MESMA inteligência (sim_handle_message, lib.php).
        // Tudo fica em chat_sim_messages (TESTE): sem conta, sem contato,
        // sem estatística. PRG: volta pra aba do simulador sem reenviar.
        sim_handle_message((string)($_POST['sim_msg'] ?? ''));
        header('Location: ' . site_url('admin/?tab=simulador#simulador')); exit;
    }
    if ($a === 'sim_reset') {
        // Nº 343: NOVA CONVERSA DE TESTE — apaga SÓ as mensagens e as
        // avaliações DO SIMULADOR. O que ela já APRENDEU com elas
        // (chat_teachings) fica: aprender é o objetivo do simulador.
        sim_clear();
        unset($_SESSION['sim_step'], $_SESSION['sim_phone']);
        $_SESSION['flash_msg'] = 'Nova conversa de teste começada do zero. O que ela já aprendeu com os testes anteriores continua valendo.';
        header('Location: ' . site_url('admin/?tab=simulador#simulador')); exit;
    }
    if ($a === 'sim_feedback_up' || $a === 'sim_feedback_down') {
        // Nº 343 + nº 334: AVALIAÇÃO DENTRO DO SIMULADOR — joinha/não
        // gostei nas respostas DELA do simulador, com o MESMO efeito do
        // chat real: joinha vira jeito aprovado (chat_learn_from_up) e
        // não gostei EXIGE o motivo e vira ensinamento 'evitar' em
        // chat_teachings — tudo valendo na hora pras conversas reais.
        // A avaliação em si fica em chat_sim_feedback (TESTE).
        $mid343 = (int)($_POST['message_id'] ?? 0);
        $stm343 = db()->prepare("SELECT * FROM chat_sim_messages WHERE id=?"); $stm343->execute([$mid343]);
        $m343 = $stm343->fetch(PDO::FETCH_ASSOC);
        if (!$m343 || in_array((string)$m343['sender'], ['user', 'uphoto', 'teaser'], true)) {
            $_SESSION['flash_err'] = 'Avaliação não salva: essa mensagem não é uma resposta da Débora.';
        } else {
            $old343 = db()->prepare("SELECT * FROM chat_sim_feedback WHERE message_id=?"); $old343->execute([$mid343]);
            $oldF343 = $old343->fetch(PDO::FETCH_ASSOC);
            $oldTeach343 = $oldF343 ? (int)($oldF343['teaching_id'] ?? 0) : 0;
            $stc343 = db()->prepare("SELECT body FROM chat_sim_messages WHERE sender='user' AND id<? ORDER BY id DESC LIMIT 1"); $stc343->execute([$mid343]);
            $userBody343 = (string)($stc343->fetchColumn() ?: '');
            $aiBody343 = (string)$m343['body'];
            if ($a === 'sim_feedback_up') {
                if ($oldTeach343 > 0) db()->prepare("DELETE FROM chat_teachings WHERE id=?")->execute([$oldTeach343]);
                $teachUp343 = chat_learn_from_up($aiBody343, $userBody343);
                db()->prepare("INSERT INTO chat_sim_feedback (message_id, rating, reason, ai_body, user_body, teaching_id, created_at, updated_at) VALUES (?, 'up', '', ?, ?, ?, ?, ?) ON CONFLICT(message_id) DO UPDATE SET rating='up', reason='', ai_body=excluded.ai_body, user_body=excluded.user_body, teaching_id=excluded.teaching_id, updated_at=excluded.updated_at")
                    ->execute([$mid343, $aiBody343, $userBody343, $teachUp343, time(), time()]);
                $_SESSION['flash_msg'] = 'Joinha do simulador registrado e APRENDIDO: esse jeito de responder entrou na inteligência dela e já vale nas conversas reais.';
            } else {
                $reason343 = trim((string)($_POST['reason'] ?? ''));
                if (mb_strlen($reason343) < 3) {
                    $_SESSION['flash_err'] = 'Pra valer o não gostei, escreva o motivo: por que essa resposta não foi boa? É isso que a Débora aprende.';
                } else {
                    $reason343 = mb_substr($reason343, 0, 600);
                    $an343 = chat_teach_analyze($reason343 . ' ' . $userBody343);
                    $rule343 = 'Resposta reprovada pelo dono no SIMULADOR (não gostei, nº 343/334) — NUNCA repetir esta fala: "' . mb_substr($aiBody343, 0, 220) . '" Motivo do dono: ' . $reason343 . ($userBody343 !== '' ? ' Contexto — a pessoa tinha dito: "' . mb_substr($userBody343, 0, 200) . '".' : '') . ' Em situação parecida, responder de OUTRO jeito, sem repetir essa fala nem o erro apontado.';
                    if ($oldTeach343 > 0) {
                        db()->prepare("UPDATE chat_teachings SET raw=?, category=?, mode='evitar', rule=?, triggers=?, fala='', active=1, source='naogostei', strength=1 WHERE id=?")
                            ->execute(['[Não gostei nº 343 simulador] ' . $reason343, $an343['category'], $rule343, $an343['triggers'], $oldTeach343]);
                        $teachId343 = $oldTeach343;
                    } else {
                        db()->prepare("INSERT INTO chat_teachings (raw, category, mode, rule, triggers, fala, active, created_at, source) VALUES (?,?, 'evitar', ?, ?, '', 1, ?, 'naogostei')")
                            ->execute(['[Não gostei nº 343 simulador] ' . $reason343, $an343['category'], $rule343, $an343['triggers'], time()]);
                        $teachId343 = (int)db()->lastInsertId();
                    }
                    ai_event('correcao', 'Não gostei no simulador virou correção (' . $an343['category'] . '): ' . $reason343);
                    db()->prepare("INSERT INTO chat_sim_feedback (message_id, rating, reason, ai_body, user_body, teaching_id, created_at, updated_at) VALUES (?, 'down', ?, ?, ?, ?, ?, ?) ON CONFLICT(message_id) DO UPDATE SET rating='down', reason=excluded.reason, ai_body=excluded.ai_body, user_body=excluded.user_body, teaching_id=excluded.teaching_id, updated_at=excluded.updated_at")
                        ->execute([$mid343, $reason343, $aiBody343, $userBody343, $teachId343, time(), time()]);
                    $_SESSION['flash_msg'] = 'Não gostei do simulador registrado e já aprendido: essa resposta não se repete do mesmo jeito — nem aqui, nem nas conversas reais.';
                }
            }
        }
        header('Location: ' . site_url('admin/?tab=simulador#simulador')); exit;
    }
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
    } elseif ($a === 'chat_preview') {
        // Nº 293 (dono, 26/12): PRÉVIA DO CHAT — o dono define AQUI a foto
        // (de gostinho, NÃO explícita) que a Débora MANDA na conversa no
        // momento certo do papo, seguida de 'e aí, quer ver mais um
        // pouquinho, amor?', conduzindo pra assinatura. Trocar aqui troca
        // na hora a foto que a conversa usa (setting chat_preview_file,
        // arquivo em uploads/ como capa/avatar — fora do deploy).
        // Nº 317 (dono, 27/12): DUAS prévias, dois campos independentes —
        // Prévia 1 (chat_preview_file): ela sozinha, na primeira
        // oportunidade pra instigar. Prévia 2 (chat_preview2_file): pra
        // fechar, logo antes/junto do pedido de cadastro. Trocar qualquer
        // uma aqui troca na hora a foto que a conversa usa naquele papel.
        // Nº 316 mantido por campo: nome ÚNICO por salvamento (tempo +
        // aleatório), só troca o setting depois de conferir que o arquivo
        // novo EXISTE em uploads/, e só apaga a antiga se for outro arquivo.
        $savePrevSlot = function (string $settingKey, string $fileField, string $postField, string $prefix, string $label) use (&$msg, &$errMsg): void {
            $oldPrev = trim(setting($settingKey, ''));
            $prevDest = __DIR__ . '/../uploads/' . $prefix . '-' . time() . '-' . bin2hex(random_bytes(3));
            $delOld = function (?string $newSaved = null) use ($oldPrev, $prefix) {
                if ($oldPrev !== '' && basename($oldPrev) !== basename((string)$newSaved) && str_starts_with(basename($oldPrev), $prefix . '-')) @unlink(__DIR__ . '/../uploads/' . basename($oldPrev));
            };
            if (isset($_FILES[$fileField]) && (int)($_FILES[$fileField]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
                [$saved, $serr] = save_uploaded_image($_FILES[$fileField], $prevDest, 900, 900);
                if ($saved && is_file(__DIR__ . '/../uploads/' . basename($saved))) { set_setting($settingKey, $saved); $delOld($saved); $msg = trim($msg . ' ' . $label . ' salva. É essa foto que a conversa usa.'); }
                else $errMsg = trim($errMsg . ' ' . ($saved ? $label . ': a foto foi enviada, mas não ficou salva no servidor. Tente de novo.' : $label . ': ' . $serr));
            } elseif ((int)($_POST[$postField] ?? 0) > 0) {
                $st = db()->prepare("SELECT * FROM posts WHERE id=? AND kind='photo'"); $st->execute([(int)$_POST[$postField]]);
                $pp = $st->fetch(PDO::FETCH_ASSOC);
                $srcF = $pp ? __DIR__ . '/../data/media/' . basename((string)$pp['file']) : '';
                if ($pp && is_file($srcF)) {
                    if (!is_dir(__DIR__ . '/../uploads')) mkdir(__DIR__ . '/../uploads', 0775, true);
                    $saved = optimize_image($srcF, $prevDest, 900, 900);
                    if ($saved && is_file(__DIR__ . '/../uploads/' . basename($saved))) { set_setting($settingKey, $saved); $delOld($saved); $msg = trim($msg . ' ' . $label . ' salva a partir da publicação #' . (int)$pp['id'] . '.'); }
                    else $errMsg = trim($errMsg . ' ' . $label . ': não consegui usar essa publicação como prévia. Tente enviar a foto pelo campo de envio.');
                } else $errMsg = trim($errMsg . ' ' . $label . ': publicação não encontrada. Escolha uma foto já publicada ou envie uma nova.');
            }
        };
        if (!empty($_POST['remove_preview'])) {
            $oldPrev = trim(setting('chat_preview_file', ''));
            if ($oldPrev !== '' && str_starts_with(basename($oldPrev), 'chatprev-')) @unlink(__DIR__ . '/../uploads/' . basename($oldPrev));
            set_setting('chat_preview_file', '');
            $msg = 'Prévia 1 removida. A conversa volta a provocar só nas palavras na primeira oportunidade até você definir outra foto.';
        } elseif (!empty($_POST['remove_preview2'])) {
            $oldPrev2 = trim(setting('chat_preview2_file', ''));
            if ($oldPrev2 !== '' && str_starts_with(basename($oldPrev2), 'chatprev2-')) @unlink(__DIR__ . '/../uploads/' . basename($oldPrev2));
            set_setting('chat_preview2_file', '');
            $msg = 'Prévia 2 removida. O fechamento volta a ir direto pro pedido de cadastro até você definir outra foto.';
        } else {
            $has1 = (isset($_FILES['preview_file']) && (int)($_FILES['preview_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) || (int)($_POST['preview_post_id'] ?? 0) > 0;
            $has2 = (isset($_FILES['preview2_file']) && (int)($_FILES['preview2_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) || (int)($_POST['preview2_post_id'] ?? 0) > 0;
            if ($has1) $savePrevSlot('chat_preview_file', 'preview_file', 'preview_post_id', 'chatprev', 'Prévia 1');
            if ($has2) $savePrevSlot('chat_preview2_file', 'preview2_file', 'preview2_post_id', 'chatprev2', 'Prévia 2');
            if (!$has1 && !$has2) $errMsg = 'Escolha pelo menos uma foto: envie um arquivo novo ou selecione uma foto já publicada (Prévia 1 e/ou Prévia 2).';
        }
    } elseif ($a === 'funnel_fb_token') {
        // Nº 358 (dono, 28/12): token de acesso da Página do Facebook
        // (Débora Domingos) salvo PELO DONO aqui no admin — fica SÓ no
        // banco do servidor (nunca no GitHub/chat), mesmo padrão das
        // chaves do LivePix (nº 325/327). Campo VAZIO = mantém o salvo.
        // Salvar token novo já tenta sincronizar o par na hora.
        $fbTok358 = trim((string)($_POST['fb_page_token'] ?? ''));
        if ($fbTok358 !== '' && $fbTok358 !== trim(setting('fb_page_token', ''))) set_setting('fb_page_token', $fbTok358);
        if (!fb_configured()) {
            $errMsg = 'Token do Facebook ainda não salvo: cole o token de acesso da Página Débora Domingos no campo e salve de novo.';
        } else {
            gift_fb_sync(true);
            $msg = setting('presentinho_fb_status', '') === 'ok'
                ? 'Token do Facebook salvo e sincronização feita: o Presentinho já está com as duas últimas imagens postadas na Página.'
                : 'Token do Facebook salvo. A sincronização foi tentada agora — confira o estado do par logo abaixo (se a Página ainda não tiver 2 imagens postadas, o par antigo continua valendo até ela ter).';
        }
    } elseif ($a === 'funnel_fb_sync') {
        // Nº 358: SINCRONIZAR AGORA — força a consulta ao Facebook sem
        // esperar a trava de 10 min nem a autocorreção horária.
        if (!fb_configured()) {
            $errMsg = 'Ainda falta o token do Facebook: cole o token de acesso da Página no campo abaixo e salve, pra sincronização funcionar.';
        } else {
            gift_fb_sync(true);
            $st358 = setting('presentinho_fb_status', '');
            if ($st358 === 'ok') $msg = 'Sincronizado agora: o Presentinho está com as duas últimas imagens postadas na Página do Facebook.';
            elseif ($st358 === 'poucas_fotos') $errMsg = 'Sincronização feita, mas a Página ainda não tem 2 imagens postadas — o par anterior continua valendo até ela ter.';
            else $errMsg = 'A consulta ao Facebook falhou agora (' . setting('presentinho_fb_error', 'sem detalhe') . '). O par anterior continua valendo; confira se o token da Página ainda está válido.';
        }
    } elseif ($a === 'teach') {
        // Nº 328: ENSINAR — o dono escreve, o sistema ANALISA
        // (chat_teach_analyze: categoria, tipo, gatilhos e regra) e
        // guarda a REGRA estruturada, que a IA do chat passa a obedecer
        // na hora (fala ensinada por assunto + termos a evitar).
        $teachTxt = trim((string)($_POST['teaching'] ?? ''));
        if (mb_strlen($teachTxt) < 10) $errMsg = 'Escreva o ensinamento com um pouquinho mais de detalhe (pelo menos 10 letras) pra IA entender o que aprender.';
        else {
            $an = chat_teach_analyze(mb_substr($teachTxt, 0, 1000));
            db()->prepare("INSERT INTO chat_teachings (raw, category, mode, rule, triggers, fala, active, created_at) VALUES (?,?,?,?,?,?,1,?)")
                ->execute([mb_substr($teachTxt, 0, 1000), $an['category'], $an['mode'], $an['rule'], $an['triggers'], $an['fala'], time()]);
            ai_event('ensino', 'Dono ensinou (' . $an['category'] . '): ' . $an['rule']);
            $msg = 'Ensinamento aprendido e já valendo na conversa: ' . $an['rule'];
        }
    } elseif ($a === 'teach_del') {
        db()->prepare("DELETE FROM chat_teachings WHERE id=?")->execute([(int)$_POST['id']]);
        $msg = 'Ensinamento apagado. A IA para de usar essa regra na hora.';
    } elseif ($a === 'self_heal_now') {
        // Nº 342: AUTOCORREÇÃO na hora — roda as verificações que o site
        // já faz sozinho 1x/hora e mostra o que foi corrigido.
        $fixes342 = site_self_heal(true);
        $msg = $fixes342 ? 'Autocorreção rodada agora: ' . implode(' ', $fixes342) : 'Autocorreção rodada agora: estava tudo certo, nada precisou ser corrigido.';
    } elseif ($a === 'msg_feedback_up' || $a === 'msg_feedback_down') {
        // Nº 334: AVALIAÇÃO POR RESPOSTA — joinha marca acerto; não gostei
        // EXIGE o motivo, salva a avaliação e transforma o motivo em
        // ENSINAMENTO ativo (mesma tabela do Ensinar, nº 328), valendo
        // na hora: a fala reprovada entra na lista que a IA nunca repete
        // (chat_reply_is_downvoted, lib.php) e a regra fica visível no
        // Ensinar abaixo. Trocar a avaliação atualiza/apaga o
        // ensinamento gerado por ela — sem regra órfã nem contraditória.
        $mid334 = (int)($_POST['message_id'] ?? 0);
        $conv334 = (string)($_POST['conv'] ?? '');
        $stm334 = db()->prepare("SELECT * FROM chat_messages WHERE id=?"); $stm334->execute([$mid334]);
        $m334 = $stm334->fetch(PDO::FETCH_ASSOC);
        if (!$m334 || in_array((string)$m334['sender'], ['user', 'uphoto', 'teaser'], true)) {
            $errMsg = 'Avaliação não salva: essa mensagem não é uma resposta da Débora.';
        } else {
            $old334 = db()->prepare("SELECT * FROM chat_feedback WHERE message_id=?"); $old334->execute([$mid334]);
            $oldF334 = $old334->fetch(PDO::FETCH_ASSOC);
            $oldTeach334 = $oldF334 ? (int)($oldF334['teaching_id'] ?? 0) : 0;
            // Contexto: a última fala da pessoa ANTES desta resposta, na mesma conversa.
            if ((int)$m334['user_id'] > 0) { $stc334 = db()->prepare("SELECT body FROM chat_messages WHERE user_id=? AND sender='user' AND id<? ORDER BY id DESC LIMIT 1"); $stc334->execute([(int)$m334['user_id'], $mid334]); }
            else { $stc334 = db()->prepare("SELECT body FROM chat_messages WHERE user_id=0 AND guest_key=? AND sender='user' AND id<? ORDER BY id DESC LIMIT 1"); $stc334->execute([(string)($m334['guest_key'] ?? ''), $mid334]); }
            $userBody334 = (string)($stc334->fetchColumn() ?: '');
            $aiBody334 = (string)$m334['body'];
            if ($a === 'msg_feedback_up') {
                if ($oldTeach334 > 0) db()->prepare("DELETE FROM chat_teachings WHERE id=?")->execute([$oldTeach334]);
                // Nº 342: JOINHA VIRA APRENDIZADO — a resposta aprovada
                // entra na inteligência dela como jeito PREFERIDO
                // (chat_learn_from_up) e o teaching_id fica guardado na
                // avaliação: trocar pra não gostei apaga/converte ele.
                $teachUp342 = chat_learn_from_up($aiBody334, $userBody334);
                db()->prepare("INSERT INTO chat_feedback (message_id, conv_key, rating, reason, ai_body, user_body, teaching_id, created_at, updated_at) VALUES (?,?, 'up', '', ?, ?, ?, ?, ?) ON CONFLICT(message_id) DO UPDATE SET rating='up', reason='', ai_body=excluded.ai_body, user_body=excluded.user_body, teaching_id=excluded.teaching_id, updated_at=excluded.updated_at")
                    ->execute([$mid334, $conv334, $aiBody334, $userBody334, $teachUp342, time(), time()]);
                $msg = 'Joinha registrado e APRENDIDO: esse jeito de responder entrou na inteligência dela e passa a ser o preferido em situação parecida.';
            } else {
                $reason334 = trim((string)($_POST['reason'] ?? ''));
                if (mb_strlen($reason334) < 3) {
                    $errMsg = 'Pra valer o não gostei, escreva o motivo: por que essa resposta não foi boa? É isso que a Débora aprende.';
                } else {
                    $reason334 = mb_substr($reason334, 0, 600);
                    $an334 = chat_teach_analyze($reason334 . ' ' . $userBody334);
                    $rule334 = 'Resposta reprovada pelo dono (não gostei, nº 334) — NUNCA repetir esta fala: "' . mb_substr($aiBody334, 0, 220) . '" Motivo do dono: ' . $reason334 . ($userBody334 !== '' ? ' Contexto — a pessoa tinha dito: "' . mb_substr($userBody334, 0, 200) . '".' : '') . ' Em situação parecida, responder de OUTRO jeito, sem repetir essa fala nem o erro apontado.';
                    if ($oldTeach334 > 0) {
                        db()->prepare("UPDATE chat_teachings SET raw=?, category=?, mode='evitar', rule=?, triggers=?, fala='', active=1, source='naogostei', strength=1 WHERE id=?")
                            ->execute(['[Não gostei nº 334] ' . $reason334, $an334['category'], $rule334, $an334['triggers'], $oldTeach334]);
                        $teachId334 = $oldTeach334;
                    } else {
                        db()->prepare("INSERT INTO chat_teachings (raw, category, mode, rule, triggers, fala, active, created_at, source) VALUES (?,?, 'evitar', ?, ?, '', 1, ?, 'naogostei')")
                            ->execute(['[Não gostei nº 334] ' . $reason334, $an334['category'], $rule334, $an334['triggers'], time()]);
                        $teachId334 = (int)db()->lastInsertId();
                    }
                    ai_event('correcao', 'Não gostei virou correção (' . $an334['category'] . '): ' . $reason334);
                    db()->prepare("INSERT INTO chat_feedback (message_id, conv_key, rating, reason, ai_body, user_body, teaching_id, created_at, updated_at) VALUES (?,?, 'down', ?, ?, ?, ?, ?, ?) ON CONFLICT(message_id) DO UPDATE SET rating='down', reason=excluded.reason, ai_body=excluded.ai_body, user_body=excluded.user_body, teaching_id=excluded.teaching_id, updated_at=excluded.updated_at")
                        ->execute([$mid334, $conv334, $reason334, $aiBody334, $userBody334, $teachId334, time(), time()]);
                    $msg = 'Não gostei registrado e já aprendido: essa resposta não se repete do mesmo jeito. O aprendizado entrou no Ensinar abaixo.';
                }
            }
        }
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
        set_setting('chat_enabled', !empty($_POST['chat_enabled']) ? '1' : '0');
        set_setting('chat_tone', in_array($_POST['chat_tone'] ?? '', ['provocante', 'carinhosa', 'direta'], true) ? $_POST['chat_tone'] : 'provocante');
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
// Nº 328: CONVERSAS SEPARADAS POR APARELHO/PESSOA — cada conta
// (user_id) é UMA conversa e cada visitante sem conta é UMA conversa
// por APARELHO (guest_key, a chave daquele navegador/aparelho). Nada
// misturado: a lista agrupa por essa chave e o detalhe (?conv=) abre
// o histórico INTEIRO só daquela conversa, em ordem.
$convRows = db()->query("SELECT ck, user_id, guest_key, COUNT(*) AS n, MIN(created_at) AS fa, MAX(created_at) AS la FROM (SELECT *, CASE WHEN user_id>0 THEN 'u-' || user_id ELSE 'g-' || COALESCE(NULLIF(guest_key,''),'sem-chave') END AS ck FROM chat_messages) GROUP BY ck ORDER BY la DESC")->fetchAll(PDO::FETCH_ASSOC);
$userPhones = [];
$userSubUntil = [];
foreach (db()->query("SELECT id, phone, sub_until FROM users")->fetchAll(PDO::FETCH_ASSOC) as $uu) { $userPhones[(int)$uu['id']] = (string)$uu['phone']; $userSubUntil[(int)$uu['id']] = (int)$uu['sub_until']; }
// Nº 330 (dono, 27/12): CATEGORIA da conversa pelo estado REAL da conta
// — sub_until só é gravado quando o pagamento é confirmado (webhook) e
// vale enquanto estiver dentro da validade: sub_until > agora =
// ASSINANTE; sem conta, nunca pagou (sub_until=0) ou venceu =
// NÃO ASSINANTE. Automático, sem campo manual: pagou/renovou ou
// venceu, o selo muda sozinho na próxima abertura do admin.
$convBadge330 = function (bool $isSub): string {
    return $isSub
        ? '<span class="a330-badge a330-badge-sub">ASSINANTE</span>'
        : '<span class="a330-badge a330-badge-no">NÃO ASSINANTE</span>';
};
$convs328 = [];
$devNum = 0;
$convRowsByFirst = $convRows; usort($convRowsByFirst, fn($x, $y) => (int)$x['fa'] <=> (int)$y['fa']);
$devNumByKey = [];
foreach ($convRowsByFirst as $cr) if (str_starts_with((string)$cr['ck'], 'g-')) $devNumByKey[(string)$cr['ck']] = ++$devNum;
foreach ($convRows as $cr) {
    $ck = (string)$cr['ck'];
    $lst = db()->prepare("SELECT sender, body FROM chat_messages WHERE (CASE WHEN user_id>0 THEN 'u-' || user_id ELSE 'g-' || COALESCE(NULLIF(guest_key,''),'sem-chave') END)=? ORDER BY id DESC LIMIT 1");
    $lst->execute([$ck]); $lastM = $lst->fetch(PDO::FETCH_ASSOC);
    $isUser = (int)$cr['user_id'] > 0;
    // Nº 335 (desenho aprovado): nome da conversa = número FORMATADO de
    // quem tem cadastro; sem cadastro, 'Visitante · Aparelho N'.
    $fmtPhone335 = function (string $ph): string {
        $d = preg_replace('/\D/', '', $ph);
        if (str_starts_with($d, '55') && (strlen($d) === 12 || strlen($d) === 13)) $d = substr($d, 2);
        if (strlen($d) === 11) return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 5) . '-' . substr($d, 7);
        if (strlen($d) === 10) return '(' . substr($d, 0, 2) . ') ' . substr($d, 2, 4) . '-' . substr($d, 6);
        return $ph;
    };
    $label = $isUser ? $fmtPhone335((string)($userPhones[(int)$cr['user_id']] ?? ('Conta #' . (int)$cr['user_id']))) : ('Visitante · Aparelho ' . ($devNumByKey[$ck] ?? 1));
    $subUntil330 = $isUser ? (int)($userSubUntil[(int)$cr['user_id']] ?? 0) : 0;
    $isSub330 = $subUntil330 > time();
    $convs328[] = ['ck' => $ck, 'label' => $label, 'is_user' => $isUser, 'n' => (int)$cr['n'], 'fa' => (int)$cr['fa'], 'la' => (int)$cr['la'], 'last' => $lastM, 'is_sub' => $isSub330, 'sub_until' => $subUntil330];
}
$convSel = (string)($_GET['conv'] ?? '');
$convDetail = null; $convDetailLabel = '';
$convDetailIsSub330 = false; $convDetailSubUntil330 = 0;
if ($convSel !== '' && preg_match('/^(u-\d+|g-[a-f0-9]{6,64}|g-sem-chave)$/', $convSel)) {
    foreach ($convs328 as $cv) if ($cv['ck'] === $convSel) { $convDetailLabel = $cv['label']; $convDetailIsSub330 = !empty($cv['is_sub']); $convDetailSubUntil330 = (int)($cv['sub_until'] ?? 0); }
    if (str_starts_with($convSel, 'u-')) { $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=? ORDER BY id ASC"); $st->execute([(int)substr($convSel, 2)]); }
    elseif ($convSel === 'g-sem-chave') { $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=0 AND COALESCE(guest_key,'')='' ORDER BY id ASC"); $st->execute(); }
    else { $st = db()->prepare("SELECT * FROM chat_messages WHERE user_id=0 AND guest_key=? ORDER BY id ASC"); $st->execute([substr($convSel, 2)]); }
    $convDetail = $st->fetchAll(PDO::FETCH_ASSOC);
}
// Nº 334: avaliações já dadas nesta conversa aberta (por message_id).
$feedback334 = ($convDetail !== null && $convDetail) ? chat_feedback_map(array_column($convDetail, 'id')) : [];
$teachings328 = chat_teachings_active();
// Nº 343: SIMULADOR — mensagens de TESTE (tabela própria) + avaliações
// delas. A lista de conversas reais acima ($convs328, de chat_messages),
// a base de contatos ($contacts331) e as estatísticas NÃO leem esta
// tabela: teste nunca se mistura com cliente de verdade.
$simMsgs343 = sim_messages();
$simFeedback343 = $simMsgs343 ? sim_feedback_map(array_column($simMsgs343, 'id')) : [];
// Nº 331: BASE DE CONTATOS permanente — todo WhatsApp cadastrado
// (conversa ou página de login), pra sempre, mesmo vencido.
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
// Nº 351: conversa aberta (?conv= válido) = página própria da conversa:
// a <main> ganha a classe a351-convmode (CSS esconde a barra de abas e
// a conversa ocupa a tela cheia, com o botão de voltar pra lista).
echo '<main class="admin admin296' . ($convDetail !== null ? ' a351-convmode' : '') . '">';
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

// Nº 351: na página própria da conversa, a barra de abas fica
// ESCONDIDA pelo CSS (.a351-convmode .a296-tabs) — ela continua no
// HTML porque o script de abas no fim da página a usa pra saber qual
// painel mostrar; a tela visível é só da conversa, com a volta pra
// lista no cabeçalho dela (nº 335).
echo '<nav class="a296-tabs" role="tablist" aria-label="Áreas do admin">'
   . '<button type="button" class="a296-tab on" data-atab="geral">' . $iHome . '<span>Visão geral</span></button>'
   . '<button type="button" class="a296-tab" data-atab="conteudo">' . $iImg . '<span>Conteúdo</span></button>'
   . '<button type="button" class="a296-tab" data-atab="assinantes">' . $iPeople . '<span>Assinantes</span></button>'
   . '<button type="button" class="a296-tab" data-atab="conversas">' . $iChatIc . '<span>Conversas</span></button>'
   . '<button type="button" class="a296-tab" data-atab="simulador">' . $iChatIc . '<span>Simulador</span></button>'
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

// Nº 318 (dono, 27/12): PRÉVIA DO CHAT — área PRÓPRIA, destacada e
// visível na aba Conteúdo, com os DOIS campos LADO A LADO e nomeados
// 'Prévia 1 — ela sozinha' e 'Prévia 2 — a de fechar'. Cada campo tem
// enviar foto, miniatura do que está valendo, trocar e remover. Nada
// escondido em Configurações: abriu o admin > Conteúdo, já vê onde
// põe as duas imagens. O que vale é o backend do nº 316/317:
// settings chat_preview_file / chat_preview2_file, arquivos em uploads/.
$prevFile = trim(setting('chat_preview_file', ''));
$photoPosts = array_values(array_filter($posts, fn($p) => ($p['kind'] ?? '') === 'photo'));
$prev2File = trim(setting('chat_preview2_file', ''));
$prevSlot = function (string $title, string $when, string $file, string $missingMsg, string $emptyMsg) {
    $html = '<h3 class="a318-slot-t">' . $title . '</h3><p class="hint a318-when">' . $when . '</p>';
    if ($file !== '' && is_file(__DIR__ . '/../uploads/' . basename($file))) {
        $html .= '<p class="a318-thumb"><img class="admin-preview-img a318-img" src="' . e(site_url('uploads/' . $file)) . '" alt="' . e($title) . ' atual" width="220" height="220" loading="lazy"></p>'
               . '<p class="hint a318-cur">Valendo agora: ' . e($file) . ' — é ESSA foto que a conversa manda.</p>';
    } elseif ($file !== '') {
        $html .= '<p class="err">' . $missingMsg . '</p>';
    } else {
        $html .= '<p class="a318-empty">Nenhuma foto definida ainda.</p><p class="hint">' . $emptyMsg . '</p>';
    }
    return $html;
};
echo '<div class="a296-card a318-card" id="previa-chat"><div class="a296-cardhead"><span class="a296-hico">' . $iChatIc . '</span><h2>Prévia do chat</h2><span class="a296-pill a296-pill-r">2 fotos</span></div>'
   . '<p class="hint">Área das duas fotos que a Débora manda na conversa. Coloque cada uma no seu campo: a <strong>Prévia 1</strong> vai na primeira oportunidade pra instigar e a <strong>Prévia 2</strong> vai no fechamento, logo antes do pedido de cadastro (WhatsApp + senha). Trocar ou remover aqui vale na hora na conversa.</p>'
   . '<div class="a318-grid"><div class="a318-slot">'
   . $prevSlot('Prévia 1 — ela sozinha', 'Primeira oportunidade da conversa, pra instigar (uma vez por conversa).', $prevFile, 'A Prévia 1 salva (' . e($prevFile) . ') não foi encontrada no servidor — assim a conversa NÃO consegue mandar a foto. Envie a foto de novo no campo abaixo.', 'Sem a Prévia 1, a conversa provoca só nas palavras na primeira oportunidade.')
   . '</div><div class="a318-slot">'
   . $prevSlot('Prévia 2 — a de fechar', 'Fechamento: logo antes do pedido de cadastro, chamando pro site (uma vez por conversa).', $prev2File, 'A Prévia 2 salva (' . e($prev2File) . ') não foi encontrada no servidor — assim a conversa NÃO consegue mandar a foto de fechamento. Envie a foto de novo no campo abaixo.', 'Sem a Prévia 2, o fechamento vai direto pro pedido de cadastro, sem a segunda foto.')
   . '</div></div>'
   . '<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="chat_preview">'
   . '<div class="a318-grid"><div class="a318-slot a318-slot-form">'
   . '<label class="a296-drop"><span class="a296-drop-ico">' . $iUpload . '</span><strong>Enviar / trocar a Prévia 1</strong><span>Toque para escolher uma imagem</span><input type="file" name="preview_file" accept="image/*"></label>'
   . '<p class="a296-rec">Recomendado: 1080 x 1080 px</p>';
if ($photoPosts) {
    echo '<label>Ou escolher uma foto já publicada pra Prévia 1<select name="preview_post_id"><option value="0">— nenhuma —</option>';
    foreach ($photoPosts as $pp) echo '<option value="' . (int)$pp['id'] . '">#' . (int)$pp['id'] . ' — ' . e($pp['caption'] !== '' ? $pp['caption'] : 'foto sem legenda') . ' (' . date('d/m/Y', (int)$pp['created_at']) . ')</option>';
    echo '</select></label>';
}
echo '</div><div class="a318-slot a318-slot-form">'
   . '<label class="a296-drop"><span class="a296-drop-ico">' . $iUpload . '</span><strong>Enviar / trocar a Prévia 2</strong><span>Toque para escolher uma imagem</span><input type="file" name="preview2_file" accept="image/*"></label>'
   . '<p class="a296-rec">Recomendado: 1080 x 1080 px</p>';
if ($photoPosts) {
    echo '<label>Ou escolher uma foto já publicada pra Prévia 2<select name="preview2_post_id"><option value="0">— nenhuma —</option>';
    foreach ($photoPosts as $pp) echo '<option value="' . (int)$pp['id'] . '">#' . (int)$pp['id'] . ' — ' . e($pp['caption'] !== '' ? $pp['caption'] : 'foto sem legenda') . ' (' . date('d/m/Y', (int)$pp['created_at']) . ')</option>';
    echo '</select></label>';
}
echo '</div></div><button class="a296-bigbtn">Salvar prévias do chat</button></form>';
if ($prevFile !== '' || $prev2File !== '') {
    echo '<div class="a318-grid a318-removes">';
    if ($prevFile !== '') echo '<div class="a318-slot"><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="chat_preview"><input type="hidden" name="remove_preview" value="1"><button class="a318-remove">Remover Prévia 1</button></form></div>'; else echo '<div class="a318-slot"></div>';
    if ($prev2File !== '') echo '<div class="a318-slot"><form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="chat_preview"><input type="hidden" name="remove_preview2" value="1"><button class="a318-remove">Remover Prévia 2</button></form></div>';
    echo '</div>';
}
echo '</div></section>';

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
echo '</div><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iChatIc . '</span><h2>Conversas do bate-papo</h2></div>'
   . '<p>As conversas agora ficam <strong>separadas por pessoa/aparelho</strong> na aba Conversas — cada pessoa (ou cada aparelho) é uma conversa própria, com o histórico inteiro dela.</p>'
   . '<p><button type="button" class="a296-mini" data-goto="conversas">Abrir a aba Conversas &rsaquo;</button></p></div></section>';

// ---------- ABA CONVERSAS (nº 328: separadas por aparelho/pessoa + Ensinar) ----------
// Nº 351 (dono, 27/12): CONVERSA ABERTA É PÁGINA PRÓPRIA — com ?conv=
// válido ($convDetail !== null), esta seção NÃO renderiza a base de
// contatos, a lista de conversas, a inteligência nem o Ensinar: só a
// conversa aberta, em tela cheia, com o botão de voltar pra lista do
// cabeçalho dela (nº 335). Sem ?conv=, a aba é SÓ lista + contatos e
// nenhuma conversa abre embaixo dela (era o erro: o detalhe saía no
// fim da página e o dono precisava rolar a lista inteira pra ler).
$convPage351 = ($convDetail !== null);
if ($convPage351) {
echo '<section data-panel="conversas" class="a351-convpage">';
} else {
// Nº 331: BASE DE CONTATOS no topo da aba — a lista permanente de
// WhatsApps pra marketing futuro: número, categoria (selo nº 330, do
// estado real da conta na hora) e de onde veio o cadastro. Contato
// NUNCA sai daqui: assinatura vencida só muda o selo pra NÃO ASSINANTE.
echo '<section data-panel="conversas"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPeople . '</span><h2>Base de contatos (WhatsApp)</h2><span class="a296-pill a296-pill-r"><span data-live="contacts_total">' . count($contacts331) . '</span>' . (count($contacts331) === 1 ? ' contato' : ' contatos') . '</span></div>'
   . '<p class="hint">Todo WhatsApp que o site pega fica guardado <strong>pra sempre</strong> nesta base — cadastro feito <strong>na conversa</strong> e cadastro feito <strong>na página de login</strong> — mesmo se a assinatura vencer (o contato fica, só o selo muda pra NÃO ASSINANTE). É a sua base pra enviar marketing no futuro: <strong><span data-live="contacts_total">' . count($contacts331) . '</span> contatos</strong> · <span data-live="contacts_subs">' . $contactsSub331 . '</span> assinantes · <span data-live="contacts_nonsubs">' . (count($contacts331) - $contactsSub331) . '</span> não assinantes. Nada apaga contato daqui.</p>';
if (!$contacts331) echo '<p>Nenhum contato ainda — o primeiro cadastro do site já entra aqui sozinho.</p>';
foreach ($contacts331 as $ct331) {
    $subTxt331 = !empty($ct331['is_sub'])
        ? ' · assinatura ativa até ' . date('d/m/Y', (int)$ct331['sub_until'])
        : ((int)($ct331['sub_until'] ?? 0) > 0 ? ' · assinatura vencida em ' . date('d/m/Y', (int)$ct331['sub_until']) : ' · ainda não assinou');
    echo '<p class="a296-row"><strong>' . e($ct331['phone']) . '</strong> ' . $convBadge330(!empty($ct331['is_sub'])) . '<span>' . e($ct331['origin_label']) . $subTxt331 . ' · na base desde ' . date('d/m/Y', (int)$ct331['first_at']) . '</span></p>';
}
echo '</div><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iChatIc . '</span><h2>Conversas</h2><span class="a296-pill a296-pill-r"><span data-live="convs_total">' . count($convs328) . '</span>' . (count($convs328) === 1 ? ' conversa' : ' conversas') . '</span></div>';
if (!$convs328) echo '<p>Nenhuma conversa ainda.</p>';
echo '<div class="a334-convlist">';
foreach ($convs328 as $cv) {
    // Nº 334: CARTÃO de conversa (não mais link corrido sublinhado):
    // avatar, nome + horário da última mensagem na mesma linha, selo
    // ASSINANTE/NÃO ASSINANTE, PRÉVIA da última mensagem (1 linha, com
    // quem falou) e rodapé curto com nº de mensagens e validade.
    $lastTxt = ''; $lastWho = '';
    if ($cv['last']) {
        $lastWho = in_array((string)$cv['last']['sender'], ['user', 'uphoto'], true) ? '' : 'Débora: ';
        $lastTxt = $cv['last']['sender'] === 'preview' ? '[Prévia 1 enviada]' : ($cv['last']['sender'] === 'preview2' ? '[Prévia 2 enviada]' : ($cv['last']['sender'] === 'uphoto' ? '[Foto enviada]' : ($cv['last']['sender'] === 'pay' || $cv['last']['sender'] === 'quick' ? '[botão enviado]' : mb_strimwidth((string)$cv['last']['body'], 0, 110, '…'))));
    }
    $la334 = (int)$cv['la'];
    $time334 = date('Y-m-d', $la334) === date('Y-m-d') ? date('H:i', $la334) : (date('Y-m-d', $la334) === date('Y-m-d', time() - 86400) ? 'Ontem' : date('d/m', $la334));
    // Nº 335 (desenho aprovado): cartão branco separado, avatar de
    // bonequinho em círculo rosa claro, nome + horário, selo da
    // categoria (verde ASSINANTE / rosa NÃO ASSINANTE), prévia da
    // última mensagem e total de mensagens com ícone de balãozinho.
    $ava335 = '<svg viewBox="0 0 24 24" width="26" height="26" fill="#c39dab" aria-hidden="true"><circle cx="12" cy="8" r="4.2"/><path d="M3.5 20.5c.8-4.3 4.2-6.4 8.5-6.4s7.7 2.1 8.5 6.4z"/></svg>';
    $chatIco335 = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8a6b76" stroke-width="2" aria-hidden="true"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5c-1.5 0-3-.4-4.2-1.1L3 20l1.1-5.3A8.5 8.5 0 1 1 21 11.5z"/></svg>';
    echo '<a class="a334-conv-card" href="' . e(site_url('admin/?tab=conversas&conv=' . urlencode($cv['ck']))) . '">'
       . '<span class="a334-conv-ava" aria-hidden="true">' . $ava335 . '</span>'
       . '<span class="a334-conv-main"><span class="a334-conv-top"><strong class="a334-conv-name">' . e($cv['label']) . '</strong><time class="a334-conv-time">' . e($time334) . '</time></span>'
       . '<span class="a334-conv-badge">' . $convBadge330(!empty($cv['is_sub'])) . '</span>'
       . '<span class="a334-conv-prev">' . e($lastWho . $lastTxt) . '</span>'
       . '<span class="a334-conv-meta">' . $chatIco335 . '<span>' . $cv['n'] . ($cv['n'] === 1 ? ' mensagem' : ' mensagens') . '</span></span></span></a>';
}
echo '</div></div>';
} // Nº 351: fim do modo LISTA — com conversa aberta, contatos e lista NÃO são renderizados.
// Nº 334: barra de AVALIAÇÃO embaixo de cada resposta da IA — joinha
// (marca acerto) e não gostei (abre o campo do motivo; salvar vira
// ensinamento ativo e a fala entra na lista que a IA nunca repete).
$fbBar334 = function (array $cm) use ($feedback334, $convSel): string {
    $mid = (int)$cm['id'];
    $f = $feedback334[$mid] ?? null;
    $act = e(site_url('admin/?tab=conversas&conv=' . urlencode($convSel) . '#conversa'));
    $hid = '<input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="message_id" value="' . $mid . '"><input type="hidden" name="conv" value="' . e($convSel) . '">';
    // Nº 335 (desenho aprovado): joinha e não gostei em ícones de
    // contorno embaixo de cada resposta dela; o não gostei abre o
    // cartão com o campo 'Por que você não gostou dessa resposta?'
    // e o botão rosa Salvar (salvar = nº 334: vira ensinamento).
    $upSvg = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 22V11L12 2.5c1.8 0 2.8 1.2 2.6 3L14.2 9H20a2 2 0 0 1 2 2.4l-1.2 8.1A2 2 0 0 1 18.8 21H7z"/><path d="M7 11H4a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1h3"/></svg>';
    $dnSvg = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2v11l-5 8.5c-1.8 0-2.8-1.2-2.6-3L10.8 15H4a2 2 0 0 1-2-2.4l1.2-8.1A2 2 0 0 1 5.2 3H17z"/><path d="M17 13h3a1 1 0 0 0 1-1V3a1 1 0 0 0-1-1h-3"/></svg>';
    $isUp = $f && ($f['rating'] ?? '') === 'up';
    $isDown = $f && ($f['rating'] ?? '') === 'down';
    $h = '<div class="a334-fb">';
    if ($isUp) $h .= '<span class="a334-fb-state a334-fb-up">Você marcou: resposta boa</span>';
    if ($isDown) $h .= '<span class="a334-fb-state a334-fb-down">Não gostei — já aprendido</span>' . ((string)($f['reason'] ?? '') !== '' ? '<span class="a334-fb-reason">Motivo: ' . e((string)$f['reason']) . '</span>' : '');
    $h .= '<span class="a334-fb-btns">'
       . '<form method="post" action="' . $act . '" class="a334-fb-form"><input type="hidden" name="action" value="msg_feedback_up">' . $hid . '<button type="submit" class="a334-fb-btn' . ($isUp ? ' a334-fb-on' : '') . '" title="Resposta boa — ela entende que acertou" aria-label="Joinha: resposta boa">' . $upSvg . '</button></form>'
       . '<details class="a334-fb-det"' . ($isDown ? ' open' : '') . '><summary class="a334-fb-btn' . ($isDown ? ' a334-fb-on a334-fb-on-down' : '') . '" title="Não gostei — escrever o motivo pra ela aprender" aria-label="Não gostei: escrever o motivo">' . $dnSvg . '</summary>'
       . '<form method="post" action="' . $act . '" class="a334-fb-form2"><input type="hidden" name="action" value="msg_feedback_down">' . $hid
       . '<textarea name="reason" rows="3" maxlength="600" required placeholder="Por que você não gostou dessa resposta?">' . e($isDown ? (string)$f['reason'] : '') . '</textarea>'
       . '<span class="a334-fb-saverow"><button type="submit" class="a334-fb-save">Salvar</button></span></form></details>'
       . '</span></div>';
    return $h;
};
if ($convDetail !== null) {
    // Nº 335 (dono, 27/12): CONVERSA ABERTA igual ao desenho aprovado —
    // cabeçalho com voltar, avatar, nome e selo da categoria; fundo rosa
    // claro; respostas DELA em balão branco à esquerda com o avatarzinho
    // dela ao lado; falas da PESSOA em balão verde à direita; horário ao
    // lado de cada balão; joinha/não gostei embaixo de cada resposta
    // dela (nº 334); rodapé SOMENTE LEITURA (só observação).
    $herAva335 = ($avatarF !== '' && is_file(__DIR__ . '/../uploads/' . $avatarF))
        ? '<img class="a335-herava-img" src="' . e(site_url('uploads/' . $avatarF)) . '" alt="" width="72" height="72">'
        : '<svg viewBox="0 0 24 24" width="18" height="18" fill="#fff" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
    $personAva335 = '<svg viewBox="0 0 24 24" width="30" height="30" fill="#c39dab" aria-hidden="true"><circle cx="12" cy="8" r="4.2"/><path d="M3.5 20.5c.8-4.3 4.2-6.4 8.5-6.4s7.7 2.1 8.5 6.4z"/></svg>';
    echo '<div class="a296-card a335-conv" id="conversa"><div class="a335-head">'
       . '<a class="a335-back" href="' . e(site_url('admin/?tab=conversas')) . '" aria-label="Voltar à lista de conversas"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg></a>'
       . '<span class="a335-headava" aria-hidden="true">' . $personAva335 . '</span>'
       . '<span class="a335-headmain"><span class="a335-headtop"><strong class="a335-headname">' . e($convDetailLabel !== '' ? $convDetailLabel : 'Conversa') . '</strong>' . $convBadge330($convDetailIsSub330) . '</span>'
       . '<span class="a335-headsub">Conversa' . ($convDetailIsSub330 && $convDetailSubUntil330 > 0 ? ' · assinatura ativa até ' . date('d/m/Y', $convDetailSubUntil330) : ($convDetailSubUntil330 > 0 ? ' · assinatura vencida em ' . date('d/m/Y', $convDetailSubUntil330) : '')) . '</span></span></div>'
       . '<div class="a329-thread a335-thread">';
    if (!$convDetail) echo '<p class="a329-empty">Nenhuma mensagem nesta conversa.</p>';
    $a329Day = '';
    foreach ($convDetail as $cm) {
        $sender329 = (string)$cm['sender'];
        $ts329 = (int)$cm['created_at'];
        $day329 = date('d/m/Y', $ts329);
        if ($day329 !== $a329Day) {
            $a329Day = $day329;
            $dayLbl335 = date('Y-m-d', $ts329) === date('Y-m-d') ? 'Hoje' : (date('Y-m-d', $ts329) === date('Y-m-d', time() - 86400) ? 'Ontem' : $day329);
            echo '<div class="a329-day"><span>' . e($dayLbl335) . '</span></div>';
        }
        $time329 = '<span class="a329-time">' . date('H:i', $ts329) . '</span>';
        if ($sender329 === 'user') {
            echo '<div class="a329-row a329-row-u"><div class="a329-bubble a329-bubble-u"><span class="a329-body">' . nl2br(e((string)$cm['body'])) . '</span></div>' . $time329 . '</div>';
        } elseif ($sender329 === 'uphoto') {
            $uf329 = basename((string)$cm['body']);
            $uImg329 = ($uf329 !== '' && is_file(__DIR__ . '/../uploads/' . $uf329)) ? '<img class="a329-img" src="' . e(site_url('uploads/' . $uf329)) . '" alt="Foto enviada pela pessoa" width="260" height="260" loading="lazy">' : '';
            echo '<div class="a329-row a329-row-u"><div class="a329-bubble a329-bubble-u"><span class="a329-tag">Foto enviada pela pessoa</span>' . $uImg329 . ($uImg329 === '' ? '<span class="a329-body">' . e($uf329) . '</span>' : '') . '</div>' . $time329 . '</div>';
        } elseif ($sender329 === 'teaser') {
            echo '<div class="a329-day"><span>Mensagem antiga (teaser) — não é exibida na conversa atual</span></div>';
        } else {
            $inner335 = '';
            if ($sender329 === 'preview' || $sender329 === 'preview2') {
                $pf329 = basename((string)$cm['body']);
                $pImg329 = ($pf329 !== '' && is_file(__DIR__ . '/../uploads/' . $pf329)) ? '<img class="a329-img" src="' . e(site_url('uploads/' . $pf329)) . '" alt="Foto da prévia enviada" width="260" height="260" loading="lazy">' : '';
                $pLabel329 = $sender329 === 'preview' ? 'Prévia 1 enviada' : 'Prévia 2 enviada (fechamento)';
                $inner335 = '<span class="a329-tag a329-tag-prev">' . $pLabel329 . '</span>' . $pImg329 . ($pImg329 === '' ? '<span class="a329-body">' . e($pf329) . '</span>' : '<span class="a329-file">' . e($pf329) . '</span>');
            } elseif ($sender329 === 'pay' || $sender329 === 'quick') {
                $parts329 = explode('|', (string)$cm['body'], 2);
                $bLabel329 = trim((string)($parts329[0] ?? ''));
                $bLink329 = trim((string)($parts329[1] ?? ''));
                $bTag329 = $sender329 === 'pay' ? 'Botão enviado' : 'Botão de resposta rápida enviado';
                $inner335 = '<span class="a329-tag">' . $bTag329 . '</span><span class="a329-btn">' . e($bLabel329 !== '' ? $bLabel329 : (string)$cm['body']) . '</span>' . ($bLink329 !== '' ? '<span class="a329-file">' . e($bLink329) . '</span>' : '');
            } else {
                $inner335 = '<span class="a329-body">' . nl2br(e((string)$cm['body'])) . '</span>';
            }
            echo '<div class="a335-dwrap"><div class="a329-row a329-row-d"><span class="a335-herava" aria-hidden="true">' . $herAva335 . '</span><div class="a329-bubble a329-bubble-d">' . $inner335 . '</div>' . $time329 . '</div>' . $fbBar334($cm) . '</div>';
        }
    }
    echo '</div><div class="a335-readonly"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg><span><strong>Somente leitura</strong><small>Conversa apenas para visualização</small></span></div></div>';
}

// Nº 351: inteligência e Ensinar só existem no modo LISTA — na página
// própria da conversa, a tela é só da conversa.
if (!$convPage351) {
// Nº 342: PAINEL DA INTELIGÊNCIA — ela aprende com tudo (Ensinar,
// joinha e não gostei), ACUMULA de todas as conversas e se autocorrige;
// este cartão mostra os números REAIS desse aprendizado e da
// autocorreção, com o botão de rodar a autocorreção na hora.
$sum342 = chat_learn_summary();
$lastHeal342 = (int)setting('self_heal_last', '0');
$lastFixes342 = trim(setting('self_heal_last_fixes', ''));
echo '<div class="a296-card a342-brain"><div class="a296-cardhead"><span class="a296-hico">' . $iSpark . '</span><h2>Inteligência da Débora — aprende e se melhora sozinha</h2></div>'
   . '<p class="hint">Ela não é um robô parado: <strong>tudo que você ensina e avalia entra na inteligência dela e muda as próximas conversas</strong>, acumulado de todas as conversas, sem esquecer. E o site <strong>se autocorrige sozinho</strong> nos erros que consegue resolver (verificação automática a cada hora), só chamando você no que só você resolve.</p>'
   . '<p>'
   . '<span class="a296-pill">' . (int)$sum342['teachings'] . ' aprendizados ativos</span> '
   . '<span class="a296-pill">' . (int)$sum342['falas'] . ' falas ensinadas</span> '
   . '<span class="a296-pill">' . (int)$sum342['acertos'] . ' jeitos aprovados (joinha)</span> '
   . '<span class="a296-pill">' . (int)$sum342['evitar'] . ' correções (não gostei)</span> '
   . '<span class="a296-pill">' . (int)$sum342['regras'] . ' regras de comportamento</span> '
   . '<span class="a296-pill">Aprendizado já usado ' . (int)$sum342['hits'] . 'x nas conversas</span> '
   . '<span class="a296-pill">' . (int)$sum342['autocorrect'] . ' respostas autocorrigidas</span> '
   . '<span class="a296-pill">' . (int)$sum342['selfheal'] . ' autocorreções do site</span>'
   . '</p>'
   . '<p class="hint">Origem do aprendizado: ' . (int)$sum342['from_dono'] . ' do Ensinar · ' . (int)$sum342['from_joinha'] . ' de joinhas · ' . (int)$sum342['from_naogostei'] . ' de não gostei'
   . ($sum342['last_learn_at'] ? ' · último aprendizado em ' . date('d/m H:i', (int)$sum342['last_learn_at']) : '')
   . ($lastHeal342 ? ' · última autocorreção automática em ' . date('d/m H:i', $lastHeal342) . ($lastFixes342 !== '' ? ' — corrigiu: ' . e($lastFixes342) : ' — nada pra corrigir') : '')
   . '</p>'
   . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="self_heal_now"><button class="a296-bigbtn" type="submit">Rodar autocorreção agora</button></form>';
if ($sum342['recent']) {
    echo '<p><strong>Últimos movimentos da inteligência</strong></p>';
    $kind342 = ['ensino' => 'Ensinou', 'joinha' => 'Joinha', 'correcao' => 'Correção', 'uso_aprendizado' => 'Usou aprendizado', 'autocorrecao' => 'Autocorreção da resposta', 'selfheal' => 'Autocorreção do site'];
    foreach ($sum342['recent'] as $ev342) echo '<div class="a328-rule"><p><strong>' . e($kind342[(string)$ev342['kind']] ?? (string)$ev342['kind']) . '</strong> <small>' . date('d/m H:i', (int)$ev342['created_at']) . '</small></p><p>' . e((string)$ev342['detail']) . '</p></div>';
}
echo '</div>';

echo '<div class="a296-card a328-teach"><div class="a296-cardhead"><span class="a296-hico">' . $iSpark . '</span><h2>Ensinar a Débora</h2></div>'
   . '<p class="hint">Escreva o que ela deve aprender e toque em <strong>Ensinar</strong>: o sistema <strong>analisa</strong> o que você escreveu (assunto, tipo e palavras-chave) e transforma numa <strong>regra de comportamento</strong> que a IA do chat passa a obedecer na hora — não é texto solto. Dicas do que funciona: uma fala pronta entre aspas vira a resposta dela quando aquele assunto aparecer (ex.: quando perguntarem do meu signo, responda "Sou sagitariana, amor, fogo puro…"); começar com "nunca" vira proibição nas respostas (ex.: nunca chame a pessoa de querido).</p>'
   . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="teach">'
   . '<label>O que a Débora deve aprender?<textarea name="teaching" maxlength="1000" rows="4" required placeholder="Escreva o ensinamento aqui…"></textarea></label>'
   . '<button class="a296-bigbtn">Ensinar</button></form>';
if (!$teachings328) echo '<p class="hint">Nenhum ensinamento ainda. O primeiro que você salvar já vale na próxima conversa.</p>';
foreach ($teachings328 as $t328) echo '<div class="a328-rule"><p><strong>' . e(ucfirst((string)$t328['category'])) . '</strong> <span class="a296-pill">' . e($t328['mode'] === 'fala' ? 'Fala ensinada' : ($t328['mode'] === 'evitar' ? 'Evitar' : ($t328['mode'] === 'acerto' ? 'Jeito aprovado (joinha)' . ((int)($t328['strength'] ?? 1) > 1 ? ' ×' . (int)$t328['strength'] : '') : 'Comportamento'))) . '</span> <small>' . date('d/m H:i', (int)$t328['created_at']) . '</small></p><p>' . e($t328['rule']) . '</p><p class="hint">Você escreveu: ' . e($t328['raw']) . '</p><form method="post" onsubmit="return confirm(\'Apagar este ensinamento? A IA para de usar essa regra.\')"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="teach_del"><input type="hidden" name="id" value="' . (int)$t328['id'] . '"><button class="a318-remove" type="submit">Apagar ensinamento</button></form></div>';
echo '</div></section>';
} else {
// Nº 351: modo página da conversa — fecha só a seção (o cartão da
// conversa já fechou a si mesmo no bloco do detalhe, nº 335).
echo '</section>';
}
// ---------- ABA SIMULADOR (nº 343: conversa de TESTE com a Débora) ----------
// O dono conversa COMO SE FOSSE um cliente, no mesmo estilo WhatsApp do
// site, e ela responde com a mesma inteligência (sim_handle_message /
// sim_reply, lib.php). Avaliar (joinha/não gostei) e Ensinar AQUI dentro
// usam as MESMAS tabelas do chat real (chat_teachings) — o aprendizado
// vale na hora pras conversas de verdade. As mensagens são TESTE
// (chat_sim_messages): fora da lista de conversas, das estatísticas e
// da base de WhatsApps; cadastro simulado não cria conta nem contato.
$simFbBar343 = function (array $cm) use ($simFeedback343): string {
    $mid = (int)$cm['id'];
    $f = $simFeedback343[$mid] ?? null;
    $act = e(site_url('admin/?tab=simulador#simulador'));
    $hid = '<input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="message_id" value="' . $mid . '">';
    $upSvg = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 22V11L12 2.5c1.8 0 2.8 1.2 2.6 3L14.2 9H20a2 2 0 0 1 2 2.4l-1.2 8.1A2 2 0 0 1 18.8 21H7z"/><path d="M7 11H4a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1h3"/></svg>';
    $dnSvg = '<svg viewBox="0 0 24 24" width="21" height="21" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 2v11l-5 8.5c-1.8 0-2.8-1.2-2.6-3L10.8 15H4a2 2 0 0 1-2-2.4l1.2-8.1A2 2 0 0 1 5.2 3H17z"/><path d="M17 13h3a1 1 0 0 0 1-1V3a1 1 0 0 0-1-1h-3"/></svg>';
    $isUp = $f && ($f['rating'] ?? '') === 'up';
    $isDown = $f && ($f['rating'] ?? '') === 'down';
    $h = '<div class="a334-fb">';
    if ($isUp) $h .= '<span class="a334-fb-state a334-fb-up">Você marcou: resposta boa (vale pro chat real)</span>';
    if ($isDown) $h .= '<span class="a334-fb-state a334-fb-down">Não gostei — já aprendido (vale pro chat real)</span>' . ((string)($f['reason'] ?? '') !== '' ? '<span class="a334-fb-reason">Motivo: ' . e((string)$f['reason']) . '</span>' : '');
    $h .= '<span class="a334-fb-btns">'
       . '<form method="post" action="' . $act . '" class="a334-fb-form"><input type="hidden" name="action" value="sim_feedback_up">' . $hid . '<button type="submit" class="a334-fb-btn' . ($isUp ? ' a334-fb-on' : '') . '" title="Resposta boa — ela aprende que acertou" aria-label="Joinha: resposta boa">' . $upSvg . '</button></form>'
       . '<details class="a334-fb-det"' . ($isDown ? ' open' : '') . '><summary class="a334-fb-btn' . ($isDown ? ' a334-fb-on a334-fb-on-down' : '') . '" title="Não gostei — escrever o motivo pra ela aprender" aria-label="Não gostei: escrever o motivo">' . $dnSvg . '</summary>'
       . '<form method="post" action="' . $act . '" class="a334-fb-form2"><input type="hidden" name="action" value="sim_feedback_down">' . $hid
       . '<label>Por que você não gostou dessa resposta?<textarea name="reason" rows="3" maxlength="600" required placeholder="Escreva o motivo — é isso que ela aprende…">' . e($isDown ? (string)$f['reason'] : '') . '</textarea></label>'
       . '<span class="a334-fb-saverow"><button type="submit" class="a334-fb-save">Salvar</button></span></form></details>'
       . '</span></div>';
    return $h;
};
// Nº 352 (dono, 27/12): a conversa do simulador vive numa CAIXA FIXA
// (.a352-simbox, CSS): cabeçalho dela e campo de digitar são flex:none
// e SÓ a área das mensagens (.a343-thread) rola por dentro da caixa —
// a tela do admin não se mexe junto. Mesmo princípio da casca fixa do
// chat real (nº 303).
echo '<section data-panel="simulador"><div class="a296-card a343-card" id="simulador"><div class="a296-cardhead"><span class="a296-hico">' . $iChatIc . '</span><h2>Simulador de conversa</h2><span class="a296-pill a343-testepill">TESTE</span></div>'
   . '<p class="hint">Converse com a Débora <strong>como se você fosse um cliente</strong>: ela responde com a <strong>mesma inteligência do site</strong> (mesmos ensinamentos, prévias, preço e roteiro de venda). Use pra testar e ensinar de forma consciente: <strong>avalie cada resposta</strong> (joinha/não gostei com o motivo) e use o <strong>Ensinar</strong> aqui embaixo — <strong>tudo que ela aprender neste simulador vale na hora pras conversas reais</strong>. Estas conversas são <strong>TESTE</strong>: não entram na lista de conversas, não contam nas estatísticas e não gravam WhatsApp na base de contatos; o cadastro que ela faz aqui dentro é só encenação, não cria conta de verdade.</p>'
   . '<div class="a352-simbox"><div class="a335-head a343-head"><span class="a335-headava" aria-hidden="true">' . (($avatarF !== '' && is_file(__DIR__ . '/../uploads/' . $avatarF)) ? '<img class="a335-herava-img" src="' . e(site_url('uploads/' . $avatarF)) . '" alt="" width="72" height="72">' : '<span class="a343-mono">DL</span>') . '</span>'
   . '<span class="a335-headmain"><span class="a335-headtop"><strong class="a335-headname">Débora Lins</strong><span class="a330-badge a330-badge-no">TESTE</span></span><span class="a335-headsub">online · você está falando como cliente</span></span>'
   . '<form method="post" class="a343-reset" onsubmit="return confirm(\'Começar uma conversa de teste nova, do zero? As mensagens deste teste somem; o que ela já aprendeu fica.\')"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="sim_reset"><button type="submit" class="a296-mini">Nova conversa</button></form></div>'
   . '<div class="a329-thread a335-thread a343-thread">';
if (!$simMsgs343) echo '<div class="a329-day"><span>Nenhuma mensagem ainda — escreva a primeira aqui embaixo, como um cliente escreveria</span></div>';
$simDay343 = '';
foreach ($simMsgs343 as $sm343) {
    $sender343 = (string)$sm343['sender'];
    $ts343 = (int)$sm343['created_at'];
    $day343 = date('d/m/Y', $ts343);
    if ($day343 !== $simDay343) {
        $simDay343 = $day343;
        $dayLbl343 = date('Y-m-d', $ts343) === date('Y-m-d') ? 'Hoje' : (date('Y-m-d', $ts343) === date('Y-m-d', time() - 86400) ? 'Ontem' : $day343);
        echo '<div class="a329-day"><span>' . e($dayLbl343) . '</span></div>';
    }
    $time343 = '<span class="a329-time">' . date('H:i', $ts343) . '</span>';
    if ($sender343 === 'user') {
        echo '<div class="a329-row a329-row-u"><div class="a329-bubble a329-bubble-u"><span class="a329-body">' . nl2br(e((string)$sm343['body'])) . '</span></div>' . $time343 . '</div>';
    } else {
        $inner343 = '';
        if ($sender343 === 'preview' || $sender343 === 'preview2') {
            $pf343 = basename((string)$sm343['body']);
            $pImg343 = ($pf343 !== '' && is_file(__DIR__ . '/../uploads/' . $pf343)) ? '<img class="a329-img" src="' . e(site_url('uploads/' . $pf343)) . '" alt="Foto da prévia enviada" width="260" height="260" loading="lazy">' : '';
            $inner343 = '<span class="a329-tag a329-tag-prev">' . ($sender343 === 'preview' ? 'Prévia 1 enviada' : 'Prévia 2 enviada (fechamento)') . '</span>' . $pImg343 . ($pImg343 === '' ? '<span class="a329-body">' . e($pf343) . '</span>' : '<span class="a329-file">' . e($pf343) . '</span>');
        } elseif ($sender343 === 'pay' || $sender343 === 'quick') {
            $parts343 = explode('|', (string)$sm343['body'], 2);
            $bLabel343 = trim((string)($parts343[0] ?? ''));
            $inner343 = '<span class="a329-tag">' . ($sender343 === 'pay' ? 'Botão enviado (TESTE — não leva a lugar nenhum)' : 'Botão de resposta rápida enviado') . '</span><span class="a329-btn a343-btn-off" aria-disabled="true">' . e($bLabel343 !== '' ? $bLabel343 : (string)$sm343['body']) . '</span>';
        } else {
            $inner343 = '<span class="a329-body">' . nl2br(e((string)$sm343['body'])) . '</span>';
        }
        $herAva343 = ($avatarF !== '' && is_file(__DIR__ . '/../uploads/' . $avatarF))
            ? '<img class="a335-herava-img" src="' . e(site_url('uploads/' . $avatarF)) . '" alt="" width="72" height="72">'
            : '<svg viewBox="0 0 24 24" width="18" height="18" fill="#fff" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
        // Avaliação (nº 334) só nas FALAS dela: prévia/botão não são fala.
        $fb343 = in_array($sender343, ['debora'], true) ? $simFbBar343($sm343) : '';
        echo '<div class="a335-dwrap"><div class="a329-row a329-row-d"><span class="a335-herava" aria-hidden="true">' . $herAva343 . '</span><div class="a329-bubble a329-bubble-d">' . $inner343 . '</div>' . $time343 . '</div>' . $fb343 . '</div>';
    }
}
$simStep343 = (string)($_SESSION['sim_step'] ?? '');
$simPh343 = $simStep343 === 'ask_password' ? 'Crie sua senha nova do site' : ($simStep343 === 'ask_phone' ? 'Seu WhatsApp com DDD' : 'Mensagem como cliente…');
echo '</div>'
   . '<form method="post" action="' . e(site_url('admin/?tab=simulador#simulador')) . '" class="a343-composer"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="sim_send">'
   . '<label class="a343-composer-label" for="simMsg">Escreva como cliente e ela responde na hora</label>'
   . '<div class="a343-composer-row"><textarea id="simMsg" name="sim_msg" rows="2" maxlength="1000" required placeholder="' . e($simPh343) . '"></textarea><button type="submit" class="a343-send">Enviar</button></div></form></div>'
   . '<p class="hint">Dica de teste: peça pra ver foto, pergunte o preço, pergunte "que senha é essa?" no meio do cadastro e tente uma objeção ("vou pensar", "tá caro") — é o mesmo caminho que o cliente de verdade faz.</p>'
   . '</div>'
   . '<div class="a296-card a328-teach"><div class="a296-cardhead"><span class="a296-hico">' . $iSpark . '</span><h2>Ensinar a Débora (pelo simulador)</h2></div>'
   . '<p class="hint">O mesmo <strong>Ensinar</strong> da aba Conversas (nº 328), aqui dentro do simulador: escreva o ensinamento, ele é <strong>analisado</strong> (assunto, tipo e palavras-chave), vira <strong>regra ativa</strong> e passa a valer <strong>na hora</strong> — neste simulador e nas conversas reais. Fala pronta entre aspas vira a resposta dela naquele assunto; começar com "nunca" vira proibição nas respostas.</p>'
   . '<form method="post" action="' . e(site_url('admin/?tab=simulador#simulador')) . '"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="teach">'
   . '<label>O que a Débora deve aprender?<textarea name="teaching" maxlength="1000" rows="4" required placeholder="Escreva o ensinamento aqui…"></textarea></label>'
   . '<button class="a296-bigbtn">Ensinar</button></form>'
   . '<p class="hint">Os ensinamentos ativos e o painel da inteligência ficam na aba Conversas — tudo que você ensinar aqui aparece lá também, porque é a mesma inteligência.</p>'
   . '</div></section>';

// ---------- ABA PÁGINAS (nº 357, ajustada pelo nº 358): páginas de funil ----------
// Área própria pra gerenciar as páginas de funil. A primeira é a
// Página Presentinho, com o link final pra ele mandar no Messenger.
// Nº 358 (dono, 28/12): as fotos NÃO são mais escolhidas aqui — são
// SEMPRE as duas últimas imagens postadas na Página dela no Facebook
// (Débora Domingos), sincronizadas sozinhas pelo site. Aqui ele só
// ACOMPANHA o par atual sincronizado (miniaturas + de quando são),
// cola o token da Página (uma vez, fica só no servidor) e pode forçar
// a sincronização na hora.
$giftPair358 = gift_fb_sync(); // sincroniza se passou da trava de 10 min
$giftCount = 0; foreach ($giftPair358 as $gp358) if (($gp358['file'] ?? '') !== '') $giftCount++;
$giftFbStatus = setting('presentinho_fb_status', '');
$giftFbLast = (int)setting('presentinho_fb_last_sync', '0');
$giftSlot = function (string $title, array $slot) {
    $file = (string)($slot['file'] ?? ''); $ts = (int)($slot['date'] ?? 0); $isFb = !empty($slot['fb']);
    $html = '<div class="a318-slot"><h3 class="a318-slot-t">' . $title . '</h3>';
    if ($file !== '') {
        $html .= '<p class="a318-thumb"><img class="admin-preview-img a318-img" src="' . e(site_url('uploads/' . $file) . ($ts > 0 ? '?v=' . $ts : '')) . '" alt="' . e($title) . ' atual" width="220" height="220" loading="lazy"></p>'
              . '<p class="hint a318-cur">' . ($isFb ? 'Veio da Página do Facebook' : 'Reserva antiga (some na primeira sincronização)') . ($ts > 0 ? ' — postada em <strong>' . date('d/m/Y \à\s H:i', $ts) . '</strong>' : '') . '. É ESSA foto que o Presentinho mostra (borrada até o toque).</p>';
    } else {
        $html .= '<p class="a318-empty">Nenhuma foto sincronizada ainda neste lugar.</p><p class="hint">Assim que a Página do Facebook tiver imagens postadas e a sincronização rodar, ela aparece aqui sozinha.</p>';
    }
    return $html . '</div>';
};
$giftUrl = divulgacao_link('presentinho');
$siteDivulgacaoUrl = divulgacao_link('');
echo '<section data-panel="paginas"><div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iPage . '</span><h2>Páginas de funil</h2><span class="a296-pill a296-pill-r">1 página</span></div>'
   . '<p class="hint">Páginas soltas do site, feitas pra receber quem chega de fora (Messenger, comentários) e levar pro perfil. Pegue o link de cada uma aqui.</p>'
   . '<p class="hint"><strong>Link de divulgação do site (nº 360):</strong> é sempre o endereço <strong>direto</strong> do site, <strong>sem encurtador</strong> (nada de l1nq — ele escondia o destino da pessoa):</p>'
   . '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:4px 0 10px"><code id="siteLink360" style="font-size:15px;word-break:break-all;background:#fff0f6;border:1px solid #f8bbd0;border-radius:10px;padding:9px 12px">' . e($siteDivulgacaoUrl) . '</code>'
   . '<button type="button" class="a296-mini" id="siteCopy360">Copiar link</button>'
   . '<a class="a296-mini" style="text-decoration:none" href="' . e($siteDivulgacaoUrl) . '" target="_blank" rel="noopener">Abrir site &rsaquo;</a></p>'
   . '<script>(function(){var b=document.getElementById("siteCopy360"),c=document.getElementById("siteLink360");if(!b||!c)return;b.addEventListener("click",function(){var t=c.textContent.trim();function done(){b.textContent="Link copiado!";setTimeout(function(){b.textContent="Copiar link"},2000);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){done();});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy")}catch(e){}ta.remove();done();}});})();</script></div>'
   . '<div class="a296-card"><div class="a296-cardhead"><span class="a296-hico">' . $iGift . '</span><h2>Página Presentinho</h2><span class="a296-pill">' . $giftCount . ' de 2 fotos</span></div>'
   . '<p class="hint">A página abre com “Seu presentinho foi entregue” e as duas fotos borradas. A pessoa toca numa foto pra revelar, tem <strong>30 segundos</strong> pra olhar e as fotos borram e trancam de novo. Embaixo, o botão <strong>“Vem ver tudo agora”</strong> leva pro perfil dela, onde ela assina e paga pelo fluxo normal.</p>'
   . '<p class="hint"><strong>De onde vêm as fotos (regra nova, nº 358):</strong> as duas fotos são <strong>sempre as duas últimas imagens postadas na Página dela no Facebook (Débora Domingos)</strong>. Postou imagem nova na Página, o par atualiza junto, sozinho — você não escolhe nem envia foto aqui. Abaixo está o <strong>par atual sincronizado</strong>, só pra você acompanhar.</p>'
   . '<p class="hint"><strong>Link pra mandar no Messenger:</strong> endereço <strong>direto</strong> desta página no domínio do site, <strong>sem encurtador</strong> (nº 360):</p>'
   . '<p style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:4px 0 10px"><code id="giftLink357" style="font-size:15px;word-break:break-all;background:#fff0f6;border:1px solid #f8bbd0;border-radius:10px;padding:9px 12px">' . e($giftUrl) . '</code>'
   . '<button type="button" class="a296-mini" id="giftCopy357">Copiar link</button>'
   . '<a class="a296-mini" style="text-decoration:none" href="' . e($giftUrl) . '" target="_blank" rel="noopener">Abrir página &rsaquo;</a></p>'
   . '<div class="a318-grid">'
   . $giftSlot('Foto 1 — a mais recente da Página', $giftPair358[0] ?? ['file' => '', 'date' => 0, 'fb' => false])
   . $giftSlot('Foto 2 — a segunda mais recente da Página', $giftPair358[1] ?? ['file' => '', 'date' => 0, 'fb' => false])
   . '</div>';
if (!fb_configured()) {
    echo '<p class="err">Sincronização AINDA NÃO ligada: falta o token de acesso da Página do Facebook. Sem ele, o site não consegue ler as imagens da Página e o Presentinho continua com o par anterior. Cole o token no campo abaixo (uma vez só) — ele fica guardado <strong>só no servidor</strong>, nunca no GitHub nem em tela (depois de salvo, aparece só mascarado).</p>';
} elseif ($giftFbStatus === 'ok') {
    echo '<p class="hint">Sincronização <strong>funcionando</strong>' . ($giftFbLast > 0 ? ' — última atualização em ' . date('d/m/Y \à\s H:i', $giftFbLast) : '') . '. Postou imagem nova na Página, o par troca sozinho em poucos minutos (na abertura da página e na conferência horária do site).</p>';
} elseif ($giftFbStatus === 'poucas_fotos') {
    echo '<p class="err">A Página do Facebook ainda não tem 2 imagens postadas — o Presentinho precisa de duas. Poste pelo menos 2 imagens na Página Débora Domingos e sincronize de novo.</p>';
} elseif ($giftFbStatus === 'erro') {
    echo '<p class="err">A última consulta ao Facebook falhou (' . e(setting('presentinho_fb_error', 'sem detalhe')) . '). O par anterior continua valendo no Presentinho. Se o token da Página venceu, cole um novo no campo abaixo.</p>';
}
echo '<form method="post" style="margin-top:10px"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="funnel_fb_sync"><button class="a296-bigbtn">Sincronizar agora com o Facebook</button></form>'
   . '<form method="post" style="margin-top:14px"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="funnel_fb_token">'
   . '<h3>Token de acesso da Página (Débora Domingos)</h3>'
   . '<p class="hint">' . (fb_configured() ? 'Status: token SALVO no servidor — ' . e(livepix_mask(fb_page_token())) . ' (mascarado de propósito: a chave inteira nunca aparece em tela). Pra trocar, cole o token novo e salve; deixar vazio mantém o que está salvo.' : 'Status: token AINDA NÃO salvo. É o token de acesso da Página (permissão de leitura do conteúdo da Página), gerado no Graph API Explorer / Meta for Developers pra Página Débora Domingos.') . '</p>'
   . '<label>Token da Página<input type="password" name="fb_page_token" value="" autocomplete="off" placeholder="' . (fb_configured() ? 'Já salvo — deixe vazio pra manter' : 'Cole aqui o token de acesso da Página') . '"></label>'
   . '<button class="a296-bigbtn">Salvar token e sincronizar</button></form>'
   . '</div>'
   . '<script>(function(){var b=document.getElementById("giftCopy357"),c=document.getElementById("giftLink357");if(!b||!c)return;b.addEventListener("click",function(){var t=c.textContent.trim();function done(){b.textContent="Link copiado!";setTimeout(function(){b.textContent="Copiar link"},2000);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){done();});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy")}catch(e){}ta.remove();done();}});})();</script>'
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
   . '<p class="hint"><strong>Pagamento (nº 319/320/325/326): cobrança pela API do LivePix, valor travado no preço do admin. REGRA PERMANENTE (nº 326): mudou o preço aqui, cobrança, botão de assinar, página de vendas, checkout, termos/FAQ e as falas da conversa acompanham sozinhos — nenhum preço fica fixo no código; o mesmo vale pros preços dos itens do Exclusivo.</strong> ' . (livepix_configured() ? 'API ligada: cada compra cria a cobrança com o valor ATUAL do plano salvo aqui no admin (ou do preço do item do Exclusivo) amarrada ao pedido da pessoa, e ela paga nessa cobrança, sem poder mudar o valor. Mudou o preço aqui, as próximas cobranças já saem com o valor novo.' : 'API NÃO ligada: cole abaixo o Client ID e o Client Secret do app “Site Débora Lins” do LivePix — eles ficam guardados SÓ no servidor deste site, nunca no GitHub nem no chat.') . '</p>'
   . '<h3>Chaves do app do LivePix (Site Débora Lins)</h3>'
   . '<p class="hint">' . (livepix_configured() ? 'Status (nº 327): chaves SALVAS no servidor — Client ID ' . e(livepix_mask(livepix_client_id())) . ' · Client Secret ' . e(livepix_mask(livepix_client_secret())) . '. Mascarado de propósito: depois de salva, a chave inteira nunca aparece em tela nenhuma. Pra trocar, cole a chave nova no campo e salve; deixar o campo vazio mantém a que está salva.' : 'Status (nº 327): chaves AINDA NÃO salvas — sem elas o site NÃO vende. Cole o Client ID e o Client Secret do app “Site Débora Lins” nos campos abaixo e clique em Salvar configurações.') . '</p>'
   . '<label>Client ID<input type="password" name="livepix_client_id" value="" autocomplete="off" placeholder="' . (livepix_client_id() !== '' ? 'Já salvo (' . e(livepix_mask(livepix_client_id())) . ') — deixe vazio pra manter' : 'Client ID do app no LivePix') . '"></label>'
   . '<label>Client Secret<input type="password" name="livepix_client_secret" value="" autocomplete="new-password" placeholder="' . (livepix_client_secret() !== '' ? 'Já salvo (' . e(livepix_mask(livepix_client_secret())) . ') — deixe vazio pra manter' : 'Client Secret do app no LivePix') . '"></label>'
   . '<label>Segredo do webhook (se você criou um no LivePix)<input type="password" name="livepix_webhook_secret" value="" autocomplete="new-password" placeholder="' . ((trim((string)(cfg()['livepix_webhook_secret'] ?? '')) !== '' || trim(setting('livepix_webhook_secret', '')) !== '') ? 'Já salvo — deixe vazio pra manter' : 'Opcional') . '"></label>'
   . '<p class="hint">O app precisa ter permissão de pagamentos (ler e criar cobranças). Se a cobrança falhar, o motivo exato da API fica no “Registro de pagamentos” aqui embaixo. Trocar as chaves vale na hora: o token antigo é apagado e a próxima compra já usa as novas.</p>'
   . '<p class="hint">A página genérica do LivePix (valor livre) não é mais usada pra vender. Só o pagamento confirmado DAQUELA cobrança e DAQUELE valor libera o período do plano atual; outro valor não libera nada. Evento de assinatura do LivePix é ignorado pelo webhook.</p>'
   . '<p class="hint">Endereço do aviso automático (webhook), para cadastrar no provedor: <code>' . e(site_url('webhook-livepix.php')) . '</code></p>'
   . '<h3>Lembrete de vencimento no WhatsApp (3 dias antes e no dia)</h3>'
   . '<label class="chk"><input type="checkbox" name="wa_reminders" value="1" ' . (setting('wa_reminders', '1') === '1' ? 'checked' : '') . '> Lembretes ligados</label>'
   . '<label>Número do chip WhatsApp (o que o dono vai providenciar)<input type="tel" name="wa_chip" value="' . e(setting('wa_chip', '')) . '" placeholder="85 99999-9999"></label>'
   . '<label>Endereço (URL) da API desse chip<input type="url" name="wa_api_url" value="' . e(setting('wa_api_url', '')) . '" placeholder="https://.../send"></label>'
   . '<label>Token da API do chip<input type="password" name="wa_api_token" value="' . e(setting('wa_api_token', '')) . '" autocomplete="off"></label>'
   . '<p class="hint">Sem a URL da API preenchida, os lembretes ficam registrados como “na fila” — nada é fingido como enviado. Endereço do cron dos lembretes: <code>' . e(site_url('lembretes.php?key=' . setting('reminder_key', ''))) . '</code> (rodar 1x ao dia).</p>'
   . '<label class="chk"><input type="checkbox" name="chat_enabled" value="1" ' . (setting('chat_enabled', '1') === '1' ? 'checked' : '') . '> Bate-papo com a Débora ligado</label>'
   . '<label>Tom do bate-papo<select name="chat_tone"><option value="provocante">Provocante</option><option value="carinhosa">Carinhosa</option><option value="direta">Direta</option></select></label>'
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
echo '<script>var toneSel=document.querySelector("select[name=chat_tone]");if(toneSel)toneSel.value="' . e(setting('chat_tone', 'provocante')) . '";'
   . '(function(){var tabs=document.querySelectorAll(".a296-tab"),panels=document.querySelectorAll("[data-panel]");'
   . 'function show(name){tabs.forEach(function(b){b.classList.toggle("on",b.getAttribute("data-atab")===name)});'
   . 'panels.forEach(function(s){s.style.display=(s.getAttribute("data-panel")===name)?"":"none"});'
   . 'if(name==="simulador"){var st352=document.querySelector(".a352-simbox .a343-thread");if(st352)st352.scrollTop=st352.scrollHeight;}'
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
