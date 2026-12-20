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
schemaExpect(is_string($postgres) && str_contains($postgres, "'TUESDAY', '17:00:00', '18:00:00', 'AVAILABLE'"), 'Fresh PostgreSQL schema must include evening master availability.');
schemaExpect(is_string($mysql) && preg_match('/CREATE TABLE `student_registrations`\s*\([^;]*`enrollment_type`[^;]*\)[^;]*;/s', $mysql) === 1, 'Fresh MySQL schema must store regular/irregular registration type.');
schemaExpect(is_string($mysql) && str_contains($mysql, 'CREATE TABLE `room_availability`'), 'Fresh MySQL schema must include room availability.');
schemaExpect(is_string($mysql) && str_contains($mysql, 'CREATE TABLE `schedule_enrollment_assignments`'), 'Fresh MySQL schema must link enrollments to recurring meeting rows.');
schemaExpect(is_string($mysql) && str_contains($mysql, "'TUESDAY', '17:00:00', '18:00:00', 'AVAILABLE'"), 'Fresh MySQL schema must include evening master availability.');
schemaExpect(file_exists($migrationPath), 'PostgreSQL runtime migration must exist.');
if (file_exists($migrationPath)) {
    $migration = file_get_contents($migrationPath);
    schemaExpect(is_string($migration) && stripos($migration, 'ADD COLUMN IF NOT EXISTS') !== false, 'PostgreSQL column migration must be idempotent.');
    schemaExpect(is_string($migration) && stripos($migration, 'CREATE TABLE IF NOT EXISTS') !== false, 'PostgreSQL table migration must be idempotent.');
    schemaExpect(is_string($migration) && stripos($migration, 'WHERE NOT EXISTS') !== false && str_contains($migration, "('SATURDAY', TIME '18:00', TIME '19:00')") && str_contains($migration, "('MONDAY', TIME '11:30', TIME '12:30')"), 'Runtime migration must add midday, evening, and Saturday availability idempotently.');
    schemaExpect(is_string($entrypoint) && str_contains($entrypoint, '--file=/var/www/html/database/startup-on-change.sql')
        && str_contains(file_get_contents($root . '/database/startup-on-change.sql'), 'startup.sql')
        && str_contains(file_get_contents($root . '/database/startup.sql'), 'migrations/2026-11-17-scheduling-inputs.sql'), 'Container startup must apply the scheduling migration.');
}

echo "schedule schema tests passed\n";
