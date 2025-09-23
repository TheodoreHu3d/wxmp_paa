<?php
// 引入配置文件
require_once 'config.php';
require_once 'db.php';

// 开启错误日志记录
ini_set('log_errors', 1);
ini_set('error_log', 'check_user_phone_error.log');

// 验证API密钥（如果启用）
require_key();

// 记录请求日志
error_log('接收到检查用户手机号请求');

// 获取GET数据
$code = $_GET['code'] ?? '';

// 检查参数
if (empty($code)) {
    error_log('参数错误: 缺少code');
    json_out(['code' => 400, 'message' => '缺少必要参数(code)']);
}

try {
    error_log('开始处理请求: code=' . $code);
    
    // 调用微信接口获取session_key和openid
    $appid = 'wx2ad84450cfec0beb';
    $appsecret = 'a1dba7b9abc1f2aff0ea25e8859c14a3';
    $url = "https://api.weixin.qq.com/sns/jscode2session?appid={$appid}&secret={$appsecret}&js_code={$code}&grant_type=authorization_code";
    
    error_log('请求微信接口: ' . $url);
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    $result = curl_exec($ch);
    
    if (curl_errno($ch)) {
        error_log('CURL错误: ' . curl_error($ch));
        json_out(['code' => 500, 'message' => '网络请求错误: ' . curl_error($ch)]);
    }
    
    curl_close($ch);
    
    error_log('微信接口返回: ' . $result);
    
    $data = json_decode($result, true);
    if (isset($data['errcode'])) {
        error_log('获取session_key失败: ' . $data['errmsg']);
        json_out(['code' => 500, 'message' => '获取session_key失败: ' . $data['errmsg'], 'wechat_error' => $data]);
    }
    
    $openid = $data['openid'];
    error_log('获取openid成功: ' . $openid);
    
    // 连接数据库查询是否存在该openid对应的手机号
    try {
        $conn = pdo_pg(CRM_DSN, CRM_USER, CRM_PASS);
        // 注意这里添加了arion.模式名前缀
        $stmt = $conn->prepare("SELECT phone_number FROM arion.user_phone_mapping WHERE openid = ?");
        $stmt->execute([$openid]);
        $row = $stmt->fetch();
        
        if ($row) {
            // 找到已保存的手机号
            error_log('找到已保存的手机号: ' . $row['phone_number']);
            json_out(['code' => 200, 'hasPhone' => true, 'phoneNumber' => $row['phone_number'], 'openid' => $openid]);
        } else {
            // 未找到已保存的手机号
            error_log('未找到已保存的手机号');
            json_out(['code' => 200, 'hasPhone' => false, 'openid' => $openid]);
        }
    } catch (PDOException $e) {
        error_log('数据库查询错误: ' . $e->getMessage());
        json_out(['code' => 500, 'message' => '数据库查询错误: ' . $e->getMessage()]);
    }
} catch (Exception $e) {
    error_log('服务器错误: ' . $e->getMessage());
    json_out(['code' => 500, 'message' => '服务器错误: ' . $e->getMessage(), 'exception' => $e->getTraceAsString()]);
}