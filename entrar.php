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
head('Entrar — Débora Lins', 'Entre ou crie sua conta com seu celular para assinar o perfil da Débora Lins.');
$mode = $_POST['mode'] ?? $_GET['m'] ?? 'login';
$loginLink = site_url('entrar.php' . ($next !== '' ? '?next=' . urlencode($next) : ''));
$registerLink = site_url('entrar.php?m=register' . ($next !== '' ? '&next=' . urlencode($next) : ''));
echo '<main class="auth"><h1>' . ($mode === 'register' ? 'Criar conta' : 'Entrar') . '</h1>';
// Nº 300: veio do botão de gerar o Pix — explica em uma linha o porquê da conta.
if ($next !== '') echo '<p class="hint">Falta só entrar ou criar sua conta (WhatsApp e senha) pra gerar o Pix. Depois você volta direto pra pagar — é na sua conta que o acesso é liberado.</p>';
if ($err) echo '<p class="err">' . e($err) . '</p>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="hidden" name="mode" value="' . e($mode) . '">'
   . ($next !== '' ? '<input type="hidden" name="next" value="' . e($next) . '">' : '')
   . '<label>WhatsApp (com DDD)<input type="tel" name="phone" required autocomplete="tel" inputmode="tel" placeholder="85 99999-9999"></label>'
   . '<label>Senha<input type="password" name="pass" required autocomplete="' . ($mode === 'register' ? 'new-password' : 'current-password') . '"></label>'
   . '<button class="btn-main">' . ($mode === 'register' ? 'Criar minha conta' : 'Entrar') . '</button></form>';
echo $mode === 'register'
    ? '<p>Ainda não tem conta? Você está criando agora. Já tem? <a href="' . e($loginLink) . '">Entrar</a></p>'
    : '<p class="hint">Ainda não tem conta? Não precisa criar antes: digite seu WhatsApp e uma senha e toque em Entrar — com um número novo, sua conta é criada na hora e você já entra.</p>';
echo '<p class="hint">Você fica conectado neste aparelho, sem precisar digitar a senha a cada visita.</p></main>';
foot();
