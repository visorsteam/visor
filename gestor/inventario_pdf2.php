<?php
include_once '../dbconnect.php';
include_once '../conexao.php';
require_once '../dompdf/autoload.inc.php';
use Dompdf\Dompdf;

$id = intval($_GET['id'] ?? 0);
if ($id == 0) { die("ID inválido"); }

// 1. Dados da Empresa
$sql3 = mysqli_query($mysqli,"SELECT * FROM empresa LIMIT 1");
$res3 = mysqli_fetch_array($sql3);
$nome_db = $res3['nome'];
$nuit_db = $res3['nuit'];
$contacto_db = $res3['contacto'];
$endereco_db = $res3['endereco'] ?? 'N/A';

// 1. LOGO: Sair 1 pasta da /gestor e entrar em /images/maphezu.png
$logo_path = $_SERVER['DOCUMENT_ROOT'].'/sivaerpV2-main/images/maphezu.png'; 

// 2. Dados do Inventário
$stmt_inv = $pdo->prepare("SELECT * FROM inventario WHERE id = ?");
$stmt_inv->execute([$id]);
$inv = $stmt_inv->fetch(PDO::FETCH_ASSOC);
if(!$inv){ die("Inventário não encontrado"); }

// 3. Itens do Inventário
$sql_itens = "SELECT i.*, p.pid as codigo, p.pname as nome, 
              (i.qtd_sistema - i.qtd_quebra_registada) as qtd_esperada,
              (i.qtd_fisica - (i.qtd_sistema - i.qtd_quebra_registada)) as diferenca_qtd,
              ((i.qtd_fisica - (i.qtd_sistema - i.qtd_quebra_registada)) * i.custo_unitario) as diferenca_valor,
              i.diferenca_ajustada
              FROM inventario_itens i 
              JOIN tbl_product p ON i.produto_id = p.pid 
              WHERE i.inventario_id = ? 
              ORDER BY p.pname ASC";
$stmt_itens = $pdo->prepare($sql_itens);
$stmt_itens->execute([$id]);
$itens = $stmt_itens->fetchAll(PDO::FETCH_ASSOC);

// 4. Totais
$total_quebras = 0;
$total_diferenca = 0;
foreach ($itens as $item) {
    $total_quebras += ($item['qtd_quebra_registada'] * $item['custo_unitario']);
    $total_diferenca += $item['diferenca_valor'];
}
$total_perda = $total_quebras + $total_diferenca;

// 5. Datas
$mes=date('m'); $dia=date('d'); $ano=date('Y');
$meses = ['01'=>'Janeiro','02'=>'Fevereiro','03'=>'Março','04'=>'Abril','05'=>'Maio','06'=>'Junho','07'=>'Julho','08'=>'Agosto','09'=>'Setembro','10'=>'Outubro','11'=>'Novembro','12'=>'Dezembro'];
$mes_ext = $meses[$mes] ?? $mes;
$data_impressao = date('d/m/Y H:i');

