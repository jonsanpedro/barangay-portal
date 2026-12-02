<?php

require_once __DIR__ . "/config/auth.php";

$admin = requireRole("admin");

function e(mixed $value): string {
    return htmlspecialchars(
        (string) ($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

header("Cache-Control: no-store");

// CSRF protection
if (empty($_SESSION["settings_csrf"])) {
    $_SESSION["settings_csrf"] = bin2hex(random_bytes(32));
}

$message = $_SESSION["settings_flash"]["message"] ?? "";
$messageType = $_SESSION["settings_flash"]["type"] ?? "";

unset($_SESSION["settings_flash"]);

// Validate form input types
function settingsInput(string $name): string {
    $value = $_POST[$name] ?? "";

    if (!is_string($value)) {
        throw new InvalidArgumentException("Invalid form data.");
    }

    return $value;
}

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        $token = settingsInput("csrf_token");

        if (!hash_equals($_SESSION["settings_csrf"], $token)) {
            http_response_code(403);

            throw new InvalidArgumentException(
                "Invalid security token. Please refresh the page."
            );
        }

        $action = settingsInput("action");
        $currentPassword = settingsInput("current_password");

        $firstName = "";
        $lastName = "";
        $newPassword = "";

        if (
            $currentPassword === "" ||
            strlen($currentPassword) > 1024 ||
            strpos($currentPassword, "\0") !== false
        ) {
            throw new InvalidArgumentException(
                "Please enter a valid current password."
            );
        }

        // Validate profile information
        if ($action === "update_profile") {

            $firstName = trim(settingsInput("first_name"));
            $lastName = trim(settingsInput("last_name"));

            if (
                $firstName === "" ||
                $lastName === "" ||
                !mb_check_encoding($firstName, "UTF-8") ||
                !mb_check_encoding($lastName, "UTF-8") ||
                mb_strlen($firstName, "UTF-8") > 100 ||
                mb_strlen($lastName, "UTF-8") > 100
            ) {
                throw new InvalidArgumentException(
                    "Please enter valid names of up to 100 characters."
                );
            }

        // Validate new password
        } elseif ($action === "change_password") {

            $newPassword = settingsInput("new_password");
            $confirmPassword = settingsInput("confirm_password");

            if (
                !mb_check_encoding($newPassword, "UTF-8") ||
                strpos($newPassword, "\0") !== false ||
                mb_strlen($newPassword, "UTF-8") < 12 ||
                strlen($newPassword) > 72
            ) {
                throw new InvalidArgumentException(
                    "New password must contain at least 12 characters and not exceed 72 bytes."
                );
            }

            if ($newPassword !== $confirmPassword) {
                throw new InvalidArgumentException(
                    "New passwords do not match."
                );
            }

        } else {

            throw new InvalidArgumentException(
                "Invalid settings action."
            );
        }

        $adminId = $admin["user_id"];

        $pdo->beginTransaction();

        // Lock the account during password verification
        $stmt = $pdo->prepare(
            "SELECT password_hash
             FROM users
             WHERE user_id = ?
               AND role = 'admin'
               AND account_status = 'active'
             FOR UPDATE"
        );

        $stmt->execute([$adminId]);

        $account = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$account) {
            http_response_code(403);

            throw new InvalidArgumentException(
                "Administrator account is unavailable."
            );
        }

        // Check failed password attempts
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM admin_settings_attempts
             WHERE admin_id = ?
               AND attempted_at >= NOW() - INTERVAL 15 MINUTE"
        );

        $stmt->execute([$adminId]);

        $failedAttempts = (int) $stmt->fetchColumn();

        if ($failedAttempts >= 5) {
            http_response_code(429);

            throw new InvalidArgumentException(
                "Too many failed attempts. Please try again later."
            );
        }

        // Verify current password
        if (!password_verify(
            $currentPassword,
            $account["password_hash"]
        )) {

            $stmt = $pdo->prepare(
                "INSERT INTO admin_settings_attempts
                 (admin_id, ip_address)
                 VALUES (?, ?)"
            );

            $stmt->execute([
                $adminId,
                $_SERVER["REMOTE_ADDR"] ?? "unknown"
            ]);

            $pdo->commit();

            throw new InvalidArgumentException(
                "Current password is incorrect."
            );
        }

        // Update administrator profile
        if ($action === "update_profile") {

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET first_name = ?,
                     last_name = ?
                 WHERE user_id = ?"
            );

            $stmt->execute([
                $firstName,
                $lastName,
                $adminId
            ]);

            $success = "Admin profile updated successfully.";

        // Change administrator password
        } else {

            if (password_verify(
                $newPassword,
                $account["password_hash"]
            )) {
                throw new InvalidArgumentException(
                    "New password must be different from your current password."
                );
            }

            $newHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            // Check session regeneration
            if (
                $newHash === false ||
                !session_regenerate_id(true)
            ) {
                throw new RuntimeException(
                    "Password security operation failed."
                );
            }

            $stmt = $pdo->prepare(
                "UPDATE users
                 SET password_hash = ?
                 WHERE user_id = ?"
            );

            $stmt->execute([
                $newHash,
                $adminId
            ]);

            $success = "Password changed successfully.";
        }

        $pdo->commit();

        $_SESSION["settings_flash"] = [
            "message" => $success,
            "type" => "success"
        ];

        // Prevent duplicate form submissions
        header("Location: admin_settings.php", true, 303);
        exit;

    } catch (InvalidArgumentException $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message = $exception->getMessage();
        $messageType = "error";

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            "Admin settings error: " .
            $exception->getMessage()
        );

        http_response_code(500);

        $message = "Unable to save settings. Please try again.";
        $messageType = "error";
    }
}

