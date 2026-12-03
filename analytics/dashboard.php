<?php
declare(strict_types=1);

require_once __DIR__ . '/ga-client.php';
start_secure_session();
require_authentication();

$periodOptions = [
    'today' => 'Hoje (parcial)',
    'yesterday' => 'Ontem',
    '7' => 'Últimos 7 dias',
    '30' => 'Últimos 30 dias',
    '90' => 'Últimos 90 dias',
];
$period = (string) ($_GET['period'] ?? $_GET['days'] ?? '30');
if (!array_key_exists($period, $periodOptions)) {
    $period = '30';
}

if ($period === 'today') {
    $startDate = 'today';
    $endDate = 'today';
} elseif ($period === 'yesterday') {
    $startDate = 'yesterday';
    $endDate = 'yesterday';
} else {
    $startDate = $period . 'daysAgo';
    $endDate = 'today';
}

$errors = [];

function friendly_api_error(string $message): string
{
    if (str_contains($message, 'has not been used') || str_contains($message, 'is disabled')) {
        return 'A Google Analytics Data API ainda não está ativada no Google Cloud. Abra o link do Console, clique em Ativar e aguarde alguns minutos.';
    }

    if (str_contains($message, 'PERMISSION_DENIED') || str_contains($message, 'permission')) {
        return 'A conta de serviço ainda não tem permissão de leitura no GA4. Adicione o e-mail dela como Visualizador na propriedade.';
    }

    return $message;
}

function safe_report(
    string $label,
    array $dimensions,
    array $metrics,
    string $startDate,
    string $endDate = 'today',
    ?array $filter = null,
    array $orderBys = [],
    int $limit = 100
): array {
    global $errors;
    try {
        return ga_report(
            $dimensions,
            $metrics,
            $startDate,
            $endDate,
            $filter,
            $orderBys,
            $limit
        );
    } catch (Throwable $error) {
        $errors[$label] = friendly_api_error($error->getMessage());
        return [];
    }
}

function metric_order(string $metric): array
{
    return [['metric' => ['metricName' => $metric], 'desc' => true]];
}

function number_value(float $value): string
{
    return number_format($value, 0, ',', '.');
}

function percent_value(float $value): string
{
    return number_format($value, 1, ',', '.') . '%';
}

function row_value(array $rows, int $index, string $key): string
{
    return e((string) ($rows[$index][$key] ?? '—'));
}

$overview = safe_report(
    'Visão geral',
    [],
    ['activeUsers', 'sessions', 'screenPageViews'],
    $startDate,
    $endDate
);
$leadReport = safe_report(
    'Intenções de lead',
    [],
    ['eventCount'],
    $startDate,
    $endDate,
    ga_exact_filter('eventName', 'click_whatsapp')
);
$eventReport = safe_report(
    'Funil',
    ['eventName'],
    ['eventCount'],
    $startDate,
    $endDate,
    null,
    metric_order('eventCount'),
    100
);
$pageReport = safe_report(
    'Páginas',
    ['pagePath'],
    ['screenPageViews'],
    $startDate,
    $endDate,
    null,
    metric_order('screenPageViews'),
    200
);
$unitLeadReport = safe_report(
    'Unidades',
    ['customEvent:unit'],
    ['eventCount'],
    $startDate,
    $endDate,
    ga_exact_filter('eventName', 'click_whatsapp'),
    metric_order('eventCount')
);
$trafficReport = safe_report(
    'Origem do tráfego',
    ['sessionSourceMedium', 'sessionCampaignName'],
    ['sessions', 'activeUsers'],
    $startDate,
    $endDate,
    null,
    metric_order('sessions'),
    12
);
$deviceReport = safe_report(
    'Dispositivos',
    ['deviceCategory'],
    ['sessions'],
    $startDate,
    $endDate,
    null,
    metric_order('sessions'),
    10
);
$landingReport = safe_report(
    'Páginas de entrada',
    ['landingPagePlusQueryString'],
    ['sessions', 'activeUsers'],
    $startDate,
    $endDate,
    null,
    metric_order('sessions'),
    10
);
$treatmentReport = safe_report(
    'Tratamentos',
    ['customEvent:treatment', 'customEvent:treatment_category'],
    ['eventCount'],
    $startDate,
    $endDate,
    ga_exact_filter('eventName', 'select_treatment'),
    metric_order('eventCount'),
    12
);
$ctaReport = safe_report(
    'Posições de CTA',
    ['customEvent:cta_position', 'customEvent:unit'],
    ['eventCount'],
    $startDate,
    $endDate,
    ga_exact_filter('eventName', 'click_whatsapp'),
    metric_order('eventCount'),
    20
);

