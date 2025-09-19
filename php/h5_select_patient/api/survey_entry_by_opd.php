<?php
// survey_entry_by_opd.php
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require_key();

$opd_visit_id = isset($_GET['opd_visit_id']) ? trim($_GET['opd_visit_id']) : '';
$debug_flag = isset($_GET['debug']) ? strtolower(trim($_GET['debug'])) : '';
$DEBUG = in_array($debug_flag, ['1','true','on','yes'], true);

if ($opd_visit_id === '') {
  json_out(['ok'=>false, 'error'=>'missing opd_visit_id'], 400);
}

try {
  $pdo = pdo_pg(HIS_DSN, HIS_USER, HIS_PASS);

  // 1) 找到这次门诊的患者ID与就诊时间（结账时间）
  $sql_opd = <<<'SQL'
SELECT
  vac1.vac01::text AS vac01,
  vac1.vaa01::text AS vaa01,
  (SELECT v.vak13 FROM v_vak_full v WHERE v.vaa07 = vac1.vac01 AND v.vak06 = 1 LIMIT 1) AS reg_time,
  (SELECT bck1_1.bck03 FROM bck1 bck1_1 WHERE bck1_1.bck01 = vac1.bck01a) AS dept_name,
  vac1.bce03d AS doctor_name
FROM vac1
WHERE vac1.vac01::text = ?
LIMIT 1
SQL;

  $st = $pdo->prepare($sql_opd);
  $st->execute([$opd_visit_id]);
  $opd = $st->fetch(PDO::FETCH_ASSOC);

  if (!$opd) {
    json_out(['ok'=>false, 'error'=>'opd visit not found'], 404);
  }

  $vaa01 = (string)($opd['vaa01'] ?? '');
  $reg_time = $opd['reg_time'] ?? null;

  // 2) 查前后30天内最近的一次住院（按入院时间与中心时间的绝对差排序）
  $sql_ipd = null;
  $ipd = null;

  if ($vaa01 !== '') {
    $center_ts = $reg_time ?: date('Y-m-d 00:00:00');

    $sql_ipd = <<<'SQL'
SELECT
  vae1.vae01::text AS vae01,
  vae1.vaa01::text AS vaa01,
  vae1.vae11      AS admit_date,
  vae1.vae26      AS discharge_date,
  (SELECT bck3.bck03 FROM bck1 bck3 WHERE bck3.bck01 = vae1.bck01b) AS admit_dept_name,
  (SELECT bck4.bck03 FROM bck1 bck4 WHERE bck4.bck01 = vae1.bck01a) AS ward_name,
  ABS(EXTRACT(EPOCH FROM (vae1.vae11 - :center::timestamp))) AS diff_seconds
FROM vae1
WHERE vae1.vaa01 = :vaa01
  AND vae1.vae44 <> '9'
  AND vae1.vae11 >= (:center::timestamp - interval '30 days')
  AND vae1.vae11 <  (:center::timestamp + interval '30 days')
ORDER BY diff_seconds ASC, vae1.vae11 DESC
LIMIT 1
SQL;

    $st2 = $pdo->prepare($sql_ipd);
    $st2->execute([':vaa01'=>$vaa01, ':center'=>$center_ts]);
    $ipd = $st2->fetch(PDO::FETCH_ASSOC);
  }

  $resp = [
    'ok' => true,
    'opd' => [
      'vac01'       => (string)$opd['vac01'],
      'vaa01'       => $vaa01,
      'reg_time'    => $reg_time,
      'dept_name'   => $opd['dept_name'] ?? null,
      'doctor_name' => $opd['doctor_name'] ?? null,
      'center_ts'   => $reg_time, // 便于前端调试显示
    ],
    'ipd_recent' => $ipd ? [
      'vae01'         => (string)$ipd['vae01'],
      'admit_date'    => $ipd['admit_date'] ?? null,
      'discharge_date'=> $ipd['discharge_date'] ?? null,
      'admit_dept'    => $ipd['admit_dept_name'] ?? null,
      'ward_name'     => $ipd['ward_name'] ?? null,
    ] : null
  ];

  if ($DEBUG) {
    $resp['debug'] = [
      'sql_opd' => $sql_opd,
      'sql_ipd' => $sql_ipd,
      'params'  => [
        'opd_visit_id' => $opd_visit_id,
        'vaa01'        => $vaa01,
        'center_ts'    => $reg_time ?: '(today 00:00:00)',
        'window'       => '[-30d, +30d] by admit_date',
      ]
    ];
  }

  json_out($resp);

} catch (Throwable $e) {
  json_out(['ok'=>false, 'error'=>$e->getMessage()], 500);
}
