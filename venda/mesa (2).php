<?php
include_once '../dbconnect.php';
include_once '../session.php';
include_once '../conexao.php';
include_once 'funcoes_caixa.php';
include_once '../config_imagem.php';
error_reporting(0);

include_once 'cabecalho_user.php';

// Obter a data do caixa aberto
$data_caixa = getDataCaixaAberto($idUser, $mysqli);

// Verificar estado do caixa aberto (alinhado com tbl_caixa do maphezu.sql)
$stmt_caixa = $mysqli->prepare("SELECT id, valor_inicial, data, hora
  FROM tbl_caixa
  WHERE id_user = ?
    AND estado = 1
    AND closed_by = 0
    AND data_final = '0000-00-00'
    AND id = (SELECT MAX(id) FROM tbl_caixa WHERE id_user = ?)");
$caixa_row = null;
if ($stmt_caixa) {
  $stmt_caixa->bind_param('ii', $idUser, $idUser);
  $stmt_caixa->execute();
  $res_caixa = $stmt_caixa->get_result();
  $caixa_row = $res_caixa ? $res_caixa->fetch_assoc() : null;
  $stmt_caixa->close();
}
$caixa_aberto = !empty($caixa_row);
$caixa_id = $caixa_aberto ? (int)$caixa_row['id'] : 0;

// Total das vendas e nº de vendas do caixa aberto (tbl_invoice)
$total_order1 = 0.0;
$qtd_faturas = 0;
$stmt_tot = $mysqli->prepare("SELECT COALESCE(SUM(total), 0) AS total1, COUNT(invoice_id) AS invoice
  FROM tbl_invoice
  WHERE order_date = ? AND user = ?");
if ($stmt_tot) {
  $stmt_tot->bind_param('si', $data_caixa, $idUser);
  $stmt_tot->execute();
  $res_tot = $stmt_tot->get_result();
  if ($row_total = $res_tot->fetch_assoc()) {
    $total_order1 = (float)$row_total['total1'];
    $qtd_faturas = (int)$row_total['invoice'];
  }
  $stmt_tot->close();
}

$data_formatada = !empty($data_caixa) ? date('d/m/Y', strtotime($data_caixa)) : date('d/m/Y');
$operador = isset($Nome)
  ? htmlspecialchars($Nome, ENT_QUOTES, 'UTF-8')
  : (isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') : 'Operador');

// Carregar todas as mesas (tbl_mesa: cod_mesa, id, status, descricao)
$select_mesas = $pdo->prepare("SELECT DISTINCT cod_mesa, id, status, descricao FROM tbl_mesa ORDER BY status=1 DESC, cod_mesa ASC");
$select_mesas->execute();
$mesas = $select_mesas->fetchAll(PDO::FETCH_OBJ);

$total_mesas = count($mesas);
$total_ocupadas = 0;
foreach ($mesas as $m) {
  if ((int)$m->status === 1) {
    $total_ocupadas++;
  }
}

$refresh_sec = isset($siva_prefs['auto_refresh']) ? (int)$siva_prefs['auto_refresh'] : 15;
$default_filter = isset($siva_prefs['default_filter']) ? $siva_prefs['default_filter'] : 'all';
?>
<?php if ($refresh_sec > 0) { ?>
<meta http-equiv="refresh" content="<?php echo $refresh_sec; ?>">
<?php } ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">

<style>
  .siva-mesa-wrap {
    --bg-page: #eef2f7;
    --bg-surface: #ffffff;
    --bg-subtle: #f8fafc;
    --text-main: #0f172a;
    --text-muted: #475569;
    --text-light: #64748b;
    --border-line: #e2e8f0;
    --navy: #12427a;
    --navy-hover: #0d325e;
    --amber-text: #c2410c;
    --green-text: #15803d;
    font-family: 'Public Sans', -apple-system, BlinkMacSystemFont, sans-serif;
    background-color: var(--bg-page);
    color: var(--text-main);
    min-height: calc(100vh - 100px);
    padding: 1.5rem 1.25rem 3rem;
  }

  body.siva-dark .siva-mesa-wrap {
    --bg-page: #020617;
    --bg-surface: #0f172a;
    --bg-subtle: #1e293b;
    --text-main: #f8fafc;
    --text-muted: #cbd5e1;
    --text-light: #94a3b8;
    --border-line: #1e293b;
    --amber-text: #fbbf24;
    --green-text: #34d399;
  }

  body.siva-dark .siva-kpi-icon.is-slate { background: #1e293b; color: #cbd5e1; }
  body.siva-dark .siva-kpi-icon.is-green { background: rgba(16, 185, 129, 0.16); color: #34d399; }
  body.siva-dark .siva-kpi-icon.is-blue  { background: rgba(59, 130, 246, 0.16); color: #60a5fa; }
  body.siva-dark .siva-kpi-icon.is-amber { background: rgba(245, 158, 11, 0.16); color: #fbbf24; }
  body.siva-dark .siva-btn-secondary:hover,
  body.siva-dark .siva-tool-btn:hover { background: #334155; color: #f8fafc; }
  body[data-siva-scale="large"] .siva-btn { height: 46px; font-size: 0.9rem; }

  @media (min-width: 768px) {
    .siva-mesa-wrap {
      padding: 1.75rem 2rem 3.5rem;
    }
  }

  .siva-container {
    max-width: 1320px;
    margin: 0 auto;
  }

  .siva-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
    margin-bottom: 1.25rem;
  }

  .siva-header-left {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.75rem;
  }

  .siva-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 1.5rem;
    font-weight: 700;
    margin: 0;
    color: var(--text-main);
  }

  .siva-operator {
    font-size: 0.875rem;
    font-weight: 500;
    color: var(--text-light);
  }

  .siva-operator strong {
    color: var(--green-text);
    font-weight: 600;
  }

  .siva-operator strong.is-closed {
    color: var(--amber-text);
  }

  /* Barra de filtros + pesquisa + atualizar + fechar caixa */
  .siva-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.625rem;
  }

  .siva-filter-tabs {
    display: inline-flex;
    align-items: center;
    gap: 0.25rem;
    padding: 0.25rem;
    background: var(--bg-surface);
    border: 1px solid var(--border-line);
    border-radius: 9px;
  }

  .siva-filter-btn {
    height: 32px;
    padding: 0 0.85rem;
    border: none;
    border-radius: 6px;
    background: transparent;
    color: var(--text-muted);
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    white-space: nowrap;
  }

  .siva-filter-btn.is-active {
    background: var(--navy);
    color: #ffffff;
  }

  .siva-search-box {
    position: relative;
    display: inline-flex;
    align-items: center;
  }

  .siva-search-icon {
    position: absolute;
    left: 0.75rem;
    color: var(--text-light);
    pointer-events: none;
  }

  .siva-search-input {
    height: 40px;
    min-width: 220px;
    padding: 0 0.85rem 0 2.2rem;
    border: 1px solid var(--border-line);
    border-radius: 9px;
    background: var(--bg-surface);
    color: var(--text-main);
    font-size: 0.82rem;
    outline: none;
  }

  .siva-search-input:focus {
    border-color: var(--navy);
  }

  .siva-tool-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.4rem;
    height: 40px;
    padding: 0 0.85rem;
    border: 1px solid var(--border-line);
    border-radius: 9px;
    background: var(--bg-surface);
    color: var(--text-muted);
    font-size: 0.78rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    cursor: pointer;
    transition: background-color 150ms ease, color 150ms ease;
  }

  .siva-tool-btn.is-icon {
    width: 40px;
    padding: 0;
  }

  .siva-tool-btn:hover {
    background: var(--bg-subtle);
    color: var(--text-main);
    text-decoration: none;
  }

  /* 4 Cards KPI */
  .siva-kpi-grid {
    display: grid;
    grid-template-columns: repeat(1, 1fr);
    gap: 1rem;
    margin-bottom: 1.5rem;
  }

  @media (min-width: 640px) {
    .siva-kpi-grid {
      grid-template-columns: repeat(2, 1fr);
    }
  }

  @media (min-width: 1024px) {
    .siva-kpi-grid {
      grid-template-columns: repeat(4, 1fr);
    }
  }

  .siva-kpi-card {
    display: flex;
    align-items: center;
    gap: 0.875rem;
    background: var(--bg-surface);
    border: 1px solid var(--border-line);
    border-radius: 12px;
    padding: 1rem 1.125rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
  }

  .siva-kpi-icon {
    width: 44px;
    height: 44px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
  }

  .siva-kpi-icon.is-slate { background: #f1f5f9; color: #334155; }
  .siva-kpi-icon.is-green { background: #ecfdf5; color: #15803d; }
  .siva-kpi-icon.is-blue  { background: #eff6ff; color: #1d4ed8; }
  .siva-kpi-icon.is-amber { background: #fffbeb; color: #b45309; }

  .siva-kpi-label {
    font-size: 0.72rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: var(--text-light);
    margin-bottom: 0.2rem;
  }

  .siva-kpi-value {
    font-family: 'JetBrains Mono', monospace;
    font-size: 1.125rem;
    font-weight: 700;
    color: var(--text-main);
    font-variant-numeric: tabular-nums;
  }

  /* Grelha de mesas */
  .siva-table-grid {
    display: grid;
    grid-template-columns: repeat(1, 1fr);
    gap: 1rem;
  }

  @media (min-width: 640px) {
    .siva-table-grid {
      grid-template-columns: repeat(2, 1fr);
    }
  }

  @media (min-width: 1024px) {
    .siva-table-grid {
      grid-template-columns: repeat(3, 1fr);
    }
  }

  @media (min-width: 1280px) {
    .siva-table-grid {
      grid-template-columns: repeat(4, 1fr);
    }
  }

  .siva-card {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    background: var(--bg-surface);
    border: 1px solid var(--border-line);
    border-radius: 12px;
    padding: 1.25rem;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
  }

  .siva-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 0.75rem;
  }

  .siva-mesa-code {
    font-family: 'JetBrains Mono', monospace;
    font-size: 1.5rem;
    font-weight: 700;
    margin: 0;
    line-height: 1;
    color: var(--text-main);
  }

  .siva-mesa-desc {
    font-size: 0.75rem;
    color: var(--text-light);
    margin-top: 0.25rem;
  }

  .siva-state-label {
    font-size: 0.75rem;
    font-weight: 600;
    white-space: nowrap;
  }

  .siva-state-label.is-occupied { color: var(--amber-text); }
  .siva-state-label.is-free { color: var(--green-text); }

  .siva-field-label {
    font-size: 0.6875rem;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #94a3b8;
    margin-top: 1.15rem;
  }

  .siva-client-name {
    font-size: 0.9375rem;
    font-weight: 700;
    color: var(--text-main);
    margin-top: 0.15rem;
  }

  .siva-amount {
    font-family: 'JetBrains Mono', monospace;
    font-size: 1.375rem;
    font-weight: 700;
    color: var(--text-main);
    font-variant-numeric: tabular-nums;
    margin-top: 0.15rem;
  }

  .siva-free-illustration {
    padding: 1.35rem 0;
    display: flex;
    align-items: center;
    justify-content: center;
  }

  .siva-actions {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 0.5rem;
    margin-top: 1.25rem;
  }

  .siva-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.45rem;
    height: 42px;
    padding: 0 0.85rem;
    border-radius: 8px;
    font-size: 0.8125rem;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: background-color 150ms ease;
  }

  .siva-btn-navy {
    grid-column: span 2;
    background: var(--navy);
    color: #ffffff;
  }

  .siva-btn-navy:hover {
    background: var(--navy-hover);
    color: #ffffff;
    text-decoration: none;
  }

  .siva-btn-secondary {
    height: 38px;
    background: var(--bg-subtle);
    color: var(--text-main);
    border: 1px solid var(--border-line);
  }

  .siva-btn-secondary:hover {
    background: #e2e8f0;
    color: var(--text-main);
    text-decoration: none;
  }

  .siva-empty-state {
    background: var(--bg-surface);
    border: 1px solid var(--border-line);
    border-radius: 12px;
    padding: 2.5rem 1.5rem;
    text-align: center;
    max-width: 520px;
    margin: 1.5rem auto;
  }
</style>

<div class="content-wrapper siva-mesa-wrap">
  <div class="siva-container">
    <header class="siva-header">
      <div class="siva-header-left">
        <h1 class="siva-title">Mesas</h1>
        <span class="siva-operator">
          <?php echo $operador; ?> &middot;
          <strong class="<?php echo $caixa_aberto ? '' : 'is-closed'; ?>"><?php echo $caixa_aberto ? 'Online' : 'Caixa Fechado'; ?></strong>
        </span>
      </div>

      <div class="siva-toolbar">
        <?php if ($caixa_aberto) { ?>
          <div class="siva-filter-tabs" role="tablist" aria-label="Filtrar mesas">
            <button type="button" class="siva-filter-btn <?php echo $default_filter === 'all' ? 'is-active' : ''; ?>" data-filter="all">Todas</button>
            <button type="button" class="siva-filter-btn <?php echo $default_filter === '1' ? 'is-active' : ''; ?>" data-filter="1">A pagar</button>
            <button type="button" class="siva-filter-btn <?php echo $default_filter === '0' ? 'is-active' : ''; ?>" data-filter="0">Livres</button>
          </div>
          <div class="siva-search-box">
            <svg class="siva-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input
              type="search"
              id="sivaSearchMesa"
              class="siva-search-input"
              placeholder="Pesquisar mesa ou cliente..."
              aria-label="Pesquisar mesa ou cliente"
            >
          </div>
          <button type="button" id="sivaRefreshBtn" class="siva-tool-btn is-icon" title="Atualizar mesas" aria-label="Atualizar mesas">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
          </button>
          <a href="fechar_caixa.php?id=<?php echo $caixa_id; ?>" class="siva-tool-btn">Fechar caixa</a>
        <?php } else { ?>
          <a href="abrir_caixa.php" class="siva-tool-btn">Abrir caixa</a>
        <?php } ?>
      </div>
    </header>

    <section class="siva-kpi-grid" aria-label="Resumo do caixa">
      <div class="siva-kpi-card">
        <div class="siva-kpi-icon is-slate">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        </div>
        <div>
          <div class="siva-kpi-label">Data do Caixa</div>
          <div class="siva-kpi-value"><?php echo $data_formatada; ?></div>
        </div>
      </div>

      <div class="siva-kpi-card">
        <div class="siva-kpi-icon is-green">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg>
        </div>
        <div>
          <div class="siva-kpi-label">Total do Dia</div>
          <div class="siva-kpi-value"><?php echo number_format($total_order1, 2); ?> MT</div>
        </div>
      </div>

      <div class="siva-kpi-card">
        <div class="siva-kpi-icon is-blue">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
        </div>
        <div>
          <div class="siva-kpi-label">Nº de Vendas</div>
          <div class="siva-kpi-value"><?php echo $qtd_faturas; ?></div>
        </div>
      </div>

      <div class="siva-kpi-card">
        <div class="siva-kpi-icon is-amber">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/></svg>
        </div>
        <div>
          <div class="siva-kpi-label">Mesas Ocupadas</div>
          <div class="siva-kpi-value"><?php echo $total_ocupadas; ?> / <?php echo $total_mesas; ?></div>
        </div>
      </div>
    </section>

    <?php if ($caixa_aberto) { ?>
      <section class="siva-table-grid" id="sivaMesaGrid">
        <?php
        $stmt_inv = $pdo->prepare("SELECT invoice_id, total FROM tbl_invoice WHERE invoice_id = (SELECT MAX(invoice_id) FROM tbl_invoice WHERE mesa = ?)");
        $stmt_cli = $mysqli->prepare("SELECT nome FROM client_order_detalhes WHERE id = (SELECT MAX(id) FROM client_order_detalhes WHERE id_order = ?)");

        foreach ($mesas as $row) {
          $id = (string)$row->cod_mesa;
          $id_int = (int)$id;
          $status = (int)$row->status;
          $descricao = !empty($row->descricao) ? htmlspecialchars($row->descricao, ENT_QUOTES, 'UTF-8') : '';

          $max = '';
          $valor_mesa = '0.00';
          $stmt_inv->execute([$id]);
          if ($rows = $stmt_inv->fetch(PDO::FETCH_OBJ)) {
            $max = $rows->invoice_id;
            $valor_mesa = number_format((float)$rows->total, 2);
          }

          $nome_cliente_db = 'Consumidor Final';
          if ($stmt_cli) {
            $stmt_cli->bind_param('i', $id_int);
            $stmt_cli->execute();
            $res_cli = $stmt_cli->get_result();
            if ($row_cli = $res_cli->fetch_assoc()) {
              if (!empty($row_cli['nome'])) {
                $nome_cliente_db = htmlspecialchars($row_cli['nome'], ENT_QUOTES, 'UTF-8');
              }
            }
          }
        ?>
          <article
            class="siva-card"
            data-status="<?php echo $status; ?>"
            data-search="<?php echo strtolower(htmlspecialchars($id . ' ' . $descricao . ' ' . $nome_cliente_db, ENT_QUOTES, 'UTF-8')); ?>"
          >
            <div>
              <div class="siva-card-top">
                <div>
                  <h2 class="siva-mesa-code"><?php echo htmlspecialchars($id, ENT_QUOTES, 'UTF-8'); ?></h2>
                  <?php if (!empty($descricao)) { ?>
                    <div class="siva-mesa-desc"><?php echo $descricao; ?></div>
                  <?php } ?>
                </div>
                <span class="siva-state-label <?php echo $status === 1 ? 'is-occupied' : 'is-free'; ?>">
                  <?php echo $status === 1 ? 'A pagar' : 'Livre'; ?>
                </span>
              </div>

              <?php if ($status === 1) { ?>
                <div class="siva-field-label">Cliente</div>
                <div class="siva-client-name"><?php echo $nome_cliente_db; ?></div>
                <div class="siva-field-label">Total</div>
                <div class="siva-amount"><?php echo $valor_mesa; ?> MT</div>
              <?php } else { ?>
                <div class="siva-free-illustration">
                  <svg width="96" height="64" viewBox="0 0 120 76" fill="none" aria-hidden="true">
                    <path d="M22 25V46M22 44H36" stroke="#dc2626" stroke-width="3.5" stroke-linecap="round"/>
                    <path d="M25 45L22 59M34 45L37 59" stroke="#64748b" stroke-width="2.5" stroke-linecap="round"/>
                    <path d="M98 25V46M84 44H98" stroke="#dc2626" stroke-width="3.5" stroke-linecap="round"/>
                    <path d="M86 45L83 59M95 45L98 59" stroke="#64748b" stroke-width="2.5" stroke-linecap="round"/>
                    <path d="M39 36H81M60 36V59M49 59H71" stroke="#475569" stroke-width="3.5" stroke-linecap="round"/>
                    <rect x="57" y="21" width="6" height="13" rx="1.5" fill="#94a3b8"/>
                    <rect x="58.5" y="17" width="3" height="4" rx="1" fill="#64748b"/>
                  </svg>
                </div>
              <?php } ?>
            </div>

            <div class="siva-actions">
              <?php if ($status === 0) { ?>
                <a href="start_order.php?id=<?php echo urlencode($id); ?>" class="siva-btn siva-btn-navy">
                  Vender
                </a>
              <?php } else { ?>
                <a href="pagar.php?id=<?php echo urlencode($id); ?>&op=det&max=<?php echo urlencode($max); ?>" class="siva-btn siva-btn-navy">
                  Pagar
                </a>
                <a href="../recibo1/conta.php?id=<?php echo urlencode($max); ?>" target="_blank" class="siva-btn siva-btn-secondary">
                  Conta
                </a>
                <a href="editorder.php?id=<?php echo urlencode($max); ?>" class="siva-btn siva-btn-secondary">
                  Detalhes
                </a>
              <?php } ?>
            </div>
          </article>
        <?php } ?>
      </section>
    <?php } else { ?>
      <section class="siva-empty-state">
        <h2 style="font-family:'Plus Jakarta Sans',sans-serif;margin:0 0 0.5rem;">Nenhum caixa aberto</h2>
        <p style="color:var(--text-muted);margin:0 0 1.25rem;">
          Abra um caixa para o operador atual para iniciar o atendimento nas mesas.
        </p>
        <a href="abrir_caixa.php" class="siva-btn siva-btn-navy" style="display:inline-flex;padding:0 1.5rem;">Abrir caixa</a>
      </section>
    <?php } ?>
  </div>
</div>

<script>
  (function () {
    var filterButtons = document.querySelectorAll('.siva-filter-btn');
    var searchInput = document.getElementById('sivaSearchMesa');
    var refreshBtn = document.getElementById('sivaRefreshBtn');
    var cards = document.querySelectorAll('#sivaMesaGrid .siva-card');
    var activeFilter = '<?php echo htmlspecialchars($default_filter, ENT_QUOTES, 'UTF-8'); ?>';

    function applyFilters() {
      var query = searchInput ? searchInput.value.trim().toLowerCase() : '';
      cards.forEach(function (card) {
        var status = card.getAttribute('data-status');
        var text = card.getAttribute('data-search') || '';
        var matchesFilter = activeFilter === 'all' || status === activeFilter;
        var matchesQuery = !query || text.indexOf(query) !== -1;
        card.style.display = matchesFilter && matchesQuery ? 'flex' : 'none';
      });
    }

    filterButtons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        filterButtons.forEach(function (b) { b.classList.remove('is-active'); });
        btn.classList.add('is-active');
        activeFilter = btn.getAttribute('data-filter');
        applyFilters();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', applyFilters);
    }

    if (refreshBtn) {
      refreshBtn.addEventListener('click', function () {
        window.location.reload();
      });
    }

    applyFilters();
  })();
</script>

<?php include_once 'footer.php'; ?>
