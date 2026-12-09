<?php
ob_start(); 
include_once '../dbconnect.php'; 
include_once "../session.php";

$id = intval($_GET['id'] ?? 0);
if($id == 0) die("ID inválido");

$sql = "SELECT i.*, i.usuario_id 
                  FROM inventario i 
                  ORDER BY i.id DESC";
          $stmt = $pdo->query($sql);
$inv = $stmt->fetch(PDO::FETCH_ASSOC);
if(!$inv) die("Inventário não encontrado");

$sql_itens = "SELECT i.*, p.pid as codigo, p.pname as nome, 
              (i.qtd_sistema - i.qtd_quebra_registada) as qtd_esperada,
              (i.qtd_fisica - (i.qtd_sistema - i.qtd_quebra_registada)) as diferenca_qtd,
              ((i.qtd_fisica - (i.qtd_sistema - i.qtd_quebra_registada)) * i.custo_unitario) as diferenca_valor,
              (i.diferenca_ajustada * i.custo_unitario) as valor_ajustado
              FROM inventario_itens i 
              JOIN tbl_product p ON i.produto_id = p.pid 
              WHERE i.inventario_id = ? 
              ORDER BY p.pname ASC";
$stmt_itens = $pdo->prepare($sql_itens);
$stmt_itens->execute([$id]);
$itens = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);

$is_print = isset($_GET['print']);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <title>Relatório Inventário #<?= $id ?></title>
  <link rel="stylesheet" href="../bootstrap/css/bootstrap.min.css">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { -webkit-print-color-adjust: exact; }
      .table { font-size: 11px; }
    }
    .header-rel { border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 20px; }
  </style>
</head>
<body>
<div class="container-fluid" style="padding:20px;">
  
  <?php if(!$is_print): ?>
  <div class="no-print" style="margin-bottom:15px">
    <button onclick="window.print()" class="btn btn-primary"><i class="fa fa-print"></i> Imprimir</button>
    <a href="inventario_relatorio.php" class="btn btn-default"><i class="fa fa-arrow-left"></i> Voltar</a>
  </div>
  <?php endif; ?>

  <div class="header-rel text-center">
    <h2>RELATÓRIO DE INVENTÁRIO FÍSICO</h2>
    <h4>#<?= $inv['id'] ?> - Status: <?= strtoupper($inv['status']) ?></h4>
  </div>

  <div class="row" style="margin-bottom:20px">
    <div class="col-xs-6">
      <b>Data Início:</b> <?= date('d/m/Y H:i', strtotime($inv['data_inicio'])) ?><br>
      <b>Data Fim:</b> <?= $inv['data_fim'] ? date('d/m/Y H:i', strtotime($inv['data_fim'])) : 'Em aberto' ?><br>
      <b>Responsável:</b> <?= htmlspecialchars($inv['usuario_nome'] ?? 'N/A') ?>
    </div>
    <div class="col-xs-6 text-right">
      <b>Total Quebras:</b> MT <?= number_format($inv['total_quebra_valor'], 2, ',', '.') ?><br>
      <b>Total Diferença:</b> MT <?= number_format($inv['total_dif_valor'], 2, ',', '.') ?><br>
      <b class="lead">RESULTADO LÍQUIDO:</b> <b class="lead">MT <?= number_format($inv['perda_total_valor'], 2, ',', '.') ?></b>
    </div>
  </div>

  <table class="table table-bordered table-condensed">
    <thead>
      <tr class="active">
        <th>Código</th><th>Produto</th><th class="text-right">Custo</th>
        <th class="text-center">Sistema</th><th class="text-center">Quebras</th>
        <th class="text-center">Esperado</th><th class="text-center">Física</th>
        <th class="text-center">Dif</th><th class="text-center">Ajuste</th><th class="text-right">Val Ajuste</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($itens as $item): ?>
      <tr class="<?= $item['diferenca_qtd'] < 0 ? 'danger' : ($item['diferenca_qtd'] > 0 ? 'success' : '') ?>">
        <td><?= $item['codigo'] ?></td>
        <td><?= $item['nome'] ?></td>
        <td class="text-right"><?= number_format($item['custo_unitario'], 2, ',', '.') ?></td>
        <td class="text-center"><?= $item['qtd_sistema'] ?></td>
        <td class="text-center"><?= $item['qtd_quebra_registada'] ?></td>
        <td class="text-center"><b><?= $item['qtd_esperada'] ?></b></td>
        <td class="text-center"><b><?= $item['qtd_fisica'] ?></b></td>
        <td class="text-center"><b><?= ($item['diferenca_qtd'] > 0 ? '+' : '') . $item['diferenca_qtd'] ?></b></td>
        <td class="text-center"><b class="<?= $item['diferenca_ajustada'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= $item['diferenca_ajustada'] != 0 ? ($item['diferenca_ajustada'] > 0 ? '+' : '') . $item['diferenca_ajustada'] : '-' ?></b></td>
        <td class="text-right"><?= $item['valor_ajustado'] != 0 ? ($item['valor_ajustado'] > 0 ? '+' : '') . number_format($item['valor_ajustado'], 2, ',', '.') : '-' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <?php if($is_print): ?>
  <script> window.onload = function() { window.print(); } </script>
  <?php endif; ?>

</div>
</body>
</html>
<?php ob_end_flush(); ?>