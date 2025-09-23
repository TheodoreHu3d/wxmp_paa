<?php
// visits_list.php — 根据 VAA01 返回门诊(VAC1)/住院(VAE1)记录（PostgreSQL，使用定制SQL，调试输出）
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require_key();

$vaa01 = isset($_GET['vaa01']) ? trim($_GET['vaa01']) : '';
$debug_flag = isset($_GET['debug']) ? strtolower(trim($_GET['debug'])) : '';
$DEBUG = in_array($debug_flag, ['1','true','on','yes'], true);

if ($vaa01 === '') {
  json_out(['ok'=>false,'error'=>'missing vaa01'], 400);
}

try {
  // 获取数据库连接
  $pdo = pdo_pg(HIS_DSN, HIS_USER, HIS_PASS);
  
  // ===== 门诊 SQL（联查满意度：门诊满意度调查表，键=就诊id=vac1.vac01） =====
  $sql_opd = <<<'SQL'
SELECT
  vac1.vaa01,
  vac1.vac01 AS "就诊id",
  vaa1.vaa05 AS "患者姓名",
  vaa1.vaa03 AS "门诊号",
  CASE WHEN bbk_func_ghcfz(vac1.vac01, 2) IS NULL THEN '初诊'::character varying
       ELSE bbk_func_ghcfz(vac1.vac01, 2)
  END AS "初复诊",
  CASE WHEN vac1.bcb03a::text ~~* '%专家%'::text THEN '专家号'::text ELSE '普通号'::text END AS "挂号类别",
  vak1.vak13 AS "结账时间",
  vak1.vak13::date AS "结账日期",
  CASE WHEN to_char(COALESCE(a.status_update_time, vak1.vak13), 'hh24:mi:ss'::text) <= '12:00:00'::text THEN '上午'::text ELSE '下午'::text END AS "时间",
  (SELECT bck1_1.bck03 FROM bck1 bck1_1 WHERE bck1_1.bck01 = vac1.bck01a) AS "挂号科室",
  vac1.bce03d AS "挂号医师",
  CASE WHEN vac1.bdp02::text ~~ '%\%%'::text THEN '商保'::character varying ELSE vac1.bdp02 END AS "病人类型",
  vac1.bdp02 AS "病人类别",
  CASE WHEN iar1.iar01 IS NOT NULL THEN '医保'::text ELSE '非医保'::text END AS "是否医保",
  CASE WHEN iar1.iaa01 = 137 THEN '本地'::text WHEN iar1.iaa01 = 898 THEN '异地'::text ELSE '非医保'::text END AS "医保类型",
  CASE WHEN vac4.vac01 IS NULL THEN '未预约'::text ELSE '预约'::text END AS "预约状态",
  b."省、直辖市" AS "省",
  vak1.vak01a AS "是否有效记录",
  -- ⭐ 新增：满意度字段
  opd_survey."提交时间" AS "满意度提交时间",
  CASE WHEN opd_survey."就诊号" IS NULL THEN 0 ELSE 1 END AS "已评价"
FROM vac1
JOIN vaa1 ON vac1.vaa01 = vaa1.vaa01
JOIN v_vak_full vak1 ON vac1.vac01 = vak1.vaa07 AND vak1.vak06 = 1
LEFT JOIN bck1 ON vac1.bck01a = bck1.bck01
LEFT JOIN iar1 ON vac1.vac01 = iar1.vaa07 AND iar1.iar32 <> 2
LEFT JOIN vac4 ON vac1.vac01 = vac4.vac01
LEFT JOIN arion.patient_queue_ext a ON vac1.vac01::character varying::text = a.treat_id::character varying::text
LEFT JOIN "手机号段" b ON "left"(vaa1.vaa35::text, 7) = b."号段"::text
-- ⭐ 新增：门诊满意度联查（就诊号=就诊id=vac1.vac01）
LEFT JOIN arion_basb."门诊满意度调查表" opd_survey
       ON opd_survey."就诊号"::text = vac1.vac01::text
WHERE vaa1.vaa05::text !~~ '%测试%'::text
  AND (vaa1.vaa05::text <> ALL (ARRAY['1'::character varying, '111'::character varying, '121'::character varying, '1231'::character varying, 'cs2'::character varying]::text[]))
  AND (vac1.vac09 <> ALL (ARRAY['-1'::integer, '-3'::integer]))
  AND ((vac1.bce03d::text <> ALL (ARRAY['坐标'::character varying, '坐标张'::character varying, '李鹏洋'::character varying, '沈可'::character varying, '测试主诊医生'::character varying, '测试核心主管医生'::character varying, '胡亚萝'::character varying]::text[])) OR vac1.bce03d IS NULL)
  AND vak1.vak01a = 0
  AND vaa1.vaa01 = ?
ORDER BY "结账时间" DESC NULLS LAST
LIMIT 200
SQL;

  // ===== 住院 SQL（联查满意度：住院满意度调查表，键=就诊id=vae1.vae01） =====
  $sql_ipd = <<<'SQL'
WITH aa AS (
  SELECT bqrz."就诊id", count(*) AS "天数"
  FROM bqrz
  GROUP BY bqrz."就诊id"
)
SELECT DISTINCT
  vae1.vaa01,
  vae1.vae01 AS "就诊id",
  vaa1.vaa05 AS "患者姓名",
  vaa1.vaa10 AS "年龄",
  CASE
    WHEN vaa1.abw01::text = '1'::text THEN '男'::text
    WHEN vaa1.abw01::text = '2'::text THEN '女'::text
    ELSE '未知'::text
  END AS "性别",
  CASE WHEN vae1.bdp02::text ~~ '%\%%'::text THEN '商保'::character varying ELSE vae1.bdp02 END AS "病人类型",
  vae1.bdp02 AS "病人类别",
  (SELECT vao2.vao15 FROM vao2 WHERE vao2.vaa07 = vae1.vae01 AND vao2.vao11 = 2 LIMIT 1) AS "诊断",
  vae1.bce03c AS "住院医生",
  bck1.bck03 AS "住院科室",
  bck2.bck03 AS "住院病区",
  vae1.bcq04a AS "床位",
  bck3.bck03 AS "入院科室",
  bck4.bck03 AS "入院病区",
  vae1.vae11 AS "入院时间",
  vae1.vae26 AS "出院时间",
  vae1.vae27 AS "住院天数",
  vae1.vae19 AS "住院次数",
  abv1.abv02 AS "出院方式",
  CASE
    WHEN vae1.vae44 = '0'::smallint THEN '预约'::text
    WHEN vae1.vae44 = '1'::smallint THEN '入院'::text
    WHEN vae1.vae44 = '2'::smallint THEN '在院'::text
    WHEN vae1.vae44 = '3'::smallint THEN '转科'::text
    WHEN vae1.vae44 = '4'::smallint THEN '预出院'::text
    WHEN vae1.vae44 = '5'::smallint THEN '结账'::text
    WHEN vae1.vae44 = '6'::smallint THEN '离院'::text
    WHEN vae1.vae44 = '9'::smallint THEN '取消'::text
    ELSE ''::text
  END AS "状态",
  vaa1.vaa35 AS "电话号",
  CASE WHEN iar1.iar01 IS NOT NULL THEN '医保'::text ELSE '非医保'::text END AS "是否医保",
  CASE WHEN iar1.iaa01 = 137 THEN '本地'::text WHEN iar1.iaa01 = 898 THEN '异地'::text ELSE '自费'::text END AS "医保类型",
  iar1.iar41 AS "参保地",
  abu1.abu02 AS "籍贯",
  CASE WHEN vaf2.vaf22::text = '明日出院'::text THEN '计划出院'::text ELSE '非计划出院'::text END AS "出院",
  vak1.vak08 AS "结账金额",
  vak1.vak13 AS "结账时间",
  CASE
    WHEN vak1.vak01a = 0 THEN '结账'::text
    WHEN vak1.vak01a = 0 OR vak1.vak01a IS NULL THEN '未结算'::text
    ELSE '退费'::text
  END AS "结算状态",
  b."省、直辖市" AS "省",
  CASE WHEN to_char(vae1.vae11, 'YYYY-MM-DD'::text) = to_char(vae1.vae26, 'YYYY-MM-DD'::text) THEN '24小时入出'::text ELSE '正常'::text END AS "类型",
  aa."天数" AS "在院天数",
  vbn1.bce03 AS "门诊医生",
  -- ⭐ 新增：满意度字段
  ipd_survey."提交时间" AS "满意度提交时间",
  CASE WHEN ipd_survey."就诊号" IS NULL THEN 0 ELSE 1 END AS "已评价"
FROM vae1
JOIN vaa1 ON vae1.vaa01 = vaa1.vaa01
LEFT JOIN vbm2 ON vae1.vae01 = vbm2.vaa07
LEFT JOIN v_vak_full vak1 ON vae1.vae01 = vak1.vaa07
LEFT JOIN bck1 bck1 ON vae1.bck01d = bck1.bck01
LEFT JOIN bck1 bck2 ON vae1.bck01c = bck2.bck01
LEFT JOIN iar1 ON vae1.vae01 = iar1.vaa07 AND iar1.iar32 <> 2
LEFT JOIN abv1 ON vae1.abv01::text = abv1.abv01::text
LEFT JOIN abu1 ON "left"(vaa1.vaa15::text, 2) = "left"(abu1.abu01::text, 2) AND abu1.abu01a::text = ''::text
LEFT JOIN bck1 bck3 ON vae1.bck01b = bck3.bck01
LEFT JOIN bck1 bck4 ON vae1.bck01a = bck4.bck01
LEFT JOIN v_vaf_2 vaf2 ON vae1.vae01 = vaf2.vaf06 AND vaf2.vaf22::text = '明日出院'::text AND (vaf2.vaf10 <> ALL (ARRAY[4, 5]))
LEFT JOIN "手机号段" b ON "left"(vaa1.vaa35::text, 7) = b."号段"::text
LEFT JOIN aa ON vae1.vae01::character varying::text = aa."就诊id"::text
LEFT JOIN vbn1 ON vae1.vae01 = vbn1.vbn12
-- ⭐ 新增：住院满意度联查（就诊号=就诊id=vae1.vae01）
LEFT JOIN arion_basb."住院满意度调查表" ipd_survey
       ON ipd_survey."就诊号"::text = vae1.vae01::text
WHERE vaa1.vaa05::text !~~ '%测试%'::text
  AND (vaa1.vaa05::text <> ALL (ARRAY['1'::character varying, '111'::character varying, '121'::character varying, '1231'::character varying, 'cs2'::character varying]::text[]))
  AND vae1.vae44 <> '9'::smallint
  AND vae1.vaa01 = ?
ORDER BY "入院时间" DESC NULLS LAST
LIMIT 200
SQL;

  // 执行函数
  $run = function($sql, $params) use ($pdo){
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = [];
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) { $rows[] = $r; }
    return $rows;
  };

  // 查询当前档案是否为副档案，并找出其主档案ID及所有关联档案
  $main_vaa01 = $vaa01;
  $schema = (defined('HIS_SCHEMA') && HIS_SCHEMA !== '') ? HIS_SCHEMA : null;
  $tbl_lower_unquoted = $schema ? ($schema . '.vaa1') : 'vaa1';
  
  // 先查询传入的vaa01对应的记录信息
  $check_sql = "SELECT vaa01, vaa01a FROM {$tbl_lower_unquoted} WHERE vaa01 = ?";
  $st = $pdo->prepare($check_sql);
  $st->execute([$vaa01]);
  $record = $st->fetch(PDO::FETCH_ASSOC);
  
  // 如果查询到记录且vaa01a不为0，则此为副档案，需要找到其主档案
  if ($record && !empty($record['vaa01a']) && $record['vaa01a'] != 0) {
      $main_vaa01 = $record['vaa01a'];
  }
  
  // 然后查询所有主档案和副档案的ID列表
  $all_vaa01_sql = "SELECT vaa01 FROM {$tbl_lower_unquoted} WHERE vaa01 = ? OR vaa01a = ?";
  $st = $pdo->prepare($all_vaa01_sql);
  $st->execute([$main_vaa01, $main_vaa01]);
  $all_vaa01_records = $st->fetchAll(PDO::FETCH_COLUMN);
  
  // 构建IN条件字符串
  $in_conditions = implode(',', array_fill(0, count($all_vaa01_records), '?'));
  
  // 修改门诊SQL的WHERE条件，从单个ID匹配改为多个ID匹配
  $opd_sql_multi = str_replace('AND vaa1.vaa01 = ?', 'AND vaa1.vaa01 IN (' . $in_conditions . ')', $sql_opd);
  $ipd_sql_multi = str_replace('AND vae1.vaa01 = ?', 'AND vae1.vaa01 IN (' . $in_conditions . ')', $sql_ipd);
  
  // 执行查询
  $opd_raw = $run($opd_sql_multi, $all_vaa01_records);
  $ipd_raw = $run($ipd_sql_multi, $all_vaa01_records);
  
  // 调试信息对象
  $DBG = [
    'original_vaa01' => $vaa01,
    'main_vaa01' => $main_vaa01,
    'all_vaa01' => $all_vaa01_records,
    'opd'   => ['sql'=>$opd_sql_multi, 'params'=>$all_vaa01_records],
    'ipd'   => ['sql'=>$ipd_sql_multi, 'params'=>$all_vaa01_records],
  ];

  // 统一映射 & 强制字符串化关键 ID，便于前端安全展示
  $opd = [];
  foreach ($opd_raw as $r) {
    $opd[] = [
      'vac01'            => isset($r['就诊id']) ? (string)$r['就诊id'] : null,
      'optno'            => isset($r['门诊号']) ? (string)$r['门诊号'] : null,
      'name'             => $r['患者姓名']    ?? null,
      'doctor_name'      => $r['挂号医师']    ?? null,
      'dept_name'        => $r['挂号科室']    ?? null,
      'reg_time'         => $r['结账时间']    ?? null,
      'status'           => $r['预约状态']    ?? null,
      // ⭐ 新增：满意度
      'survey_done'      => !empty($r['已评价']) ? true : false,
      'survey_submit_at' => $r['满意度提交时间'] ?? null,
    ];
  }

  $ipd = [];
  foreach ($ipd_raw as $r) {
    $ipd[] = [
      'vae01'            => isset($r['就诊id']) ? (string)$r['就诊id'] : null,
      'name'             => $r['患者姓名']   ?? null,
      'in_doctor'        => $r['住院医生']   ?? null,
      'dept_name'        => $r['住院科室']   ?? null,
      'ward_name'        => $r['住院病区']   ?? null,
      'admit_date'       => $r['入院时间']   ?? null,
      'discharge_date'   => $r['出院时间']   ?? null,
      'los_days'         => isset($r['住院天数']) ? (string)$r['住院天数'] : null,
      'status'           => $r['状态']       ?? null,
      // ⭐ 新增：满意度
      'survey_done'      => !empty($r['已评价']) ? true : false,
      'survey_submit_at' => $r['满意度提交时间'] ?? null,
    ];
  }
  
  $resp = ['ok'=>true, 'opd'=>$opd, 'ipd'=>$ipd];
  if ($DEBUG) {
    $resp['debug'] = array_merge($DBG, [
      'opd_rowcount' => count($opd_raw),
      'ipd_rowcount' => count($ipd_raw),
    ]);
  }

  json_out($resp);

} catch (Throwable $e) {
  json_out(['ok'=>false, 'error'=>$e->getMessage()], 500);
}
