<?php
function pdo_pg($dsn, $user, $pass){
  return new PDO($dsn, $user, $pass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    // 关键：把数值字段也当作字符串返回，防止 JS 端精度丢失
    PDO::ATTR_STRINGIFY_FETCHES => true,
    PDO::ATTR_EMULATE_PREPARES => false,
  ]);
}
function json_out($arr, $code=200){
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  header('X-Content-Type-Options: nosniff');
  echo json_encode($arr, JSON_UNESCAPED_UNICODE);
  exit;
}
function require_key(){
  if (!defined('API_KEY') || API_KEY === '') return;
  $client = $_SERVER['HTTP_X_API_KEY'] ?? '';
  if ($client !== API_KEY) json_out(['ok'=>false,'error'=>'Unauthorized'], 401);
}
