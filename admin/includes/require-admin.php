<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/session.php';

if (!hasApplicationSession()) {
    redirect('login');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    startApplicationSession();
}

if (!isset($_SESSION['user_id'])) {
    redirect('login');
}

$adminAllowedRoles = ['SUPER_ADMIN', 'SCHEDULING_ADMIN'];
if (!in_array($_SESSION['role'] ?? '', $adminAllowedRoles, true)) {
    http_response_code(403);
    exit('You do not have permission to access this page.');
}

if (empty($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
    $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
}

if (!function_exists('adminPreparedQuery')) {
    function adminPreparedQuery(PDO $pdo, string $sql): PDOStatement
    {
        // These statements are executed once per call.
        $options = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql'
            ? [PDO::PGSQL_ATTR_DISABLE_PREPARES => true]
            : [];
        $statement = $pdo->prepare($sql, $options);
        if ($statement === false) {
            throw new RuntimeException('Admin database query could not be prepared.');
        }
        $statement->execute();
        return $statement;
    }
}

if (!function_exists('adminInjectCsrfTokensIntoForms')) {
    function adminInjectCsrfTokensIntoForms(string $html): string
    {
        $token = htmlspecialchars((string)$_SESSION['admin_csrf_token'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return preg_replace_callback(
            '~(<form\b[^>]*>)(.*?)(</form\s*>)~is',
            static function (array $matches) use ($token): string {
                if (!preg_match('~\bmethod\s*=\s*["\']?post\b~i', $matches[1])) {
                    return $matches[0];
                }

                if (preg_match('~\bname\s*=\s*["\']csrf_token["\']~i', $matches[2])) {
                    return $matches[0];
                }

                return $matches[1]
                    . '<input type="hidden" name="csrf_token" value="' . $token . '">'
                    . $matches[2]
                    . $matches[3];
            },
            $html
        ) ?? $html;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $csrfValid = is_string($submittedToken) && $submittedToken !== ''
        && hash_equals((string)$_SESSION['admin_csrf_token'], $submittedToken);

    if (!$csrfValid && is_string($submittedToken) && $submittedToken !== '') {
        foreach ($_SESSION as $sessionKey => $sessionValue) {
            if (!is_string($sessionKey) || stripos($sessionKey, 'csrf') === false || !is_string($sessionValue)) {
                continue;
            }
            if (hash_equals($sessionValue, $submittedToken)) {
                $csrfValid = true;
                break;
            }
        }
    }

    if (!$csrfValid) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Invalid or missing CSRF token.');
    }
}

ob_start('adminInjectCsrfTokensIntoForms');
