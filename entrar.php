<?php
require __DIR__ . '/lib.php';
$err = '';
// Nº 300: retorno pós-login validado (ex.: voltar pra gerar o Pix).
$next = safe_next_path((string)($_POST['next'] ?? $_GET['next'] ?? ''));
// Nº 301: entrar é caminho do perfil/vendas — +18 (idade.php) antes, com
// o retorno de pagamento preservado dentro do destino da confirmação.
if (!age_confirmed()) { header('Location: ' . age_gate_url('entrar.php' . ($next !== '' ? '?next=' . urlencode($next) : ''))); exit; }
$afterLogin = site_url($next !== '' ? $next : '');
// Já logado e com destino de pagamento: vai direto, sem ver o login de novo.
if ($next !== '' && current_user()) { header('Location: ' . $afterLogin); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
    $pass = (string)($_POST['pass'] ?? '');
    $mode = $_POST['mode'] ?? 'login';
    if ($mode === 'register') {
        if (strlen($phone) < 10 || strlen($phone) > 13) $err = 'Confira o número de celular (com DDD).';
        elseif (strlen($pass) < 6) $err = 'A senha precisa de pelo menos 6 caracteres.';
        else {
            $st = db()->prepare("SELECT id FROM users WHERE phone=?"); $st->execute([$phone]);
            if ($st->fetchColumn()) $err = 'Este WhatsApp já tem conta. Toque em Entrar.';
            else {
                $isTest = ($phone === '85991886568') ? 1 : 0;
                db()->prepare("INSERT INTO users (phone, pass_hash, is_test, created_at) VALUES (?,?,?,?)")
                    ->execute([$phone, password_hash($pass, PASSWORD_DEFAULT), $isTest, time()]);
                $newUid = (int)db()->lastInsertId();
                contact_save($phone, 'login', $newUid); // nº 331: WhatsApp guardado pra sempre na base de contatos
                // Nº 323: cadastro novo cai na hora no sininho do dono
                // (e alimenta o vigia da Central nº 249).
                notify_new_registration(['id' => $newUid, 'phone' => $phone, 'is_owner' => 0, 'is_test' => $isTest, 'created_at' => time()]);
                login_user($newUid);
                header('Location: ' . $afterLogin); exit;
            }
        }
    } else {
        // Nº 332 (dono, 27/12): entrar SEM rejeição — entrar e criar conta
        // viraram uma coisa só. Número que NÃO existe no sistema NÃO é
        // rejeitado: a conta é criada na hora com aquele WhatsApp e aquela
        // senha e a pessoa já entra logada (sem erro de 'conta não
        // encontrada'). Número que JÁ tem conta confere a senha normalmente:
        // senha errada continua barrando (com a trava de tentativas).
        $st = db()->prepare("SELECT * FROM users WHERE phone=?"); $st->execute([$phone]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        if (!$u) {
            if (strlen($phone) < 10 || strlen($phone) > 13) $err = 'Confira o número de celular (com DDD).';
            elseif (strlen($pass) < 6) $err = 'A senha precisa de pelo menos 6 caracteres.';
            else {
                $isTest = ($phone === '85991886568') ? 1 : 0;
                db()->prepare("INSERT INTO users (phone, pass_hash, is_test, created_at) VALUES (?,?,?,?)")
                    ->execute([$phone, password_hash($pass, PASSWORD_DEFAULT), $isTest, time()]);
                $newUid = (int)db()->lastInsertId();
                db()->prepare("DELETE FROM login_attempts WHERE phone=?")->execute([$phone]);
                contact_save($phone, 'login', $newUid); // nº 331: WhatsApp guardado pra sempre na base de contatos
                // Nº 323: cadastro novo (criado pelo entrar) cai na hora no sininho do dono.
                notify_new_registration(['id' => $newUid, 'phone' => $phone, 'is_owner' => 0, 'is_test' => $isTest, 'created_at' => time()]);
                login_user($newUid);
                header('Location: ' . $afterLogin); exit;
            }
        } else {
            $st = db()->prepare("SELECT * FROM login_attempts WHERE phone=?"); $st->execute([$phone]);
            $att = $st->fetch(PDO::FETCH_ASSOC);
            if ($att && (int)$att['locked_until'] > time()) $err = 'Muitas tentativas. Aguarde alguns minutos e tente de novo.';
            elseif (password_verify($pass, $u['pass_hash'])) {
                db()->prepare("DELETE FROM login_attempts WHERE phone=?")->execute([$phone]);
                login_user((int)$u['id']);
                header('Location: ' . $afterLogin); exit;
            } else {
                $tries = $att ? (int)$att['tries'] + 1 : 1;
                $lock = $tries >= 5 ? time() + 900 : 0;
                db()->prepare("INSERT INTO login_attempts (phone, tries, locked_until) VALUES (?,?,?) ON CONFLICT(phone) DO UPDATE SET tries=excluded.tries, locked_until=excluded.locked_until")
                    ->execute([$phone, $tries, $lock]);
                $err = 'WhatsApp ou senha não conferem. Confira e tente de novo.';
            }
        }
    }
}
track_page('entrar'); // nº 377: página sem rastreio nenhum — entrada + visualização contam a partir de agora
head('Entrar — Débora Lins', 'Entre ou crie sua conta com seu celular para assinar o perfil da Débora Lins.', 'entrar.php');
// Nº 333 (dono, 27/12): página ENTRAR nova, idêntica ao desenho aprovado
// (files/design-mockups/debora-design-entrar.webp): capa degradê com a
// capa real do perfil, foto dela redonda no centro, nome com selo de
// verificado, @deboralins, chamada, cartão branco com os 3 passos,
// campos grandes de WhatsApp e Senha e botão Entrar em toda a largura.
// O comportamento continua o do nº 332: número novo cria a conta na hora.
$mode = $_POST['mode'] ?? $_GET['m'] ?? 'login';
$coverFile = setting('cover_file');
$avatarFile = setting('avatar_file');
$coverStyle = $coverFile
    ? ' style="background-image:linear-gradient(135deg,rgba(247,37,127,.72),rgba(227,0,106,.62) 55%,rgba(164,19,92,.78)),url(' . e(site_url('uploads/' . $coverFile)) . ')"'
    : '';
$icoPhone = '<svg viewBox="0 0 24 24" width="26" height="26" fill="#25d366" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"/></svg>';
$icoChat = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#e3006a" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>';
$icoLock = '<svg viewBox="0 0 24 24" width="21" height="21" fill="#e3006a" aria-hidden="true"><path d="M18 8h-1V6c0-2.76-2.24-5-5-5S7 3.24 7 6v2H6c-1.1 0-2 .9-2 2v10c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V10c0-1.1-.9-2-2-2zm-6 9c-1.1 0-2-.9-2-2s.9-2 2-2 2 .9 2 2-.9 2-2 2zm3.1-9H8.9V6c0-1.71 1.39-3.1 3.1-3.1 1.71 0 3.1 1.39 3.1 3.1v2z"/></svg>';
$icoCheck = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#e3006a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 12.5l5 5L19.5 7"/></svg>';
$icoSeal = '<span class="login-seal" aria-label="Perfil verificado"><svg viewBox="0 0 24 24" width="26" height="26" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="#e3006a"/><path d="M8 12.5l2.7 2.7L16.3 9.4" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
$icoHeart = '<svg viewBox="0 0 24 24" width="20" height="20" fill="#f7257f" aria-hidden="true"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z"/></svg>';
$icoEye = '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="#e3006a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3" fill="#e3006a" stroke="none"/></svg>';
$icoShield = '<svg viewBox="0 0 24 24" width="19" height="19" fill="#c99aac" aria-hidden="true"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-1.5 15.6l-3.2-3.2 1.4-1.4 1.8 1.8 4.3-4.3 1.4 1.4-5.7 5.7z"/></svg>';
echo '<main class="loginpage">'
   . '<div class="login-cover"' . $coverStyle . ' role="img" aria-label="Capa do perfil da Débora Lins"></div>'
   . '<div class="login-avatar" ' . ($avatarFile ? 'style="background-image:url(' . e(site_url('uploads/' . $avatarFile)) . ')"' : '') . '>' . ($avatarFile ? '' : 'DL') . '</div>'
   . '<h1 class="login-name">Débora Lins ' . $icoSeal . '</h1>'
   . '<p class="login-handle">@deboralins</p>'
   . '<h2 class="login-headline">Entre pra ver tudo<br>de <span class="pink">pertinho</span><span class="heart">' . $icoHeart . '</span></h2>'
   . '<div class="login-steps" aria-label="Como entrar">'
   . '<div class="login-step"><span class="login-num">1</span><p>Coloque seu WhatsApp</p><span class="login-ico">' . $icoChat . '</span></div>'
   . '<div class="login-step"><span class="login-num">2</span><p>Crie uma senha</p><span class="login-ico">' . $icoLock . '</span></div>'
   . '<div class="login-step"><span class="login-num">3</span><p>Pronto! Você já entra e vê tudo</p><span class="login-ico">' . $icoCheck . '</span></div>'
   . '</div>';
// Nº 300 + Nº 376: veio do botão de pagar — explica em uma linha o porquê
// da conta e que, feito o cadastro, o Pix vem direto, sem voltar pra página.
if ($next !== '') echo '<p class="login-hint-next">Falta só entrar ou criar sua conta (WhatsApp e senha) pra gerar o Pix. Depois você vai direto pro Pix, sem precisar clicar de novo — é na sua conta que o acesso é liberado.</p>';
if ($err) echo '<p class="err">' . e($err) . '</p>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="hidden" name="mode" value="' . e($mode) . '">'
   . ($next !== '' ? '<input type="hidden" name="next" value="' . e($next) . '">' : '')
   . '<label class="login-field"><span class="login-label">Seu WhatsApp (com DDD)</span><span class="login-input"><span class="login-wa">' . $icoPhone . '</span><input type="tel" name="phone" required autocomplete="tel" inputmode="numeric" maxlength="15" placeholder="(85) 99999-9999"></span></label>'
   . '<label class="login-field"><span class="login-label">Sua senha</span><span class="login-input"><input type="password" name="pass" id="loginPass" required autocomplete="' . ($mode === 'register' ? 'new-password' : 'current-password') . '"><button type="button" class="login-eye" id="loginEye" aria-label="Mostrar ou esconder a senha">' . $icoEye . '</button></span></label>'
   . '<button class="login-btn">' . ($mode === 'register' ? 'Criar minha conta' : 'Entrar') . '<span class="arrow" aria-hidden="true"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#fff" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h15M13 5.5L19.5 12 13 18.5"/></svg></span></button></form>'
   . '<script>(function(){var b=document.getElementById("loginEye"),i=document.getElementById("loginPass");if(b&&i){b.addEventListener("click",function(){i.type=(i.type==="password")?"text":"password";i.focus()})}})();</script>'
   . '<p class="login-note">' . $icoHeart . '<span>Ainda não tem conta? É só entrar com seu número e criar uma senha: <strong>sua conta nasce na hora.</strong></span></p>'
   . '<p class="login-stay">' . $icoShield . '<span>Você fica conectado neste aparelho, sem digitar a senha toda vez.</span></p>'
   . '</main>';
foot();
