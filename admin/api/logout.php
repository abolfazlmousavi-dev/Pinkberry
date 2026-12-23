<?php
require_once __DIR__ . '/../../backend/includes/bootstrap.php';
require_once __DIR__ . '/../../backend/includes/auth_admin.php';

$admin = admin_current();
if ($admin) {
    admin_log((int)$admin['id'], 'خروج از پنل مدیریت');
}
admin_logout();
json_response(true);
