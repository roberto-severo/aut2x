<?php
/**
 * Exemplo completo de login com o Aut2x em PHP puro.
 *
 * Para rodar no seu computador:
 *   AUT2X_URL=https://seu-dominio.com/aut2x AUT2X_KEY=a2x_... php -S localhost:8000
 *   e abra http://localhost:8000
 */

declare(strict_types=1);
require __DIR__ . '/aut2x.php';

// 1. Sessão com cookie protegido.
session_set_cookie_params([
    'httponly' => true,                     // JavaScript não lê o cookie
    'samesite' => 'Lax',                    // outro site não envia o cookie em POST
    'secure'   => !empty($_SERVER['HTTPS']), // só por HTTPS quando houver HTTPS
]);
session_start();

// 2. Token contra CSRF para os formulários.
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}
function csrf_ok(): bool
{
    return hash_equals($_SESSION['csrf'], (string) ($_POST['csrf'] ?? ''));
}
/** O usuário logado tem esta permissão? Confira sempre no servidor, antes de executar a ação. */
function pode(string $codigo): bool
{
    return in_array($codigo, $_SESSION['permissoes'] ?? [], true);
}
function e(string $t): string
{
    return htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
}

$acao = (string) ($_GET['acao'] ?? '');
$erro = '';

// 3. Entrar: pergunta ao Aut2x e, se ok, cria a sessão da SUA aplicação.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $acao === 'entrar') {
    if (!csrf_ok()) {
        $erro = 'A página expirou. Tente de novo.';
    } else {
        $r = aut2x_login(trim((string) ($_POST['usuario'] ?? '')), (string) ($_POST['senha'] ?? ''));
        if ($r['ok']) {
            session_regenerate_id(true);           // novo id de sessão após o login
            $_SESSION['usuario'] = $r['usuario'];  // nome normalizado devolvido pelo Aut2x
            $_SESSION['permissoes'] = $r['permissoes']; // o que ele pode fazer, até o próximo login
            $_SESSION['desde']   = time();
            header('Location: ./');
            exit;
        }
        $erro = aut2x_mensagem($r['erro']);
    }
}

// 4. Sair: apaga a sessão local. O Aut2x não guarda sessão, então não há nada a avisar a ele.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $acao === 'sair' && csrf_ok()) {
    $_SESSION = [];
    session_regenerate_id(true);
    session_destroy();
    header('Location: ./');
    exit;
}

$logado = $_SESSION['usuario'] ?? null;
?>
<!doctype html>
<html lang="pt-BR">
<head><meta charset="utf-8"><title>Minha aplicação</title></head>
<body>
<?php if ($logado): ?>
  <h1>Olá, <?= e($logado) ?>!</h1>
  <p>Você entrou às <?= date('H:i', $_SESSION['desde']) ?>. Esta é uma página protegida.</p>
  <?php if (pode('relatorios.ver')): ?><p>Você pode ver os relatórios.</p><?php endif; ?>
  <form method="post" action="?acao=sair">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <button>Sair</button>
  </form>
<?php else: ?>
  <h1>Entrar</h1>
  <?php if ($erro): ?><p style="color:#b91c1c"><?= e($erro) ?></p><?php endif; ?>
  <form method="post" action="?acao=entrar">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <p><label>Usuário<br><input name="usuario" autocomplete="username" required></label></p>
    <p><label>Senha<br><input name="senha" type="password" autocomplete="current-password" required></label></p>
    <button>Entrar</button>
  </form>
<?php endif; ?>
</body>
</html>
