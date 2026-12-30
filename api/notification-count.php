<?php
/**
 * ReSell Hub — Unread notification count (JSON API).
 * Polled by the bell icon every 30 seconds.
 */
require_once __DIR__ . '/../includes/auth.php';
$pdo = db();

header('Content-Type: application/json; charset=utf-8');

$user = current_user($pdo);
echo json_encode(['count' => $user ? unread_notifications($pdo, (int) $user['id']) : 0]);
