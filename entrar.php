<?php
require __DIR__ . '/lib.php';
if (!age_confirmed()) { header('Location: ' . site_url('')); exit; }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
    $pass = (string)($_POST['pass'] ?? '');
    $mode = $_POST['mode'] ?? 'login';
    if ($mode === 'register') {
        if (strlen($phone) < 10 || strlen($phone) > 13) $err = 'Confira o número de celular (com DDD).';
        elseif (strlen($pass) < 6) $err = 'A senha precisa de pelo menos 6 caracteres.';
        else {
            $st = db()->prepare("SELECT id FROM users WHERE phone=?"); $st->execute([$phone]);
            if ($st->fetchColumn()) $err = 'Este celular já tem conta. Toque em Entrar.';
            else {
                $isTest = ($phone === '85991886568') ? 1 : 0;
                db()->prepare("INSERT INTO users (phone, pass_hash, is_test, created_at) VALUES (?,?,?,?)")
                    ->execute([$phone, password_hash($pass, PASSWORD_DEFAULT), $isTest, time()]);
                login_user((int)db()->lastInsertId());
                header('Location: ' . site_url('')); exit;
            }
        }
    } else {
        $st = db()->prepare("SELECT * FROM login_attempts WHERE phone=?"); $st->execute([$phone]);
        $att = $st->fetch(PDO::FETCH_ASSOC);
        if ($att && (int)$att['locked_until'] > time()) $err = 'Muitas tentativas. Aguarde alguns minutos e tente de novo.';
        else {
            $st = db()->prepare("SELECT * FROM users WHERE phone=?"); $st->execute([$phone]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u && password_verify($pass, $u['pass_hash'])) {
                db()->prepare("DELETE FROM login_attempts WHERE phone=?")->execute([$phone]);
                login_user((int)$u['id']);
                header('Location: ' . site_url('')); exit;
            }
            $tries = $att ? (int)$att['tries'] + 1 : 1;
            $lock = $tries >= 5 ? time() + 900 : 0;
            db()->prepare("INSERT INTO login_attempts (phone, tries, locked_until) VALUES (?,?,?) ON CONFLICT(phone) DO UPDATE SET tries=excluded.tries, locked_until=excluded.locked_until")
                ->execute([$phone, $tries, $lock]);
            $err = 'Celular ou senha não conferem. Confira e tente de novo.';
        }
    }
}
head('Entrar — Débora Lins', 'Entre ou crie sua conta com seu celular para assinar o perfil da Débora Lins.');
$mode = $_GET['m'] ?? 'login';
echo '<main class="auth"><h1>' . ($mode === 'register' ? 'Criar conta' : 'Entrar') . '</h1>';
if ($err) echo '<p class="err">' . e($err) . '</p>';
echo '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
   . '<input type="hidden" name="mode" value="' . e($mode) . '">'
   . '<label>Celular (com DDD)<input type="tel" name="phone" required autocomplete="tel" inputmode="tel" placeholder="85 99999-9999"></label>'
   . '<label>Senha<input type="password" name="pass" required autocomplete="' . ($mode === 'register' ? 'new-password' : 'current-password') . '"></label>'
   . '<button class="btn-main">' . ($mode === 'register' ? 'Criar minha conta' : 'Entrar') . '</button></form>';
echo $mode === 'register'
    ? '<p>Ainda não tem conta? Você está criando agora. Já tem? <a href="' . e(site_url('entrar.php')) . '">Entrar</a></p>'
    : '<p>Não tem conta? <a href="' . e(site_url('entrar.php?m=register')) . '">Criar conta</a></p>';
echo '<p class="hint">Você fica conectado neste aparelho, sem precisar digitar a senha a cada visita.</p></main>';
foot();
