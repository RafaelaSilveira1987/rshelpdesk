<?php
declare(strict_types=1);
function hd_export_allowed(string $mode,string $role,string $page): bool {return $mode==='global'&&$role==='super_admin'&&in_array($page,['reports','productivity'],true);}
function hd_csv_cell(mixed $value): string {
    $s=(string)$value;
    // Neutralize spreadsheet formulas even after leading whitespace/control characters.
    if(preg_match('/^[\x00-\x20]*[=+@-]/u',$s)||preg_match('/^[\t\r\n]/',$s))return "'".$s;
    return $s;
}
function hd_csv_write($stream,array $headers,array $records): void {
    fwrite($stream,"\xEF\xBB\xBF");
    fputcsv($stream,$headers,';','"','');
    foreach($records as $record)fputcsv($stream,array_map('hd_csv_cell',$record),';','"','');
}
function hd_console_export(string $page,?int $tid): void {
    if($page==='reports'){$headers=['Empresa','Total','Na fila','Em atendimento','Finalizados'];$keys=['company','total','queued','working','finished'];$data=console_report($tid);}
    else{$headers=['Empresa','Técnico','Vínculo','Total atribuído','Em atendimento','Finalizados'];$keys=['company','item','state','total','working','finished'];$data=console_directory('productivity',$tid);}
    $records=[];foreach($data as $row){$record=[];foreach($keys as $k)$record[]=$k==='state'?($row[$k]==='active'?'Ativo':'Inativo'):($row[$k]??'');$records[]=$record;}
    header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="rshelpdesk-'.$page.'-'.gmdate('Y-m-d').'.csv"');
    $out=fopen('php://output','wb');hd_csv_write($out,$headers,$records);fclose($out);
}
