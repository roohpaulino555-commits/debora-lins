<?php
// Nº 301 + Nº 354 (dono, 27/12): confirmação de idade 18+ na PORTA DO
// CONTEÚDO. A entrada do site é o PERFIL (nº 354) e esta página aparece
// quando a pessoa vai entrar na página de vendas/perfil (perfil,
// assinar, exclusivo, entrar), antes de ver a grade. Confirmou: grava
// sessão + cookie de 30 dias (mesmo padrão de antes) e segue pro
// destino validado (age_next_path()).
// Nº 381 (dono, 28/12): TESTE PROVISÓRIO — portão DESLIGADO pela chave
// 'age_gate_enabled' (lib.php/config): com ele desligado, age_confirmed()
// libera direto e esta página redireciona pro destino sem exibir o
// formulário. A página fica guardada intacta pra quando religarem.
require __DIR__ . '/lib.php';
start_session();
$next = age_next_path((string)($_POST['next'] ?? $_GET['next'] ?? ''));
$dest = site_url($next);
if (age_confirmed()) { header('Location: ' . $dest); exit; }
if (isset($_POST['confirm_age'])) {
    if (!csrf_ok()) { http_response_code(400); exit('Requisição inválida.'); }
    $_SESSION['age18'] = 1;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie('age18', '1', ['expires' => time() + 60*60*24*30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: ' . $dest); exit;
}
track_visit(); // nº 377: o portão é a PRIMEIRA página de muita gente — conta a visita única/dia aqui também
track_page('idade'); // nº 377: entrada/visualização do portão (antes NÃO contava nada — parte da subcontagem)
head('Débora — WhatsApp da Débora', 'Converse com a Débora no WhatsApp.', 'idade.php');
$ageAvatar = setting('avatar_file');
echo '<main class="agegate">'
    . '<div class="age-hero"><div class="age-avatar-wrap">'
    . '<div class="age-avatar" ' . ($ageAvatar ? 'style="background-image:url(' . e(site_url('uploads/' . $ageAvatar)) . ')"' : '') . '>' . ($ageAvatar ? '' : 'DL') . '</div>'
    . '<span class="age-seal" aria-label="Maiores de 18 anos">18+</span></div>'
    . '<h1 class="age-name">Débora Lins</h1><p class="age-handle">@deboralins</p></div>'
    . '<div class="age-card">'
    . '<div class="age-lock" aria-hidden="true"><svg viewBox="0 0 24 24" width="30" height="30" fill="none" stroke="#e3006a" stroke-width="1.9" stroke-linecap="round"><rect x="5" y="10.5" width="14" height="9.5" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.2" r="1.5" fill="#e3006a" stroke="none"/></svg></div>'
    . '<h2>Conteúdo exclusivo</h2>'
    . '<p>Este perfil é destinado a maiores de 18 anos. Você confirma que tem 18 anos ou mais?</p>'
    . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '">'
    . ($next !== '' ? '<input type="hidden" name="next" value="' . e($next) . '">' : '')
    . '<button class="btn-main age-yes" data-track="idade_sim" name="confirm_age" value="1"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="#fff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4.5 12.5l5 5L19.5 7"/></svg>Sim, tenho 18 anos ou mais</button></form>'
    . '<a class="age-no" href="https://www.google.com">Não, sair</a>'
    . '</div>'
    . '<p class="age-terms">Ao entrar, você concorda com os <a href="' . e(site_url('termos.php')) . '">termos do site</a>.</p>'
    . '</main>';
foot();
