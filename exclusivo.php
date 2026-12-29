<?php
// EXCLUSIVO nº 274: compra AVULSA por item (LivePix), libera só aquele item
// pra aquela conta — mesmo pra quem já é assinante. Compra duplicada não
// cobra duas vezes: compra pendente é reusada.
require __DIR__ . '/lib.php';
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
// Nº 301: item do Exclusivo é porta do conteúdo — +18 (idade.php) antes dele.
if (!age_confirmed()) { header('Location: ' . age_gate_url('exclusivo.php?id=' . $id)); exit; }
$user = current_user();
track_visit(); // Nº 305: visita real do site (1 por visitante/dia)
track_page('exclusivo'); // nº 377: entrada + visualização de página
// Nº 277 mandava quem não tinha conta pra CONVERSA na hora de pagar.
// Nº 300 (dono, 27/12) ATUALIZA: gerar o Pix sem estar logado cai na
// PÁGINA DE LOGIN (WhatsApp + senha; quem não tem conta cria ali, na mesma
// tela) com retorno pra este item — logou, volta e gera o Pix. Quem fez o
// cadastro na conversa (nº 298) já chega logado e paga direto.
if (!$user) { header('Location: ' . login_url_for('exclusivo.php?id=' . $id)); exit; }
$st = db()->prepare("SELECT * FROM posts WHERE id=? AND COALESCE(exclusive,0)=1"); $st->execute([$id]);
$p = $st->fetch(PDO::FETCH_ASSOC);
if (!$p) { http_response_code(404); exit('Conteúdo exclusivo não encontrado.'); }
// Nº 285: item de formato desmarcado no admin some também do Exclusivo público.
if (!format_enabled((string)$p['kind']) && !is_owner($user)) { http_response_code(404); exit('Conteúdo exclusivo não encontrado.'); }
if (has_exclusive_access($user, $p)) { header('Location: ' . site_url('exclusivo-lista.php')); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE user_id=? AND post_id=? AND status='pending' ORDER BY created_at DESC");
    $st->execute([$user['id'], $id]); $buy = $st->fetch(PDO::FETCH_ASSOC);
    // Nº 320: compra pendente antiga acompanha o preço ATUAL do item no admin.
    if ($buy) $buy = refresh_pending_exclusive_amount($buy, (int)$p['price_cents']);
    if (!$buy) {
        $uniq = 'dx' . $user['id'] . 'x' . $id . 't' . time() . bin2hex(random_bytes(3));
        db()->prepare("INSERT INTO exclusive_purchases (uniq, user_id, post_id, amount_cents, status, created_at) VALUES (?,?,?,?,'pending',?)")
            ->execute([$uniq, $user['id'], $id, (int)$p['price_cents'], time()]);
        $st = db()->prepare("SELECT * FROM exclusive_purchases WHERE uniq=?"); $st->execute([$uniq]); $buy = $st->fetch(PDO::FETCH_ASSOC);
    }
    // Nº 319/320: cobrança da API com o preço TRAVADO deste item — o preço
    // atual dele no admin — nunca a página genérica de valor livre.
    $checkout = $buy ? livepix_checkout_for_exclusive($buy) : null;
    if ($checkout) { header('Location: ' . $checkout); exit; }
    pay_log('exclusivo sem cobrança: compra ' . ($buy['uniq'] ?? '?') . ' ficou pendente, sem redirecionar pra página genérica');
    head('Pagamento indisponível — Débora Lins', 'Tente de novo em instantes.');
    echo '<main class="plans"><h1>Pagamento indisponível no momento</h1><p class="err">Não consegui gerar a cobrança de ' . e(money((int)$p['price_cents'])) . ' deste item agora. Nada foi cobrado — tente de novo em alguns instantes.</p><a class="btn-main" href="' . e(site_url('exclusivo.php?id=' . $id)) . '">Voltar e tentar de novo</a></main>';
    foot(); exit;
}
head('Conteúdo exclusivo — Débora Lins', 'Conteúdo exclusivo vendido separadamente, por item.');
echo '<main class="plans"><h1>Conteúdo exclusivo</h1>'
   // Nº 388 (dono, 29/12): sai o texto apagado no canto inferior
   // (barrinha .lock antiga) — a foto borrada ganha a MESMA pílula
   // rosa central do desenho aprovado, com cadeado ABERTO branco e
   // 'Desbloquear a foto' em branco e negrito, levando ao checkout.
   . '<div class="media locked blur-light"><img src="' . e(site_url('media.php?id=' . $p['id'] . '&thumb=1')) . '" alt="Conteúdo exclusivo" width="400" height="400" loading="lazy"><span class="lockcenter"><a class="btn-unlock-img" data-buy="1" data-track="assinar" href="' . e(site_url('assinar.php')) . '"><span class="btn-unlock-ico"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="9.5" rx="2" fill="#fff" stroke="none"/><path d="M8 10.5V7.5a4 4 0 0 1 7.83-1.17"/><circle cx="12" cy="15" r="1.6" fill="#e3006a" stroke="none"/></svg></span>Desbloquear a foto</a></span></div>'
   . ($p['caption'] ? '<p>' . e($p['caption']) . '</p>' : '')
   . '<p class="price-big">' . money((int)$p['price_cents']) . '</p>'
   . '<p>Pagamento avulso só deste item. Ele libera só pra sua conta e fica seu — a assinatura não inclui este conteúdo.</p>'
   . '<form method="post"><input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="id" value="' . $id . '">'
   . '<button class="btn-main" data-buy="1">Pagar e liberar este item</button></form>'
   . '<p class="hint">Depois de pagar, a confirmação é automática e o item libera sozinho aqui — sem comprovante e sem espera.</p></main>';
foot();
