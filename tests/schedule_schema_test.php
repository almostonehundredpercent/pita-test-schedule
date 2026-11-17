<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$postgres = file_get_contents($root . '/database/supabase.sql');
$mysql = file_get_contents($root . '/database/smart_class_scheduling.sql');
$entrypoint = file_get_contents($root . '/docker/entrypoint.sh');
$migrationPath = $root . '/database/migrations/2026-11-17-scheduling-inputs.sql';

function schemaExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

schemaExpect(is_string($postgres) && preg_match('/CREATE TABLE "student_registrations"\s*\([^;]*"enrollment_type"[^;]*\)[^;]*;/s', $postgres) === 1, 'Fresh PostgreSQL schema must store regular/irregular registration type.');
schemaExpect(is_string($postgres) && str_contains($postgres, 'CREATE TABLE "room_availability"'), 'Fresh PostgreSQL schema must include room availability.');
schemaExpect(is_string($postgres) && str_contains($postgres, 'CREATE TABLE "schedule_enrollment_assignments"'), 'Fresh PostgreSQL schema must link enrollments to recurring meeting rows.');
schemaExpect(is_string($mysql) && preg_match('/CREATE TABLE `student_registrations`\s*\([^;]*`enrollment_type`[^;]*\)[^;]*;/s', $mysql) === 1, 'Fresh MySQL schema must store regular/irregular registration type.');
schemaExpect(is_string($mysql) && str_contains($mysql, 'CREATE TABLE `room_availability`'), 'Fresh MySQL schema must include room availability.');
schemaExpect(is_string($mysql) && str_contains($mysql, 'CREATE TABLE `schedule_enrollment_assignments`'), 'Fresh MySQL schema must link enrollments to recurring meeting rows.');
schemaExpect(file_exists($migrationPath), 'PostgreSQL runtime migration must exist.');
if (file_exists($migrationPath)) {
    $migration = file_get_contents($migrationPath);
    schemaExpect(is_string($migration) && stripos($migration, 'ADD COLUMN IF NOT EXISTS') !== false, 'PostgreSQL column migration must be idempotent.');
    schemaExpect(is_string($migration) && stripos($migration, 'CREATE TABLE IF NOT EXISTS') !== false, 'PostgreSQL table migration must be idempotent.');
    schemaExpect(is_string($entrypoint) && str_contains($entrypoint, '2026-11-17-scheduling-inputs.sql'), 'Container startup must apply the scheduling migration.');
}

echo "schedule schema tests passed\n";
