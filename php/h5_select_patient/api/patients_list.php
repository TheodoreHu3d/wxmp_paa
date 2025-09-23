<?php
// patients_list.php — openid / id_card / phone -> VAA1 列表（PostgreSQL）
require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require_key();

$openid  = isset($_GET['openid']) ? trim($_GET['openid']) : '';
$id_card = isset($_GET['id_card']) ? trim($_GET['id_card']) : '';
$phone   = isset($_GET['phone'])   ? trim($_GET['phone'])   : '';

if ($openid === '' && $id_card === '' && $phone === '') {
  json_out(['ok' => false, 'error' => 'missing openid/id_card/phone'], 400);
}

try {
  // 1) 如果给了 openid，先到 CRM 找身份证/手机号
  $cards = []; $phones = [];
  if ($openid !== '') {
    $crm = pdo_pg(CRM_DSN, CRM_USER, CRM_PASS);
    $sql = "SELECT uo.openid, u.phone, u.id_card
              FROM tc_user_openid uo
              LEFT JOIN tc_user u ON uo.user_id = u.user_id
             WHERE uo.openid = :openid";
    $st  = $crm->prepare($sql);
    $st->execute([':openid' => $openid]);
    while ($r = $st->fetch()) {
      if (!empty($r['id_card'])) $cards[$r['id_card']] = true;
      if (!empty($r['phone']))   $phones[$r['phone']] = true;
    }
  }
  if ($id_card !== '') $cards[$id_card] = true;
  if ($phone   !== '') $phones[$phone]  = true;

  if (count($cards) === 0 && count($phones) === 0) {
    json_out(['ok' => true, 'items' => []]);
  }

  // 2) 到 HIS.VAA1 中用身份证/手机号查询
  $his = pdo_pg(HIS_DSN, HIS_USER, HIS_PASS);
  $schema = (defined('HIS_SCHEMA') && HIS_SCHEMA !== '') ? HIS_SCHEMA : null;

  // SQL 片段：根据风格组合标识符
  $tbl_lower_unquoted = $schema ? ($schema . '.vaa1') : 'vaa1';
  $tbl_upper_quoted   = $schema ? ('"' . $schema . '"."VAA1"') : '"VAA1"';
  $tbl_lower_quoted   = $schema ? ('"' . $schema . '"."vaa1"') : '"vaa1"';

  $items = [];
  $seen  = [];
  $params_cards  = array_values(array_keys($cards));
  $params_phones = array_values(array_keys($phones));

  // 安全执行（表/列不存在时返回空数组继续尝试其它写法）
  $safe_run = function ($pdo, string $sql, array $params) {
    try {
      $st = $pdo->prepare($sql);
      $st->execute($params);
      $rows = [];
      while ($r = $st->fetch()) { $rows[] = $r; }
      return $rows;
    } catch (Throwable $e) {
      $state = null;
      if ($e instanceof PDOException && isset($e->errorInfo[0])) $state = $e->errorInfo[0];
      if ($state === '42P01' || $state === '42703') return []; // 表/列不存在
      throw $e;
    }
  };

  $results = [];

  // 1) 常见写法：全小写不带引号
  if (count($params_cards) > 0) {
    $in = implode(',', array_fill(0, count($params_cards), '?'));
    // 在所有SQL查询中添加vaa01a = 0条件来过滤副档案
    
    // 第一种写法（全小写不带引号）的修改示例
    $sql = "SELECT vaa01 AS vaa01,
                   vaa03 AS vaa03,
                   vaa05 AS name,
                   abw01 AS sex,
                   to_char(vaa12, 'YYYY-MM-DD') AS birth,
                   vaa15 AS id_card,
                   COALESCE(vaa35,vaa34) AS mobile
              FROM {$tbl_lower_unquoted}
             WHERE vaa15 IN ($in) AND vaa01a = 0"; // 添加过滤条件
    
    // 第二种写法（引号+大写）的修改示例
    $sql = "SELECT \"VAA01\" AS vaa01,
                   \"VAA03\" AS vaa03,
                   \"VAA05\" AS name,
                   \"ABW01\" AS sex,
                   to_char(\"VAA12\", 'YYYY-MM-DD') AS birth,
                   \"VAA15\" AS id_card,
                   COALESCE(\"VAA35\",\"VAA34\") AS mobile
              FROM {$tbl_upper_quoted}
             WHERE \"VAA15\" IN ($in) AND \"VAA01A\" = 0"; // 添加过滤条件
    
    // 第三种写法（引号+小写）的修改示例
    $sql = "SELECT \"vaa01\" AS vaa01,
                   \"vaa03\" AS vaa03,
                   \"vaa05\" AS name,
                   \"abw01\" AS sex,
                   to_char(\"vaa12\", 'YYYY-MM-DD') AS birth,
                   \"vaa15\" AS id_card,
                   COALESCE(\"vaa35\",\"vaa34\") AS mobile
              FROM {$tbl_lower_quoted}
             WHERE \"vaa15\" IN ($in) AND \"vaa01a\" = 0"; // 添加过滤条件
    $results = array_merge($results, $safe_run($his, $sql, $params_cards));
  }
  if (count($params_phones) > 0) {
    $in = implode(',', array_fill(0, count($params_phones), '?'));
    $sql = "SELECT vaa01 AS vaa01,
                   vaa03 AS vaa03,
                   vaa05 AS name,
                   abw01 AS sex,
                   to_char(vaa12, 'YYYY-MM-DD') AS birth,
                   vaa15 AS id_card,
                   COALESCE(vaa35,vaa34) AS mobile
              FROM {$tbl_lower_unquoted}
             WHERE vaa34 IN ($in) OR vaa35 IN ($in)";
    $phones_twice = array_merge($params_phones, $params_phones);
    $results = array_merge($results, $safe_run($his, $sql, $phones_twice));
  }

  // 2) 引号 + 大写
  if (count($results) === 0) {
    if (count($params_cards) > 0) {
      $in = implode(',', array_fill(0, count($params_cards), '?'));
      $sql = "SELECT \"VAA01\" AS vaa01,
                     \"VAA03\" AS vaa03,
                     \"VAA05\" AS name,
                     \"ABW01\" AS sex,
                     to_char(\"VAA12\", 'YYYY-MM-DD') AS birth,
                     \"VAA15\" AS id_card,
                     COALESCE(\"VAA35\",\"VAA34\") AS mobile
                FROM {$tbl_upper_quoted}
               WHERE \"VAA15\" IN ($in)";
      $results = array_merge($results, $safe_run($his, $sql, $params_cards));
    }
    if (count($params_phones) > 0) {
      $in = implode(',', array_fill(0, count($params_phones), '?'));
      $sql = "SELECT \"VAA01\" AS vaa01,
                     \"VAA03\" AS vaa03,
                     \"VAA05\" AS name,
                     \"ABW01\" AS sex,
                     to_char(\"VAA12\", 'YYYY-MM-DD') AS birth,
                     \"VAA15\" AS id_card,
                     COALESCE(\"VAA35\",\"VAA34\") AS mobile
                FROM {$tbl_upper_quoted}
               WHERE \"VAA34\" IN ($in) OR \"VAA35\" IN ($in)";
      $phones_twice = array_merge($params_phones, $params_phones);
      $results = array_merge($results, $safe_run($his, $sql, $phones_twice));
    }
  }

  // 3) 引号 + 小写
  if (count($results) === 0) {
    if (count($params_cards) > 0) {
      $in = implode(',', array_fill(0, count($params_cards), '?'));
      $sql = "SELECT \"vaa01\" AS vaa01,
                     \"vaa03\" AS vaa03,
                     \"vaa05\" AS name,
                     \"abw01\" AS sex,
                     to_char(\"vaa12\", 'YYYY-MM-DD') AS birth,
                     \"vaa15\" AS id_card,
                     COALESCE(\"vaa35\",\"vaa34\") AS mobile
                FROM {$tbl_lower_quoted}
               WHERE \"vaa15\" IN ($in)";
      $results = array_merge($results, $safe_run($his, $sql, $params_cards));
    }
    if (count($params_phones) > 0) {
      $in = implode(',', array_fill(0, count($params_phones), '?'));
      $sql = "SELECT \"vaa01\" AS vaa01,
                     \"vaa03\" AS vaa03,
                     \"vaa05\" AS name,
                     \"abw01\" AS sex,
                     to_char(\"vaa12\", 'YYYY-MM-DD') AS birth,
                     \"vaa15\" AS id_card,
                     COALESCE(\"vaa35\",\"vaa34\") AS mobile
                FROM {$tbl_lower_quoted}
               WHERE \"vaa34\" IN ($in) OR \"vaa35\" IN ($in)";
      $phones_twice = array_merge($params_phones, $params_phones);
      $results = array_merge($results, $safe_run($his, $sql, $phones_twice));
    }
  }

  foreach ($results as $r) {
    $key = $r['vaa01'] ?? null;
    if ($key === null) continue;
    if (!isset($seen[$key])) {
      $seen[$key] = true;
      $items[] = [
        'vaa01'   => isset($r['vaa01']) ? (string)$r['vaa01'] : null,  // 强制字符串
        'vaa03'   => isset($r['vaa03']) ? (string)$r['vaa03'] : null,  // 强制字符串
        'name'    => $r['name']  ?? null,
        'sex'     => $r['sex']   ?? null,
        'birth'   => $r['birth'] ?? null,
        'id_card' => isset($r['id_card']) ? (string)$r['id_card'] : null,
        'mobile'  => isset($r['mobile'])  ? (string)$r['mobile']  : null,
      ];
    }
  }

  json_out(['ok' => true, 'items' => $items]);

} catch (Throwable $e) {
  json_out(['ok' => false, 'error' => $e->getMessage()], 500);
}
