<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function portal_escape($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function portal_dashboard_path(string $role): string
{
    return match ($role) {
        'STUDENT' => '../student/dashboard.php',
        'INSTRUCTOR' => '../instructor/dashboard.php',
        'SUPER_ADMIN', 'SCHEDULING_ADMIN' => '../admin/dashboard.php',
        default => '../login.php',
    };
}

function portal_require_role(string $requiredRole): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ../login.php');
        exit;
    }

    if (($_SESSION['role'] ?? '') !== $requiredRole) {
        header('Location: ' . portal_dashboard_path((string)($_SESSION['role'] ?? '')));
        exit;
    }
}

function portal_full_name(array $record): string
{
    return trim(implode(' ', array_filter([
        $record['first_name'] ?? '',
        $record['middle_name'] ?? '',
        $record['last_name'] ?? '',
    ], static fn($part) => trim((string)$part) !== '')));
}

function portal_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $part) {
        $initial = function_exists('mb_substr') ? mb_substr($part, 0, 1, 'UTF-8') : substr($part, 0, 1);
        $initials .= function_exists('mb_strtoupper') ? mb_strtoupper($initial, 'UTF-8') : strtoupper($initial);
    }
    return $initials !== '' ? $initials : 'P';
}

function portal_format_time(?string $time): string
{
    if (!$time) {
        return '—';
    }
    $timestamp = strtotime($time);
    return $timestamp === false ? $time : date('g:i A', $timestamp);
}

function portal_role_name(string $role): string
{
    return match ($role) {
        'STUDENT' => 'Student',
        'INSTRUCTOR' => 'Instructor',
        default => ucwords(strtolower(str_replace('_', ' ', $role))),
    };
}

