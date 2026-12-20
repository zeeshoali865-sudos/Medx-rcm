<?php
declare(strict_types=1);
// Shared data access only; both callers must authenticate and authorize their scope.
function p2Query(string $sql,array $args=[]): PDOStatement {
    global $pdo;$s=$pdo->prepare($sql);$s->execute($args);return $s;
}
function p2Installed(): bool {
    return (int)p2Query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('medx_portal_slots','medx_portal_booking_events','medx_portal_record_releases')")->fetchColumn()===3;
}
function p2Scope(array $a): array {return [(int)$a['organization_id'],(int)$a['practice_id'],(int)$a['patient_id']];}
function p2Id($v): int {return is_scalar($v)?(int)filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):0;}
function p2Label(string $v): string{return ucwords(str_replace('_',' ',$v));}
function p2DateTime(?string $v,string $tz): string {
    if(!$v)return '—';try{return (new DateTimeImmutable($v,new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($tz))->format('M j, Y · g:i A T');}catch(Throwable $e){return $v.' UTC';}
}
function p2Kinds(): array {
    return [
        'soap'=>['Visit notes','clinical.view'],
        'problem'=>['Problems & allergies','clinical.view'],
        'order'=>['Laboratory & imaging results','orders.view'],
        'medication'=>['Medication history','medications.view'],
        'immunization'=>['Immunizations','immunizations.view'],
        'intake'=>['Vital signs & intake','intake.view'],
        'document'=>['Verified documents','documents.view']
    ];
}
/** No source table identifiers come from user input. Returned fields are patient-facing allowlists. */
function p2SourceRows(array $scope,string $kind,?int $id=null,int $page=1): array {
    $sql=match($kind){
        'soap'=>"SELECT r.id,r.subjective,r.objective,r.assessment,r.plan,r.finalized_at AS record_date FROM medx_chart_notes r WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.status='finalized'",
        'problem'=>"SELECT r.id,r.item_type,r.item_name,r.details,r.status,r.created_at AS record_date FROM medx_chart_items r WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.status IN ('active','inactive')",
        'order'=>"SELECT r.id,r.order_type,r.order_name,r.result_text,r.result_date AS record_date FROM medx_clinical_orders r WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.status='reviewed'",
        'medication'=>"SELECT r.id,r.medication_name,r.strength,r.directions,r.status,r.created_at AS record_date FROM medx_medication_records r WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.record_type='history' AND r.status IN ('recorded','inactive')",
        'immunization'=>"SELECT r.id,r.vaccine_name,r.source,r.manufacturer,r.lot_number,r.notes,r.administered_on AS record_date FROM medx_immunizations r WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.status='recorded'",
        'intake'=>"SELECT r.id,r.systolic_mmhg,r.diastolic_mmhg,r.pulse_bpm,r.respiratory_rate,r.temperature_c,r.oxygen_saturation,r.weight_kg,r.height_cm,r.allergy_history,r.medication_history,r.intake_note,r.finalized_at AS record_date FROM medx_visit_intake r JOIN medx_visits v ON v.id=r.visit_id AND v.organization_id=r.organization_id AND v.practice_id=r.practice_id WHERE r.organization_id=? AND r.practice_id=? AND v.patient_id=? AND r.status='finalized' AND v.status<>'cancelled'",
        'document'=>"SELECT r.id,r.document_title,r.document_date AS record_date,c.category_slug,c.category_name,v.id AS version_id,v.stored_filename,v.mime_type,v.file_extension,v.file_size,v.file_hash FROM patient_documents r JOIN document_categories c ON c.id=r.category_id JOIN patient_document_versions v ON v.document_id=r.id AND v.organization_id=r.organization_id AND v.practice_id=r.practice_id AND v.patient_id=r.patient_id AND v.version_number=(SELECT MAX(x.version_number) FROM patient_document_versions x WHERE x.document_id=r.id AND x.organization_id=r.organization_id AND x.practice_id=r.practice_id AND x.patient_id=r.patient_id) WHERE r.organization_id=? AND r.practice_id=? AND r.patient_id=? AND r.status='active' AND r.verification_status='verified'",
        default=>throw new DomainException('Unknown record category.')
    };
    if($id!==null){$sql.=' AND r.id=?';$scope[]=$id;}
    $offset=(min(10000,max(1,$page))-1)*50;
    return p2Query($sql.' ORDER BY r.id DESC LIMIT '.($id===null?'51 OFFSET '.$offset:'1'),$scope)->fetchAll();
}
function p2Snapshot(string $kind,array $r): array {
    $title=match($kind){'soap'=>'Finalized visit note','problem'=>$r['item_name'],'order'=>$r['order_name'],'medication'=>$r['medication_name'],'immunization'=>$r['vaccine_name'],'intake'=>'Finalized intake record','document'=>$r['document_title']};
    $fields=match($kind){
        'soap'=>['Subjective'=>$r['subjective'],'Objective'=>$r['objective'],'Assessment'=>$r['assessment'],'Plan'=>$r['plan']],
        'problem'=>['Category'=>p2Label($r['item_type']),'Status'=>p2Label($r['status']),'Details'=>$r['details']],
        'order'=>['Category'=>p2Label($r['order_type']),'Reviewed result'=>$r['result_text']],
        'medication'=>['Strength'=>$r['strength'],'Recorded directions'=>$r['directions'],'History status'=>p2Label($r['status'])],
        'immunization'=>['Source'=>p2Label($r['source']),'Manufacturer'=>$r['manufacturer'],'Lot'=>$r['lot_number'],'Notes'=>$r['notes']],
        'intake'=>['Blood pressure'=>($r['systolic_mmhg']??'—').'/'.($r['diastolic_mmhg']??'—').' mmHg','Pulse (bpm)'=>$r['pulse_bpm'],'Respiratory rate'=>$r['respiratory_rate'],'Temperature (°C)'=>$r['temperature_c'],'SpO₂ (%)'=>$r['oxygen_saturation'],'Weight (kg)'=>$r['weight_kg'],'Height (cm)'=>$r['height_cm'],'Allergy history'=>$r['allergy_history'],'Medication history'=>$r['medication_history'],'Intake notes'=>$r['intake_note']],
        'document'=>['Category'=>$r['category_name'],'Version'=>$r['version_id']],
    };
    // Hash the exact allowlisted source row, including document version/hash. Any change hides old release.
    return ['title'=>$title,'date'=>$r['record_date'],'fields'=>$fields,'hash'=>hash('sha256',json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE))];
}
function p2ReleaseCurrent(array $scope,array $release): ?array {
    $kind=$release['record_type'];
    $rows=p2SourceRows($scope,$kind,(int)$release['source_id']);
    if(!$rows)return null;
    $row=$rows[0];$s=p2Snapshot($kind,$row);
    return hash_equals($release['source_hash'],$s['hash'])?['snapshot'=>$s,'row'=>$row]:null;
}
