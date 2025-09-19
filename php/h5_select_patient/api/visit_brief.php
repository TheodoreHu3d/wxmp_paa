<?php
// api/visit_brief.php — 通过就诊ID获取最小必要信息，供 survey_router 在无 sessionStorage 时补全
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require_key();

$type = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : '';
$visit_id = isset($_GET['visit_id']) ? trim($_GET['visit_id']) : '';
$debug_flag = isset($_GET['debug']) ? strtolower(trim($_GET['debug'])) : '';
$DEBUG = in_array($debug_flag, ['1','true','on','yes'], true);

if (!in_array($type, ['opd','ipd'], true)) {
  json_out(['ok'=>false,'error'=>'invalid type'], 400);
}
if ($visit_id === '') {
  json_out(['ok'=>false,'error'=>'missing visit_id'], 400);
}

try {
  $pdo = pdo_pg(HIS_DSN, HIS_USER, HIS_PASS);

  if ($type === 'opd') {
    // 门诊：vac1 + vaa1 + v_vak_full（拿结账时间作为就诊日期）
    $sql = <<<'SQL'
SELECT
  vac1.vac01::text AS visit_id,
  vaa1.vaa05       AS name,
  vaa1.vaa35       AS mobile,
  (SELECT bck1_1.bck03 FROM bck1 bck1_1 WHERE bck1_1.bck01 = vac1.bck01a) AS dept_name,
  (SELECT v.vak13 FROM v_vak_full v WHERE v.vaa07 = vac1.vac01 AND v.vak06 = 1 LIMIT 1) AS visit_time
FROM vac1
JOIN vaa1 ON vaa1.vaa01 = vac1.vaa01
WHERE vac1.vac01::text = ?
LIMIT 1
SQL;
  } else {
    // 住院：vae1 + vaa1（入院时间=visit_time，另取出院时间）
    $sql = <<<'SQL'
SELECT
  vae1.vae01::text AS visit_id,
  vaa1.vaa05       AS name,
  vaa1.vaa35       AS mobile,
  (SELECT bck3.bck03 FROM bck1 bck3 WHERE bck3.bck01 = vae1.bck01b) AS dept_name,
  (SELECT bck4.bck03 FROM bck1 bck4 WHERE bck4.bck01 = vae1.bck01a) AS ward_name,
  vae1.vae11 AS visit_time,       -- 入院时间
  vae1.vae26 AS discharge_time    -- 出院时间（可能为空）
FROM vae1
JOIN vaa1 ON vaa1.vaa01 = vae1.vaa01
WHERE vae1.vae01::text = ?
LIMIT 1
SQL;
  }

  $st = $pdo->prepare($sql);
  $st->execute([$visit_id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  if (!$row) {
    json_out(['ok'=>false, 'error'=>'visit not found'], 404);
  }

  // 标准化日期 YYYY-MM-DD
  $fmt = function($t){ $ts = $t ? strtotime($t) : false; return $ts!==false ? date('Y-m-d',$ts) : ''; };
  $visit_time = $row['visit_time'] ?? '';
  $dis_time   = $row['discharge_time'] ?? '';

  $resp = [
    'ok' => true,
    'type' => $type,
    'visit' => [
      'visit_id'       => (string)$row['visit_id'],
      'name'           => $row['name'] ?? null,
      'mobile'         => $row['mobile'] ?? null,
      'dept_name'      => $row['dept_name'] ?? null,
      'ward_name'      => $row['ward_name'] ?? null,
      'visit_date'     => $fmt($visit_time),   // 门诊=结账/就诊日；住院=入院日
      'discharge_date' => $fmt($dis_time),     // 住院：出院日（可能为空）
    ]
  ];

  if ($DEBUG) $resp['debug'] = ['sql'=>$sql, 'params'=>[$visit_id]];
  json_out($resp);

} catch (Throwable $e) {
  json_out(['ok'=>false, 'error'=>$e->getMessage()], 500);
}
