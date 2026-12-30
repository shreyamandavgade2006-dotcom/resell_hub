<?php
/**
 * ReSell Hub — Session, authentication and access control.
 * Include this file at the top of every page.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Kolkata');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/*
 * Work out the web path of the project folder, so links work both at
 * http://localhost/resell-hub/ and when the folder sits in a subdirectory.
 * Entry pages live either in the project root or in one known subfolder.
 */
$__dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
foreach (['/auth', '/customer', '/seller', '/admin', '/api'] as $__sub) {
    if (substr($__dir, -strlen($__sub)) === $__sub) {
        $__dir = substr($__dir, 0, -strlen($__sub));
        break;
    }
}
define('APP_BASE', rtrim($__dir, '/'));

/** Build an absolute URL from a project-relative path, e.g. url('seller/offers.php'). */
function url(string $path = ''): string
{
    return APP_BASE . '/' . ltrim($path, '/');
}

/* ---------- Current user ---------- */

function current_user(PDO $pdo): ?array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || $user['status'] === 'blocked') {
        // Blocked or deleted users are logged out automatically.
        unset($_SESSION['user_id']);
        return $cache = null;
    }
    return $cache = $user;
}

function require_login(PDO $pdo): array
{
    $user = current_user($pdo);
    if (!$user) {
        flash('error', 'Please log in to continue.');
        redirect(url('auth/login.php'));
    }
    return $user;
}

function require_role(PDO $pdo, array $roles): array
{
    $user = require_login($pdo);
    if (!in_array($user['role'], $roles, true)) {
        flash('error', 'You are not allowed to open that page.');
        redirect(url('index.php'));
    }
    return $user;
}

function home_for(string $role): string
{
    if ($role === 'admin')  return url('admin/index.php');
    if ($role === 'seller') return url('seller/dashboard.php');
    return url('index.php');
}
