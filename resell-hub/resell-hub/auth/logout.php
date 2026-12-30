<?php
/**
 * ReSell Hub — Logout.
 */
require_once __DIR__ . '/../includes/auth.php';

$_SESSION = [];
session_destroy();
session_start();
flash('success', 'You have been logged out. See you soon!');
redirect(url('auth/login.php'));
