<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
start_secure_session();

if (is_authenticated()) {
    header('Location: /analytics/dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!analytics_configured()) {
        $error = 'Finalize a configuração do painel antes de entrar.';
    } elseif (!valid_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'Sessão expirada. Atualize a página e tente novamente.';
    } elseif (login_is_blocked()) {
        $error = 'Muitas tentativas. Aguarde 15 minutos antes de tentar novamente.';
    } else {
        $config = analytics_config();
        $password = (string) ($_POST['password'] ?? '');
        $hash = (string) ($config['password_hash'] ?? '');

        if ($hash !== '' && password_verify($password, $hash)) {
            clear_login_attempts();
            session_regenerate_id(true);
            $_SESSION['analytics_authenticated'] = true;
            $_SESSION['analytics_login_time'] = time();
            header('Location: /analytics/dashboard.php');
            exit;
        }

        register_failed_login();
        $error = 'Senha incorreta.';
    }
}
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex,nofollow,noarchive" />
    <title>Analytics | Aevin Clinic</title>
    <link rel="icon" type="image/png" href="/imagens/Logotipo/favicon-aevin.png" />
    <link rel="stylesheet" href="/analytics/styles.css" />
  </head>
  <body class="auth-page">
    <main class="auth-card">
      <img
        class="auth-logo"
        src="/imagens/Logotipo/logo-aevin.png"
        alt="Aevin Clinic"
      />
      <p class="eyebrow">Painel privado</p>
      <h1>Resultados do site</h1>

      <?php if (!analytics_configured()): ?>
        <div class="notice notice--warning">
          O painel ainda precisa do arquivo <code>config.local.php</code>.
          Consulte o guia em <code>analytics/README.md</code>.
        </div>
      <?php endif; ?>

      <?php if ($error !== ''): ?>
        <div class="notice notice--error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" class="auth-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <label for="password">Senha de acesso</label>
        <input
          id="password"
          name="password"
          type="password"
          autocomplete="current-password"
          required
          autofocus
          <?= analytics_configured() ? '' : 'disabled' ?>
        />
        <button type="submit" <?= analytics_configured() ? '' : 'disabled' ?>>
          Entrar
        </button>
      </form>
      <p class="auth-footnote">Acesso restrito · Aevin Clinic</p>
    </main>
  </body>
</html>
