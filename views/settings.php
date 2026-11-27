<?php
session_start();
require_once '../models/mydb.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../views/login.php');
    exit;
}

$db = new MyDB();
$conn = $db->createConn();
$userId = (int) $_SESSION['user_id'];
$success = '';
$error = '';
$settings = $db->getUserSettings($userId, $conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name = trim($_POST['name'] ?? '');
        if (strlen($name) < 2) {
            $error = 'Name must be at least 2 characters.';
        } elseif ($db->updateUserName($userId, $name, $conn)) {
            $_SESSION['user_name'] = $name;
            $success = 'Profile updated successfully.';
        } else {
            $error = 'Unable to update profile.';
        }
    }

    if ($action === 'password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $userResult = $db->searchUser($_SESSION['user_email'] ?? '', $conn);
        $validUser = $userResult->num_rows === 1 ? $userResult->fetch_assoc() : null;

        if (!$validUser) {
            $stmt = $conn->prepare('SELECT password FROM users WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $validUser = $stmt->get_result()->fetch_assoc();
        }

        if (!$validUser || !password_verify($currentPassword, $validUser['password'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $error = 'New password must be at least 6 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $error = 'New passwords do not match.';
        } elseif ($db->updateUserPassword($userId, password_hash($newPassword, PASSWORD_DEFAULT), $conn)) {
            $success = 'Password changed successfully.';
        } else {
            $error = 'Unable to change password.';
        }
    }

    if ($action === 'preferences') {
        $currency = trim($_POST['currency'] ?? 'USD');
        $notifications = isset($_POST['notifications']) ? 1 : 0;
        if (!in_array($currency, ['USD', 'EUR', 'GBP', 'BDT'], true)) {
            $currency = 'USD';
        }
        if ($db->saveUserSettings($userId, $currency, $notifications, $conn)) {
            $settings = ['currency' => $currency, 'notifications' => $notifications];
            $success = 'Preferences saved successfully.';
        } else {
            $error = 'Unable to save preferences.';
        }
    }

    if ($action === 'profile') {
        $settings = $db->getUserSettings($userId, $conn);
    }
}

if (!isset($_SESSION['user_email'])) {
    $stmt = $conn->prepare('SELECT email FROM users WHERE id = ?');
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $_SESSION['user_email'] = $row['email'] ?? '';
}

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings | SpendWise</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../css/app-pages.css">
    <style>
        .settings-card { max-width: 900px; }
        .settings-section { padding: 20px 24px; border-bottom: 1px solid #eef0f4; }
        .settings-section:last-child { border-bottom: none; }
        .section-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px; }
        .section-head h3 { font-size: 14px; }
        .section-head button { border: none; background: transparent; color: #060e79; font-size: 12px; font-weight: 600; cursor: pointer; }
        .profile-row { display: flex; align-items: center; gap: 14px; }
        .profile-row .profile-avatar { width: 52px; height: 52px; font-size: 20px; }
        .profile-name { display: flex; flex-direction: column; gap: 4px; }
        .profile-name strong { font-size: 14px; }
        .profile-name span { font-size: 12px; color: #6b7280; }
        .setting-row { display: flex; align-items: center; justify-content: space-between; min-height: 58px; }
        .setting-left { display: flex; align-items: center; gap: 12px; }
        .setting-left i { width: 20px; color: #4b5563; text-align: center; }
        .setting-row button { border: none; background: transparent; color: #374151; cursor: pointer; }
        .setting-row button i { color: #9ca3af; }
        .inline-form { display: none; gap: 10px; grid-template-columns: 1fr 1fr auto; margin-top: 14px; }
        .inline-form.show { display: grid; }
        .password-form { display: none; grid-template-columns: repeat(3, 1fr) auto; align-items: end; gap: 10px; margin-top: 14px; }
        .password-form.show { display: grid; }
        .preferences-form { display: none; grid-template-columns: 1fr 1fr auto; align-items: end; gap: 10px; margin-top: 14px; }
        .preferences-form.show { display: grid; }
        .check-row { height: 42px; display: flex; align-items: center; gap: 8px; font-size: 12px; }
        @media (max-width: 750px) {
            .inline-form, .password-form, .preferences-form { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<?php if ($success): ?><div class="toast" id="toast"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
<?php if ($error): ?><div class="toast error" id="toast"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
<div class="dashboard">
    <aside class="sidebar">
        <div class="logo"><i class="fa-solid fa-wallet"></i><span>SpendWise</span></div>
        <nav class="nav">
            <a href="dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="transactions.php" class="nav-item"><i class="fa-solid fa-arrow-right-arrow-left"></i><span>Transactions</span></a>
            <a href="budget.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i><span>Budget</span></a>
            <a href="reports.php" class="nav-item"><i class="fa-solid fa-chart-column"></i><span>Reports</span></a>
            <a href="settings.php" class="nav-item active"><i class="fa-solid fa-gear"></i><span>Settings</span></a>
        </nav>
        <div class="logout"><a href="../logout.php" class="nav-item"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a></div>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <h1>Settings</h1>
            <div class="topbar-right">
                <button class="notification" type="button"><i class="fa-regular fa-bell"></i></button>
                <div class="profile"><div class="avatar"><?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?></div><div class="profile-details"><strong><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></strong><small>Premium</small></div></div>
            </div>
        </header>
        <section class="page">
            <div class="card settings-card">
                <div class="settings-section">
                    <div class="section-head"><h3>Profile Information</h3><button type="button" id="editProfile">Edit Profile</button></div>
                    <div class="profile-row">
                        <div class="profile-avatar"><?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?></div>
                        <div class="profile-name"><strong><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></strong><span><?php echo htmlspecialchars($_SESSION['user_email'] ?? ''); ?></span></div>
                    </div>
                    <form method="post" class="inline-form" id="profileForm">
                        <input type="hidden" name="action" value="profile">
                        <div class="form-group"><label>Name</label><input name="name" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? ''); ?>" required></div>
                        <button class="primary-btn" type="submit" style="align-self:end">Save</button>
                    </form>
                </div>
                <div class="settings-section">
                    <div class="setting-row"><div class="setting-left"><i class="fa-solid fa-lock"></i><span>Change Password</span></div><button type="button" id="changePassword"><i class="fa-solid fa-chevron-right"></i></button></div>
                    <form method="post" class="password-form" id="passwordForm">
                        <input type="hidden" name="action" value="password">
                        <div class="form-group"><label>Current Password</label><input type="password" name="current_password" required></div>
                        <div class="form-group"><label>New Password</label><input type="password" name="new_password" minlength="6" required></div>
                        <div class="form-group"><label>Confirm Password</label><input type="password" name="confirm_password" minlength="6" required></div>
                        <button class="primary-btn" type="submit">Change</button>
                    </form>
                </div>
                <div class="settings-section">
                    <div class="setting-row"><div class="setting-left"><i class="fa-solid fa-bell"></i><span>Notification Preferences</span></div><button type="button" id="notificationSettings"><i class="fa-solid fa-chevron-right"></i></button></div>
                    <form method="post" class="preferences-form" id="preferencesForm">
                        <input type="hidden" name="action" value="preferences">
                        <div class="form-group"><label>Currency</label><select name="currency"><?php foreach (['USD','EUR','GBP','BDT'] as $currency): ?><option value="<?php echo $currency; ?>" <?php echo $settings['currency'] === $currency ? 'selected' : ''; ?>><?php echo $currency; ?></option><?php endforeach; ?></select></div>
                        <label class="check-row"><input type="checkbox" name="notifications" <?php echo $settings['notifications'] ? 'checked' : ''; ?>> Email notifications</label>
                        <button class="primary-btn" type="submit">Save</button>
                    </form>
                </div>
                <div class="settings-section">
                    <div class="setting-row"><div class="setting-left"><i class="fa-solid fa-earth-americas"></i><span>Currency</span></div><button type="button" id="currencySettings"><?php echo htmlspecialchars($settings['currency']); ?>&nbsp; <i class="fa-solid fa-chevron-right"></i></button></div>
                </div>
            </div>
        </section>
    </main>
</div>
<script>
document.getElementById('editProfile').addEventListener('click',()=>document.getElementById('profileForm').classList.toggle('show'));
document.getElementById('changePassword').addEventListener('click',()=>document.getElementById('passwordForm').classList.toggle('show'));
document.getElementById('notificationSettings').addEventListener('click',()=>document.getElementById('preferencesForm').classList.toggle('show'));
document.getElementById('currencySettings').addEventListener('click',()=>document.getElementById('preferencesForm').classList.toggle('show'));
setTimeout(()=>document.getElementById('toast')?.remove(),3500);
</script>
</body>
</html>
