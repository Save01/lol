<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function current_admin(): ?array
{
    if (!is_admin_logged_in()) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['admin_id'],
        'username' => (string) ($_SESSION['admin_username'] ?? 'admin'),
        'full_name' => (string) ($_SESSION['admin_full_name'] ?? 'Admin'),
    ];
}

function require_admin(string $loginRedirect = '../login.php'): void
{
    if (!is_admin_logged_in()) {
        set_flash('error', 'กรุณาเข้าสู่ระบบผู้ดูแล (Admin) ก่อนเข้าใช้งานหน้านี้');
        header('Location: ' . $loginRedirect);
        exit;
    }
}

function is_member_logged_in(): bool
{
    return !empty($_SESSION['member_id']);
}

function current_member(): ?array
{
    if (!is_member_logged_in()) {
        return null;
    }
    return [
        'id' => (int) $_SESSION['member_id'],
        'user_code' => (string) ($_SESSION['member_code'] ?? ''),
        'full_name' => (string) ($_SESSION['member_name'] ?? ''),
        'user_type' => (string) ($_SESSION['member_type'] ?? 'student'),
        'phone' => (string) ($_SESSION['member_phone'] ?? ''),
    ];
}

function set_member_session(array $user): void
{
    $_SESSION['member_id'] = (int) $user['id'];
    $_SESSION['member_code'] = (string) ($user['user_code'] ?? '');
    $_SESSION['member_name'] = (string) ($user['full_name'] ?? '');
    $_SESSION['member_type'] = (string) ($user['user_type'] ?? 'student');
    $_SESSION['member_phone'] = (string) ($user['phone'] ?? '');
}

function clear_member_session(): void
{
    unset(
        $_SESSION['member_id'],
        $_SESSION['member_code'],
        $_SESSION['member_name'],
        $_SESSION['member_type'],
        $_SESSION['member_phone']
    );
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash_messages'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return $messages;
}
