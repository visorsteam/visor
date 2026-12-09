<?php
require_once '../dbconnect.php';
require_once '../session.php';
require_once '../dompdf/autoload.inc.php'; // Caminho: /sistema/dompdf/autoload.inc.php

use Dompdf\Dompdf;
use Dompdf\Options;

$id = intval($_GET['id'] ?? 0);
if($id == 0) die("ID inválido");

// 1. BUSCAR DADOS
$sql = "SELECT i.*, i.usuario_id 
                  FROM inventario i 
                  ORDER BY i.id DESC";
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

// 2. MONTAR HTML PRO PDF
$html = '
<!DOCTYPE html>
<html>
<head>
  <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
  <title>Relatório Inventário #'.$id.'</title>
  <style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; }
    h2, h4 { text-align: center; margin: 2px 0; }
    .header-rel { border-bottom: 2px solid #333; padding-bottom: 10px; margin-bottom: 15px; }
    table { width: 100%; border-collapse: collapse; font-size: 9px; }
    th, td { border: 1px solid #ddd; padding: 4px; }
    th { background-color: #f2f2f2; }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .danger { background-color: #f2dede; }
    .success { background-color: #dff0d8; }
  </style>
</head>
<body>

  <div class="header-rel">
    <h2>RELATÓRIO DE INVENTÁRIO FÍSICO</h2>
    <h4>#'.$inv['id'].' - Status: '.strtoupper($inv['status']).'</h4>
  </div>

  <table style="border:none; margin-bottom:15px">
    <tr>
      <td style="border:none; width:50%">
        <b>Data Início:</b> '.date('d/m/Y H:i', strtotime($inv['data_inicio'])).'<br>
        <b>Data Fim:</b> '.($inv['data_fim'] ? date('d/m/Y H:i', strtotime($inv['data_fim'])) : 'Em aberto').'<br>
        <b>Responsável:</b> '.htmlspecialchars($inv['usuario_nome'] ?? 'N/A').'
      </td>
      <td style="border:none; width:50%; text-align:right">
        <b>Total Quebras:</b> MT '.number_format($inv['total_quebra_valor'], 2, ',', '.').'<br>
        <b>Total Diferença:</b> MT '.number_format($inv['total_dif_valor'], 2, ',', '.').'<br>
        <b style="font-size:12px">RESULTADO LÍQUIDO:</b> <b style="font-size:12px">MT '.number_format($inv['perda_total_valor'], 2, ',', '.').'</b>
      </td>
    </tr>
  </table>

  <table>
    <thead>
      <tr>
        <th>Código</th><th>Produto</th><th class="text-right">Custo</th>
        <th class="text-center">Sistema</th><th class="text-center">Quebras</th>
        <th class="text-center">Esperado</th><th class="text-center">Física</th>
        <th class="text-center">Dif</th><th class="text-center">Ajuste</th><th class="text-right">Val Ajuste</th>
      </tr>
    </thead>
    <tbody>';

foreach($itens as $item) {
    $row_class = $item['diferenca_qtd'] < 0 ? 'danger' : ($item['diferenca_qtd'] > 0 ? 'success' : '');
    $ajuste = $item['diferenca_ajustada'] != 0 ? ($item['diferenca_ajustada'] > 0 ? '+' : '') . $item['diferenca_ajustada'] : '-';
    $val_ajuste = $item['valor_ajustado'] != 0 ? ($item['valor_ajustado'] > 0 ? '+' : '') . number_format($item['valor_ajustado'], 2, ',', '.') : '-';
    
    $html .= '
      <tr class="'.$row_class.'">
        <td>'.$item['codigo'].'</td>
        <td>'.htmlspecialchars($item['nome']).'</td>
        <td class="text-right">'.number_format($item['custo_unitario'], 2, ',', '.').'</td>
        <td class="text-center">'.$item['qtd_sistema'].'</td>
        <td class="text-center">'.$item['qtd_quebra_registada'].'</td>
        <td class="text-center"><b>'.$item['qtd_esperada'].'</b></td>
        <td class="text-center"><b>'.$item['qtd_fisica'].'</b></td>
        <td class="text-center"><b>'.($item['diferenca_qtd'] > 0 ? '+' : '').$item['diferenca_qtd'].'</b></td>
        <td class="text-center"><b>'.$ajuste.'</b></td>
        <td class="text-right">'.$val_ajuste.'</td>
      </tr>';
}

$html .= '
    </tbody>
  </table>
</body>
</html>';

// 3. GERAR PDF
$options = new Options();
$options->set('isRemoteEnabled', true); // Pra carregar CSS/Imagens se precisar
$options->set('defaultFont', 'DejaVu Sans'); // Fonte com acento PT-BR

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'landscape'); // Paisagem = melhor pra tabela larga
$dompdf->render();
$dompdf->stream("Inventario_{$id}.pdf", ["Attachment" => true]); // true = Força download
exit;