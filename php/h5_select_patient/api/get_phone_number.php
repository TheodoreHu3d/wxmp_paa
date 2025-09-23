<?php
// 引入配置文件
require_once 'config.php';
require_once 'db.php';

// 开启错误日志记录
ini_set('log_errors', 1);
ini_set('error_log', 'phone_number_error.log');

// 验证API密钥（如果启用）
require_key();

// 记录请求日志
error_log('接收到获取手机号请求');

// 获取POST数据
$postData = json_decode(file_get_contents('php://input'), true);
$encryptedData = $postData['encryptedData'] ?? '';
$iv = $postData['iv'] ?? '';
$code = $postData['code'] ?? '';

// 检查参数
if (empty($encryptedData) || empty($iv)) {
    error_log('参数错误: 缺少encryptedData或iv');
    json_out(['code' => 400, 'message' => '缺少必要参数(encryptedData或iv)']);
}

if (empty($code)) {
    error_log('参数错误: 缺少code');
    json_out(['code' => 400, 'message' => '缺少必要参数(code)']);
}

// 解密数据函数 - 移到全局作用域
function decryptData($encryptedData, $iv, $sessionKey, $appid)
{
    $aesKey = base64_decode($sessionKey);
    $aesIV = base64_decode($iv);
    $aesCipher = base64_decode($encryptedData);
    $result = openssl_decrypt($aesCipher, "AES-128-CBC", $aesKey, 1, $aesIV);
    
    if ($result === false) {
        error_log('解密失败: ' . openssl_error_string());
        return null;
    }
    
    $dataObj = json_decode($result);
    if ($dataObj == null) {
        error_log('解密数据解析失败');
        return null;
    }
    if ($dataObj->watermark->appid != $appid) {
        error_log('水印校验失败: ' . $dataObj->watermark->appid);
        return null;
    }
    return $result;
}

// 调用微信API获取session_key
try {
    error_log('开始处理请求: code=' . $code);
    
    // 调用微信接口获取session_key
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

    $session_key = $data['session_key'];
    $openid = $data['openid']; // 这一行是关键！从微信返回的数据中获取openid
    error_log('获取session_key成功, openid: ' . $openid);

    // 确保session_key存在
    if (empty($session_key)) {
        error_log('获取session_key失败: session_key为空');
        json_out(['code' => 500, 'message' => '获取session_key失败: session_key为空']);
    }

    // 确保openid存在
    if (empty($openid)) {
        error_log('获取openid失败: openid为空');
        json_out(['code' => 500, 'message' => '获取openid失败: openid为空']);
    }
    
    // 修复变量命名不一致问题：将$sessionKey改为$session_key
    $decryptedData = decryptData($encryptedData, $iv, $session_key, $appid);
    
    if ($decryptedData) {
        $decryptedObj = json_decode($decryptedData, true);
        $phoneNumber = $decryptedObj['phoneNumber'] ?? '';
        
        if ($phoneNumber) {
            error_log('获取手机号成功: ' . $phoneNumber);
            
            // 保存手机号和openid到数据库
            try {
                $conn = pdo_pg(CRM_DSN, CRM_USER, CRM_PASS);
                // 注意这里添加了arion.模式名前缀
                $stmt = $conn->prepare("INSERT INTO arion.user_phone_mapping (openid, phone_number, created_at, updated_at) VALUES (?, ?, NOW(), NOW()) ON CONFLICT (openid) DO UPDATE SET phone_number = EXCLUDED.phone_number, updated_at = NOW()");
                $stmt->execute([$openid, $phoneNumber]);
                error_log('保存openid和手机号成功');
            } catch (PDOException $e) {
                error_log('保存openid和手机号失败: ' . $e->getMessage());
                // 这里不抛出异常，因为即使保存失败，获取手机号的功能仍然成功
            }
            
            json_out(['code' => 200, 'phoneNumber' => $phoneNumber, 'decryptedData' => $decryptedObj]);
        } else {
            error_log('解密数据中未找到手机号');
            json_out(['code' => 500, 'message' => '解密数据中未找到手机号', 'decryptedData' => $decryptedObj]);
        }
    } else {
        error_log('数据解密失败');
        json_out(['code' => 500, 'message' => '数据解密失败']);
    }
} catch (Exception $e) {
    error_log('服务器错误: ' . $e->getMessage());
    json_out(['code' => 500, 'message' => '服务器错误: ' . $e->getMessage(), 'exception' => $e->getTraceAsString()]);
}