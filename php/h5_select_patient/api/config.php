<?php
// 所有数据库均为 PostgreSQL
// A) CRM：tc_user_openid + tc_user
define('CRM_DSN', 'pgsql:host=10.72.2.205;port=5432;dbname=crm');
define('CRM_USER', 'postgres');
define('CRM_PASS', 'postgres_bjmz');

// B) HIS：包含 VAA1（患者档案）
define('HIS_DSN', 'pgsql:host=10.72.2.60;port=5432;dbname=cloudhealth');
define('HIS_USER', 'postgres');
define('HIS_PASS', 'Bjmzarzlyy@2019');

// 同域可留空；跨域时可设置 API_KEY 并在前端加 X-Api-Key 头
define('API_KEY', '');   // 置空 = 不校验；若要校验，前端加 X-Api-Key: <同值>
