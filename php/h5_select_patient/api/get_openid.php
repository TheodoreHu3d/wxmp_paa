<?php
// 引入配置文件和数据库操作函数
require_once 'config.php';
require_once 'db.php';

// 验证API密钥（如果启用了的话）
//require_key();

// 获取POST请求中的code
$code = $_POST['code'] ?? '';

if (empty($code)) {
    json_out(['ok' => false, 'error' => '缺少code参数'], 400);
}

// 微信小程序的AppID和AppSecret
// 请替换为您自己的AppID和AppSecret
$appid = 'wx2ad84450cfec0beb';
$appsecret = 'a1dba7b9abc1f2aff0ea25e8859c14a3';

// 向微信服务器发送请求获取openid
try {
    $url = "https://api.weixin.qq.com/sns/jscode2session?appid={$appid}&secret={$appsecret}&js_code={$code}&grant_type=authorization_code";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    $response = curl_exec($ch);
    curl_close($ch);
    
    $data = json_decode($response, true);
    
    // 检查是否有错误
    if (isset($data['errcode'])) {
        json_out(['ok' => false, 'error' => $data['errmsg'] ?? '获取openid失败'], 500);
    }
    
    // 获取到openid和session_key
    $openid = $data['openid'] ?? '';
    $session_key = $data['session_key'] ?? '';
    
    if (empty($openid)) {
        json_out(['ok' => false, 'error' => '未能获取到openid'], 500);
    }
    
    // 可选：将openid和session_key保存到数据库
    // 如果需要保存，请取消下面的注释并完善代码
    /*
    try {
        $pdo = pdo_pg(CRM_DSN, CRM_USER, CRM_PASS);
        // 这里可以添加保存openid的逻辑
        // 例如：检查用户是否已存在，存在则更新，不存在则插入
    } catch (PDOException $e) {
        // 即使保存失败，我们也返回openid，因为主要功能是获取openid
        error_log('保存openid失败: ' . $e->getMessage());
    }
    */
    
    // 返回成功结果
    json_out(['ok' => true, 'openid' => $openid]);
} catch (Exception $e) {
    json_out(['ok' => false, 'error' => '服务器错误: ' . $e->getMessage()], 500);
}