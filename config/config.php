<?php
/**
 * Global Configuration & Helper Functions
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

$projectRoot = realpath(__DIR__ . '/..');
$documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

if ($documentRoot !== false && $projectRoot !== false && strpos($projectRoot, $documentRoot) === 0) {
    $subPath = substr($projectRoot, strlen($documentRoot));
    $subPath = str_replace('\\', '/', $subPath);
    $subPath = trim($subPath, '/');
    $baseUrl = $subPath !== '' ? '/' . $subPath . '/' : '/';
} else {
    $baseUrl = '/';
}

define('BASE_URL', $baseUrl);
define('UPLOAD_PATH', __DIR__ . '/../uploads/payment-proof/');
define('UPLOAD_URL', BASE_URL . 'uploads/payment-proof/');

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/database.php';

/**
 * Sanitize input string
 */
function clean($data)
{
    $data = trim($data ?? '');
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Redirect helper
 */
function redirect($path)
{
    header('Location: ' . BASE_URL . $path);
    exit();
}

/**
 * Format currency to Rupiah
 */
function formatRupiah($number)
{
    return 'Rp ' . number_format((float) $number, 0, ',', '.');
}

/**
 * Format datetime to readable Indonesian format
 */
function formatDateTime($datetime, $withTime = true)
{
    if (empty($datetime)) return '-';
    $ts = strtotime($datetime);
    return $withTime ? date('d M Y, H:i', $ts) : date('d M Y', $ts);
}

/**
 * Check if user is logged in
 */
function isLoggedIn()
{
    return isset($_SESSION['user_id']);
}

/**
 * Require login - redirect to login page if not authenticated
 */
function requireLogin()
{
    if (!isLoggedIn()) {
        redirect('auth/login.php');
    }
}

/**
 * Require admin role
 */
function requireAdmin()
{
    requireLogin();
    if ($_SESSION['role'] !== 'admin') {
        setFlash('error', 'Anda tidak memiliki akses ke halaman ini.');
        redirect('dashboard.php');
    }
}

/**
 * Flash message helpers (toast notifications)
 */
function setFlash($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * CSRF token helpers
 */
function generateCsrfToken()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token)
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token ?? '');
}