// 6. Montar HTML do PDF
$html = '<!DOCTYPE html><html><head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 20px; }
    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .text-left { text-align: left; }
    .bold { font-weight: bold; }
    .uppercase { text-transform: uppercase; }
    
    .logo-container { text-align: center; margin-bottom: 5px; } 
    .logo { width: 90px; display: inline-block; }
    .empresa-nome { font-size: 16px; margin: 0; padding: 0; line-height: 1.2; }
    .empresa-dados { font-size: 10px; line-height: 1.4; margin-top: 3px; margin-bottom: 5px; text-align: left; } /* continua esquerda */
    .titulo-doc { font-size: 14px; margin: 5px 0 3px 0; } /* 1 linha de espaço */

    table { width: 100%; border-collapse: collapse; font-size: 8.5px; margin-top: 10px; } /* Diminui fonte pra caber mais colunas */
    table, th, td { border: 1px solid #000; padding: 3px; }
    th { background-color: #d9e2f3; text-align: center; font-weight: bold; }
    .danger { background-color: #f2dede; }
    .success { background-color: #dff0d8; }
    tfoot tr { background-color: #f5f5f5; }
    .lead { font-size: 10px; }

    #footer { position: fixed; bottom: -15px; left: 0; right: 0; height: 30px; font-size: 8px; border-top: 1px solid #ccc; }
    #footer .page:after{ content: "Página " counter(page) " de " counter(pages); }
    #footer .data-imp { position: absolute; left: 0; }
    #footer .sistema { position: absolute; right: 0; }
</style>
</head><body>';

// CABEÇALHO: LOGO + NOME CENTRALIZADO + DADOS EMPRESA ESQUERDA
$html .= '<div class="logo-container">';
if(file_exists($logo_path)){
    $type = pathinfo($logo_path, PATHINFO_EXTENSION);
    $data = file_get_contents($logo_path);
    $base64 = 'data:image/' . $type . ';base64,' . base64_encode($data);
    $html .= '<img src="'.$base64.'" class="logo">';
}
$html .= '<div class="empresa-nome bold">'.$nome_db.'</div>';
$html .= '</div>'; // fecha logo-container

$html .= '<div class="empresa-dados">'; // continua alinhado à esquerda
$html .= 'NUIT: '.$nuit_db.'<br>';
$html .= 'Contacto: '.$contacto_db.'<br>';
$html .= 'Localização: '.$endereco_db;
$html .= '</div>';

// TÍTULO + PERÍODO
$html .= '<div class="text-center titulo-doc bold uppercase">Relatório de Inventário nº '.$id.'</div>';
$html .= '<div class="text-center" style="margin-bottom:15px;">Período: '.date('d/m/Y H:i', strtotime($inv['data_inicio'])).' até '.($inv['data_fim'] ? date('d/m/Y H:i', strtotime($inv['data_fim'])) : 'EM ABERTO').'</div>';

// TABELA - NOVA COLUNA STOCK FINAL
$html .= '<table>';  
$html .= '<thead><tr>
<th width="45" class="bold">Código</th>
<th class="bold">Produto</th>
<th width="55" class="bold">Custo MT</th>
<th width="45" class="bold">Sistema</th>
<th width="45" class="bold">Quebras</th>
<th width="45" class="bold">Q. Física</th>
<th width="45" class="bold">Dif Qtd</th>
<th width="45" class="bold">Ajuste</th>
<th width="45" class="bold">Stock Final</th> <!-- NOVA COLUNA -->
<th width="65" class="bold">Dif Valor MT</th>
</tr></thead><tbody>';

foreach($itens as $item){
    $row_class = $item['diferenca_qtd'] < 0 ? 'danger' : ($item['diferenca_qtd'] > 0 ? 'success' : '');
    
    // Ajuste: + entrada, - saída
    $ajuste_qtd = intval($item['diferenca_ajustada']);
    $ajuste_txt = $ajuste_qtd == 0 ? '-' : ($ajuste_qtd > 0 ? '+'.$ajuste_qtd : $ajuste_qtd);
    $ajuste_class = $ajuste_qtd > 0 ? 'success' : ($ajuste_qtd < 0 ? 'danger' : '');

    // 2. STOCK FINAL = Q.Física + Ajuste
    $stock_final = $item['qtd_fisica'] + $ajuste_qtd;

    $html .= '<tr class="'.$row_class.'">';
    $html .= '<td class="text-center">'.$item['codigo'].'</td>';
    $html .= '<td>'.$item['nome'].'</td>';
    $html .= '<td class="text-right">'.number_format($item['custo_unitario'],2,',','.').'</td>';
    $html .= '<td class="text-center">'.$item['qtd_sistema'].'</td>';
    $html .= '<td class="text-center">'.$item['qtd_quebra_registada'].'</td>';
    $html .= '<td class="text-center bold">'.$item['qtd_fisica'].'</td>';
    $html .= '<td class="text-center bold">'.($item['diferenca_qtd'] > 0 ? '+' : '').$item['diferenca_qtd'].'</td>';
    $html .= '<td class="text-center bold '.$ajuste_class.'">'.$ajuste_txt.'</td>';
    $html .= '<td class="text-center bold">'.$stock_final.'</td>'; // NOVA COLUNA
    $html .= '<td class="text-right bold">'.number_format($item['diferenca_valor'],2,',','.').'</td>';
    $html .= '</tr>';
}
$html .= '</tbody>';

$html .= '<tfoot>';
$html .= '<tr><td colspan="9" class="text-right bold">1. Total Quebras Registadas:</td><td class="text-right bold">'.number_format($total_quebras,2,',','.').' MT</td></tr>';
$html .= '<tr><td colspan="9" class="text-right bold">2. Total Diferença de Inventário:</td><td class="text-right bold">'.number_format($total_diferenca,2,',','.').' MT</td></tr>';
$html .= '<tr><td colspan="9" class="text-right bold lead">3. PERDA TOTAL = 1 + 2:</td><td class="text-right bold lead">'.number_format($total_perda,2,',','.').' MT</td></tr>';
$html .= '</tfoot>';
$html .= '</table><br><br>';

$html .= '<div class="text-center">'.$nome_db.', aos '.$dia.' de '.$mes_ext.' de '.$ano.'<br><br><br>O RESPONSÁVEL<br><br>_________________________________</div>';

$html .= '<div id="footer">
    <span class="data-imp">Impresso em: '.$data_impressao.'</span>
    <span class="sistema">SiVA Software - Inventário #'.$id.'</span>
    <span class="page" style="text-align:center; display:block;"></span>
</div>';    

$html .= '</body></html>';

$options = new \Dompdf\Options();
$options->set('isRemoteEnabled', true);
$options->set('defaultFont', 'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4','landscape');
$dompdf->render();
$dompdf->stream("Inventario_".$id.".pdf", array("Attachment" => false));
?>