// Load administrator profile
try {

    $stmt = $pdo->prepare(
        "SELECT
            user_id,
            first_name,
            last_name,
            email,
            username,
            role,
            account_status,
            created_at
         FROM users
         WHERE user_id = ?
           AND role = 'admin'
           AND account_status = 'active'
         LIMIT 1"
    );

    $stmt->execute([$admin["user_id"]]);

    $profile = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$profile) {
        http_response_code(403);
        exit("Admin account not found.");
    }

} catch (PDOException $exception) {

    error_log(
        "Settings loading error: " .
        $exception->getMessage()
    );

    http_response_code(500);
    exit("Unable to load settings.");
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Admin Settings | Barangay Chrysanthemum
    </title>

    <link rel="stylesheet" href="admin_dashboard.css">

    <style>

        .settings-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 26px;
        }

        .settings-header h1 {
            color: #27358B;
            margin: 0 0 8px;
        }

        .settings-header p {
            color: #667085;
            margin: 0;
        }

        .settings-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 22px;
            align-items: start;
        }

        .settings-card {
            background: #ffffff;
            border-radius: 14px;
            padding: 26px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.05);
            border-top: 4px solid #F4B83F;
        }

        .settings-card h2 {
            color: #27358B;
            font-size: 20px;
            margin: 0 0 8px;
        }

        .settings-description {
            color: #667085;
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 24px;
        }

        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: #344054;
            margin-bottom: 8px;
        }

        .form-group input {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 12px 14px;
            border: 1px solid #d0d5dd;
            border-radius: 8px;
            font-size: 14px;
            background: white;
            color: #1d2939;
        }

        .form-group input:focus {
            outline: none;
            border-color: #27358B;
            box-shadow: 0 0 0 3px rgba(39,53,139,0.1);
        }

        .form-group input[readonly] {
            background: #f2f4f7;
            color: #667085;
            cursor: not-allowed;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 14px;
        }

        .settings-btn {
            display: inline-block;
            padding: 12px 20px;
            background: #27358B;
            color: #fff;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
        }

        .settings-btn:hover {
            background: #1C286D;
        }

        .settings-btn:focus-visible {
            outline: 3px solid #F4B83F;
            outline-offset: 3px;
        }

        .settings-alert {
            border-radius: 9px;
            padding: 15px 18px;
            margin-bottom: 22px;
            font-size: 14px;
        }

        .settings-alert.success {
            background: #dcfce7;
            color: #166534;
        }

        .settings-alert.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .settings-note {
            background: #f8f9fc;
            border-left: 4px solid #F4B83F;
            padding: 14px;
            border-radius: 6px;
            color: #475467;
            font-size: 13px;
            line-height: 1.6;
            margin-top: 20px;
        }

        .settings-security {
            margin-top: 22px;
        }

        .security-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 0;
            border-bottom: 1px solid #eaecf0;
            font-size: 14px;
        }

        .security-row span:first-child {
            color: #667085;
        }

        .security-row strong {
            color: #27358B;
        }

        @media (max-width: 1000px) {

            .settings-grid {
                grid-template-columns: 1fr;
            }

        }

        @media (max-width: 600px) {

            .settings-card {
                padding: 18px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .security-row {
                flex-wrap: wrap;
            }

        }

    </style>

</head>

<body>

<div class="admin-layout">

    <!-- Shared admin sidebar -->
    <?php require __DIR__ . "/includes/admin_sidebar.php"; ?>

    <main class="main-content">

        <header class="settings-header">

            <div>

                <h1>Admin Settings</h1>

                <p>
                    Manage your administrator profile
                    and account security.
                </p>

            </div>

            <div class="admin-profile">
                Barangay Administrator
            </div>

        </header>

        <!-- Feedback message -->
        <?php if ($message !== ""): ?>

            <div
                class="settings-alert <?= e($messageType) ?>"
                role="alert"
            >
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <div class="settings-grid">

            <!-- Admin profile -->
            <section class="settings-card">

                <h2>Admin Profile</h2>

                <p class="settings-description">
                    Update your administrator name.
                    Enter your current password to confirm changes.
                </p>

                <form
                    method="POST"
                    action="admin_settings.php"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["settings_csrf"]) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="update_profile"
                    >

                    <div class="form-row">

                        <div class="form-group">

                            <label for="first_name">
                                First Name
                            </label>

                            <input
                                type="text"
                                id="first_name"
                                name="first_name"
                                maxlength="100"
                                value="<?= e($profile["first_name"]) ?>"
                                required
                            >

                        </div>

                        <div class="form-group">

                            <label for="last_name">
                                Last Name
                            </label>

                            <input
                                type="text"
                                id="last_name"
                                name="last_name"
                                maxlength="100"
                                value="<?= e($profile["last_name"]) ?>"
                                required
                            >

                        </div>

                    </div>

                    <div class="form-group">

                        <label for="username">
                            Username
                        </label>

                        <input
                            type="text"
                            id="username"
                            value="<?= e($profile["username"] ?: "Not configured") ?>"
                            readonly
                        >

                    </div>

                    <div class="form-group">

                        <label for="email">
                            Email Address
                        </label>

                        <input
                            type="text"
                            id="email"
                            value="<?= e($profile["email"] ?: "Not configured") ?>"
                            readonly
                        >

                    </div>

                    <div class="form-group">

                        <label for="profile_password">
                            Current Password
                        </label>

                        <input
                            type="password"
                            id="profile_password"
                            name="current_password"
                            autocomplete="current-password"
                            required
                        >

                    </div>

                    <button
                        type="submit"
                        class="settings-btn"
                    >
                        Save Profile Changes
                    </button>

                </form>

                <div class="settings-note">
                    Your administrator email is currently
                    not configured. Email editing is disabled
                    to avoid conflicts with existing resident
                    accounts. This does not affect the
                    portal's Gmail notification sender.
                </div>

            </section>

            <!-- Change password -->
            <section class="settings-card">

                <h2>Change Password</h2>

                <p class="settings-description">
                    Keep your administrator account secure
                    by using a strong and unique password.
                </p>

                <form
                    method="POST"
                    action="admin_settings.php"
                >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION["settings_csrf"]) ?>"
                    >

                    <input
                        type="hidden"
                        name="action"
                        value="change_password"
                    >

                    <div class="form-group">

                        <label for="current_password">
                            Current Password
                        </label>

                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            autocomplete="current-password"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="new_password">
                            New Password
                        </label>

                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        >

                    </div>

                    <div class="form-group">

                        <label for="confirm_password">
                            Confirm New Password
                        </label>

                        <input
                            type="password"
                            id="confirm_password"
                            name="confirm_password"
                            minlength="12"
                            autocomplete="new-password"
                            required
                        >

                    </div>

                    <button
                        type="submit"
                        class="settings-btn"
                    >
                        Update Password
                    </button>

                </form>

                <div class="settings-note">
                    Use at least 12 characters.
                    Avoid reusing passwords from other accounts.
                    Keep your new password private.
                </div>

            </section>

        </div>

        <!-- Account information -->
        <section class="settings-card settings-security">

            <h2>Account Information</h2>

            <p class="settings-description">
                Your current administrator account details.
            </p>

            <div class="security-row">

                <span>Account Role</span>

                <strong>Administrator</strong>

            </div>

            <div class="security-row">

                <span>Account Status</span>

                <strong>
                    <?= e(ucfirst($profile["account_status"])) ?>
                </strong>

            </div>

            <div class="security-row">

                <span>Date Registered</span>

                <strong>
                    <?= e($profile["created_at"]) ?>
                </strong>

            </div>

            <div class="security-row">

                <span>Account Access</span>

                <strong>Admin Only</strong>

            </div>

        </section>

    </main>

</div>

<!-- Admin logout -->
<script>

"use strict";

const logoutForm = document.getElementById(
    "admin-logout-form"
);

if (logoutForm) {

    logoutForm.addEventListener(
        "submit",
        async function(event) {

            event.preventDefault();

            try {

                const response = await fetch(
                    "api/logout.php",
                    {
                        method: "POST",
                        credentials: "same-origin"
                    }
                );

                if (!response.ok) {
                    throw new Error("Logout failed.");
                }

                window.location.href = "index.html";

            } catch (error) {

                alert(
                    "Unable to log out. Please try again."
                );

            }

        }
    );

}

</script>

</body>
</html>