$users = ga_total($overview, 'activeUsers');
$sessions = ga_total($overview, 'sessions');
$views = ga_total($overview, 'screenPageViews');
$leads = ga_total($leadReport, 'eventCount');
$leadRate = $sessions > 0 ? ($leads / $sessions) * 100 : 0;

$events = [];
foreach (ga_rows($eventReport) as $row) {
    $events[$row['eventName']] = (float) $row['eventCount'];
}

$pageViews = [
    'home' => 0,
    'campo_bom' => 0,
    'portao' => 0,
    'hub' => 0,
    'landing' => 0,
];
foreach (ga_rows($pageReport) as $row) {
    $path = $row['pagePath'];
    $count = (float) $row['screenPageViews'];
    if ($path === '/' || $path === '') {
        $pageViews['home'] += $count;
    }
    if (str_contains($path, '/campobom/')) {
        $pageViews['campo_bom'] += $count;
    }
    if (str_contains($path, '/portao/')) {
        $pageViews['portao'] += $count;
    }
    if ($path === '/campobom/' || $path === '/portao/') {
        $pageViews['hub'] += $count;
    }
    if (str_starts_with($path, '/lp/campobom/') || str_starts_with($path, '/lp/portao/')) {
        $pageViews['landing'] += $count;
    }
}

$unitLeads = ['campo_bom' => 0, 'portao' => 0];
foreach (ga_rows($unitLeadReport) as $row) {
    $key = $row['customEvent:unit'];
    if (array_key_exists($key, $unitLeads)) {
        $unitLeads[$key] += (float) $row['eventCount'];
    }
}

