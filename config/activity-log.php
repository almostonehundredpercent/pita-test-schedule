<?php

/**
 * Record an activity in the activity_logs table.
 *
 * @param PDO         $pdo
 * @param int|null    $userId
 * @param string      $action
 * @param string|null $module
 * @param string|null $description
 *
 * @return bool
 */
function logActivity(
    PDO $pdo,
    ?int $userId,
    string $action,
    ?string $module = null,
    ?string $description = null
): bool {

    try {

        $ipAddress =
            $_SERVER['REMOTE_ADDR'] ?? null;

        $userAgent =
            $_SERVER['HTTP_USER_AGENT'] ?? null;


        $options = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
            : [];
        $stmt = $pdo->prepare("
            INSERT INTO activity_logs (
                user_id,
                action,
                module,
                description,
                ip_address,
                user_agent
            )
            VALUES (
                :user_id,
                :action,
                :module,
                :description,
                :ip_address,
                :user_agent
            )
        ", $options);


        return $stmt->execute([

            ':user_id' =>
                $userId,

            ':action' =>
                $action,

            ':module' =>
                $module,

            ':description' =>
                $description,

            ':ip_address' =>
                $ipAddress,

            ':user_agent' =>
                $userAgent

        ]);

    } catch (Throwable $e) {


        return false;
    }
}