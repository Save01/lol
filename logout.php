<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

unset($_SESSION['admin_id'], $_SESSION['admin_username'], $_SESSION['admin_full_name']);
clear_member_session();
set_flash('success', 'ออกจากระบบเรียบร้อยแล้ว');
header('Location: index.php');
exit;