$funnel = [
    ['Home visualizada', $pageViews['home']],
    ['Cidade selecionada', $events['select_city'] ?? 0],
    ['Hub da unidade visualizado', $pageViews['hub']],
    ['Site completo acessado', $events['click_full_site'] ?? 0],
    ['LP da unidade visualizada', $pageViews['landing']],
    ['WhatsApp clicado', $leads],
];
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="robots" content="noindex,nofollow,noarchive" />
    <title>Painel Analytics | Aevin Clinic</title>
    <link rel="icon" type="image/png" href="/imagens/Logotipo/favicon-aevin.png" />
    <link rel="stylesheet" href="/analytics/styles.css" />
  </head>
  <body>
    <header class="dashboard-header">
      <div>
        <p class="eyebrow">Aevin Clinic</p>
        <h1>Resultados do site</h1>
        <p class="muted">
          Dados do GA4 · período: <?= e($periodOptions[$period]) ?>
          <?php if ($period === 'today'): ?> · números de hoje ainda podem subir ao longo do dia<?php endif; ?>
        </p>
      </div>
      <div class="header-actions">
        <form method="get" class="period-form">
          <label for="period">Período</label>
          <select id="period" name="period" onchange="this.form.submit()">
            <?php foreach ($periodOptions as $value => $label): ?>
              <option value="<?= e((string) $value) ?>" <?= $period === (string) $value ? 'selected' : '' ?>>
                <?= e($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>
        <form method="post" action="/analytics/logout.php">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <button class="button-link" type="submit">Sair</button>
        </form>
      </div>
    </header>

    <main class="dashboard">
      <?php if ($errors !== []): ?>
        <details class="notice notice--warning">
          <summary>Alguns dados ainda não estão disponíveis</summary>
          <ul>
            <?php foreach ($errors as $label => $message): ?>
              <li><strong><?= e($label) ?>:</strong> <?= e($message) ?></li>
            <?php endforeach; ?>
          </ul>
          <p>
            Se a mensagem falar em ativar a API, abra
            <a href="https://console.developers.google.com/apis/api/analyticsdata.googleapis.com/overview?project=619192751954" target="_blank" rel="noopener noreferrer">este link do Google Cloud</a>,
            clique em <strong>Ativar</strong>, aguarde 2–5 minutos e recarregue o painel.
          </p>
        </details>
      <?php endif; ?>

      <section class="metric-grid" aria-label="Indicadores principais">
        <article class="metric-card">
          <div class="metric-label">
            <span>Usuários</span>
            <details class="help-popover">
              <summary aria-label="O que significa Usuários?">?</summary>
              <p>Estimativa de quantas pessoas diferentes acessaram o site no período.</p>
            </details>
          </div>
          <strong><?= number_value($users) ?></strong>
        </article>
        <article class="metric-card">
          <div class="metric-label">
            <span>Sessões</span>
            <details class="help-popover">
              <summary aria-label="O que significa Sessões?">?</summary>
              <p>Quantidade de visitas ao site. A mesma pessoa pode visitar mais de uma vez e gerar várias sessões.</p>
            </details>
          </div>
          <strong><?= number_value($sessions) ?></strong>
        </article>
        <article class="metric-card">
          <div class="metric-label">
            <span>Visualizações</span>
            <details class="help-popover">
              <summary aria-label="O que significa Visualizações?">?</summary>
              <p>Total de páginas abertas. Uma pessoa pode abrir várias páginas ou repetir a mesma página.</p>
            </details>
          </div>
          <strong><?= number_value($views) ?></strong>
        </article>
        <article class="metric-card metric-card--accent">
          <div class="metric-label">
            <span>Intenções de lead</span>
            <details class="help-popover">
              <summary aria-label="O que significa Intenções de lead?">?</summary>
              <p>Cliques que abriram o WhatsApp. Isso demonstra interesse, mas não confirma que a mensagem foi enviada.</p>
            </details>
          </div>
          <strong><?= number_value($leads) ?></strong>
          <small><?= percent_value($leadRate) ?> das sessões</small>
        </article>
      </section>

      <section class="section-block">
        <div class="section-heading">
          <div>
            <p class="eyebrow">Comparativo local</p>
            <h2>Desempenho por unidade</h2>
          </div>
          <p class="muted">Intenção de lead = clique que abre o WhatsApp</p>
        </div>
        <div class="unit-grid">
          <?php foreach ([
              'campo_bom' => ['Campo Bom', $pageViews['campo_bom']],
              'portao' => ['Portão', $pageViews['portao']],
          ] as $key => [$label, $unitViews]): ?>
            <?php $rate = $unitViews > 0 ? ($unitLeads[$key] / $unitViews) * 100 : 0; ?>
            <article class="unit-card">
              <h3><?= e($label) ?></h3>
              <dl>
                <div><dt>Visualizações</dt><dd><?= number_value($unitViews) ?></dd></div>
                <div><dt>WhatsApp</dt><dd><?= number_value($unitLeads[$key]) ?></dd></div>
                <div>
                  <dt class="label-with-help">
                    Taxa de conversão
                    <details class="help-popover help-popover--right">
                      <summary aria-label="Como esta taxa é calculada?">?</summary>
                      <p>Percentual de visualizações que geraram um clique no WhatsApp. Neste painel, conversão significa intenção de contato, não venda confirmada.</p>
                    </details>
                  </dt>
                  <dd><?= percent_value($rate) ?></dd>
                </div>
              </dl>
            </article>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="section-block">
        <div class="section-heading">
          <div>
            <p class="eyebrow">Jornada</p>
            <h2>Funil do site</h2>
          </div>
          <p class="muted">Etapas agregadas; uma pessoa pode repetir ações.</p>
        </div>
        <ol class="funnel">
          <?php $maxFunnel = max(array_column($funnel, 1)) ?: 1; ?>
          <?php foreach ($funnel as [$label, $count]): ?>
            <li>
              <div class="funnel-label"><span><?= e($label) ?></span><strong><?= number_value($count) ?></strong></div>
              <div class="funnel-track"><span style="width: <?= max(2, ($count / $maxFunnel) * 100) ?>%"></span></div>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>

      <div class="two-column">
        <section class="section-block">
          <div class="section-heading"><h2>Origem dos acessos</h2></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Origem / mídia</th><th>Campanha</th><th>Sessões</th></tr></thead>
              <tbody>
                <?php foreach (ga_rows($trafficReport) as $row): ?>
                  <tr>
                    <td><?= e($row['sessionSourceMedium'] ?: 'Direto') ?></td>
                    <td><?= e($row['sessionCampaignName'] ?: '—') ?></td>
                    <td><?= number_value((float) $row['sessions']) ?></td>
                  </tr>
                <?php endforeach; ?>
                <?php if (ga_rows($trafficReport) === []): ?><tr><td colspan="3">Sem dados no período.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="section-block">
          <div class="section-heading"><h2>Dispositivos</h2></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Dispositivo</th><th>Sessões</th></tr></thead>
              <tbody>
                <?php foreach (ga_rows($deviceReport) as $row): ?>
                  <tr><td><?= e(ucfirst($row['deviceCategory'])) ?></td><td><?= number_value((float) $row['sessions']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (ga_rows($deviceReport) === []): ?><tr><td colspan="2">Sem dados no período.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <div class="two-column">
        <section class="section-block">
          <div class="section-heading"><h2>Páginas de entrada</h2></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Página</th><th>Sessões</th></tr></thead>
              <tbody>
                <?php foreach (ga_rows($landingReport) as $row): ?>
                  <tr><td><?= e($row['landingPagePlusQueryString'] ?: '/') ?></td><td><?= number_value((float) $row['sessions']) ?></td></tr>
                <?php endforeach; ?>
                <?php if (ga_rows($landingReport) === []): ?><tr><td colspan="2">Sem dados no período.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>

        <section class="section-block">
          <div class="section-heading"><h2>CTAs de WhatsApp</h2></div>
          <div class="table-wrap">
            <table>
              <thead><tr><th>Posição</th><th>Unidade</th><th>Cliques</th></tr></thead>
              <tbody>
                <?php foreach (ga_rows($ctaReport) as $row): ?>
                  <tr>
                    <td><?= e($row['customEvent:cta_position'] ?: '—') ?></td>
                    <td><?= e($row['customEvent:unit'] ?: '—') ?></td>
                    <td><?= number_value((float) $row['eventCount']) ?></td>
                  </tr>
                <?php endforeach; ?>
                <?php if (ga_rows($ctaReport) === []): ?><tr><td colspan="3">Sem dados no período.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
      </div>

      <section class="section-block">
        <div class="section-heading">
          <div><p class="eyebrow">Interesse</p><h2>Procedimentos mais clicados</h2></div>
        </div>
        <div class="table-wrap">
          <table>
            <thead><tr><th>Procedimento</th><th>Categoria</th><th>Cliques</th></tr></thead>
            <tbody>
              <?php foreach (ga_rows($treatmentReport) as $row): ?>
                <tr>
                  <td><?= e($row['customEvent:treatment'] ?: '—') ?></td>
                  <td><?= e($row['customEvent:treatment_category'] ?: '—') ?></td>
                  <td><?= number_value((float) $row['eventCount']) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (ga_rows($treatmentReport) === []): ?><tr><td colspan="3">Sem dados no período.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </main>
    <footer class="dashboard-footer">
      <p>Intenções de lead representam cliques no WhatsApp; conversas e vendas precisam de integração com CRM.</p>
    </footer>
  </body>
</html>
