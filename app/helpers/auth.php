<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function auth_required() {
    if (!isset($_SESSION["user"])) {
        header("Location: ../public/login.php");
        exit;
    }
}

function admin_required() {
    auth_required();
    if ($_SESSION["user"]["role"] !== "admin") {
        header("Location: ../public/landing.php");
        exit;
    }
}

function admin_only() {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
        header("Location: ../public/login.php");
        exit;
    }
}

// Check if user is logged in
function is_logged_in() {
    return isset($_SESSION["user"]);
}

// Check if user is admin
function is_admin() {
    return isset($_SESSION["user"]) && $_SESSION["user"]["role"] === "admin";
}

// Check if user is receptionist
function is_receptionist() {
    return isset($_SESSION["user"]) && $_SESSION["user"]["role"] === "receptionist";
}

// Require receptionist access (allows both receptionist AND admin)
function receptionist_required() {
    if (!is_logged_in()) {
        header("Location: ../public/login.php");
        exit;
    }
    // Allow both receptionist AND admin
    if (!is_receptionist() && !is_admin()) {
        header("Location: ../public/index.php");
        exit;
    }
}