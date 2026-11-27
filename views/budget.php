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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category = trim($_POST['category'] ?? '');
    $amount = trim($_POST['amount'] ?? '');

    if ($category === '' || !is_numeric($amount) || (float) $amount < 0) {
        $error = 'Please enter a category and a valid budget amount.';
    } elseif ($db->saveBudget($userId, $category, (float) $amount, $conn)) {
        $success = 'Budget saved successfully.';
    } else {
        $error = 'Unable to save the budget.';
    }
}

$budgets = $db->getBudgets($userId, $conn);
$budgetMap = [];
foreach ($budgets as $budget) {
    $budgetMap[$budget['category']] = (float) $budget['amount'];
}

$month = date('m');
$year = date('Y');
$summary = $db->getDashboardSummary($userId, $conn, $month, $year);
$totalSpent = (float) ($summary['total_expense'] ?? 0);
$overallBudget = $budgetMap['Overall'] ?? 0;

$categorySpent = [];
$categoryRows = $db->getExpenseBreakdown($userId, $conn, $month, $year);
foreach ($categoryRows as $row) {
    $categorySpent[$row['category']] = (float) $row['total_amount'];
}

$categoryBudgets = [];
foreach ($budgets as $budget) {
    if ($budget['category'] !== 'Overall') {
        $categoryBudgets[] = $budget;
    }
}

$overallPercent = $overallBudget > 0 ? min(100, round(($totalSpent / $overallBudget) * 100)) : 0;
$overallExceeded = $overallBudget > 0 && $totalSpent > $overallBudget;
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Budget | SpendWise</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../css/app-pages.css">
    <style>
        .budget-overview { padding: 22px 24px; margin-bottom: 16px; }
        .budget-overview-head { display: flex; align-items: flex-start; justify-content: space-between; margin-bottom: 16px; }
        .budget-overview h3 { font-size: 13px; color: #374151; }
        .overall-amount { margin-top: 12px; font-size: 20px; font-weight: 700; }
        .progress-track { height: 8px; margin-top: 14px; border-radius: 20px; background: #e5e7eb; overflow: hidden; }
        .progress-bar { height: 100%; border-radius: 20px; background: #060e79; }
        .progress-bar.over-budget, .small-progress span.over-budget { background: #dc2626; }
        .budget-alert { display: flex; align-items: center; gap: 9px; margin-top: 15px; padding: 11px 13px; border: 1px solid #fecaca; border-radius: 7px; background: #fef2f2; color: #b91c1c; font-size: 12px; font-weight: 600; }
        .budget-table { width: 100%; border-collapse: collapse; }
        .budget-table th { padding: 14px 22px; text-align: left; font-size: 11px; color: #6b7280; border-bottom: 1px solid #eef0f4; }
        .budget-table td { padding: 15px 22px; font-size: 12px; border-bottom: 1px solid #eef0f4; }
        .budget-table tr:last-child td { border-bottom: none; }
        .category-name { display: flex; align-items: center; gap: 10px; font-weight: 600; }
        .category-icon { width: 34px; height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center; background: #eef0ff; color: #060e79; }
        .small-progress { width: 120px; height: 8px; border-radius: 20px; background: #e5e7eb; overflow: hidden; }
        .small-progress span { display: block; height: 100%; background: #060e79; border-radius: 20px; }
        .budget-status { display: inline-flex; align-items: center; gap: 5px; padding: 5px 8px; border-radius: 20px; background: #eef0fd; color: #060e79; font-size: 10px; font-weight: 600; white-space: nowrap; }
        .budget-status.over-budget { background: #fef2f2; color: #b91c1c; }
        .budget-status.no-budget { background: #f3f4f6; color: #6b7280; }
        .over-budget-amount { color: #b91c1c; font-weight: 700; }
        @media (max-width: 750px) {
            .budget-table th, .budget-table td { padding: 12px 8px; }
            .budget-table th:nth-child(2), .budget-table td:nth-child(2),
            .budget-table th:nth-child(4), .budget-table td:nth-child(4) { display: none; }
            .budget-table { font-size: 11px; }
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
            <a href="budget.php" class="nav-item active"><i class="fa-solid fa-chart-pie"></i><span>Budget</span></a>
            <a href="reports.php" class="nav-item"><i class="fa-solid fa-chart-column"></i><span>Reports</span></a>
            <a href="settings.php" class="nav-item"><i class="fa-solid fa-gear"></i><span>Settings</span></a>
        </nav>
        <div class="logout"><a href="../logout.php" class="nav-item"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a></div>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <h1>Budget</h1>
            <div class="topbar-right">
                <button class="notification" type="button"><i class="fa-regular fa-bell"></i></button>
                <div class="profile">
                    <div class="avatar"><?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?></div>
                    <div class="profile-details"><strong><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></strong><small>Premium</small></div>
                </div>
            </div>
        </header>
        <section class="page">
            <div class="card budget-overview">
                <div class="budget-overview-head">
                    <div>
                        <h3>Overall Budget</h3>
                        <div class="overall-amount <?php echo $overallExceeded ? 'over-budget-amount' : ''; ?>">৳ <?php echo number_format($totalSpent, 2); ?> / ৳ <?php echo number_format($overallBudget, 2); ?></div>
                    </div>
                    <button class="primary-btn" type="button" id="addBudget"><i class="fa-solid fa-plus"></i>&nbsp; Add Budget</button>
                </div>
                <div class="progress-track"><div class="progress-bar <?php echo $overallExceeded ? 'over-budget' : ''; ?>" style="width: <?php echo $overallPercent; ?>%"></div></div>
                <?php if ($overallExceeded): ?>
                    <div class="budget-alert" role="alert"><i class="fa-solid fa-triangle-exclamation"></i> You are over your overall monthly budget by ৳ <?php echo number_format($totalSpent - $overallBudget, 2); ?>.</div>
                <?php endif; ?>
            </div>
            <div class="card">
                <table class="budget-table">
                    <thead><tr><th>Category</th><th>Spent</th><th>Budget</th><th>Progress</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($categoryBudgets as $budget):
                        $category = $budget['category'];
                        $spent = $categorySpent[$category] ?? 0;
                        $limit = (float) $budget['amount'];
                        $percent = $limit > 0 ? min(100, round(($spent / $limit) * 100)) : 0;
                        $exceeded = $limit > 0 && $spent > $limit;
                    ?>
                        <tr>
                            <td><div class="category-name"><span class="category-icon"><i class="fa-solid fa-tag"></i></span><?php echo htmlspecialchars($category); ?></div></td>
                            <td class="<?php echo $exceeded ? 'over-budget-amount' : ''; ?>">৳ <?php echo number_format($spent, 2); ?></td>
                            <td>৳ <?php echo number_format($limit, 2); ?></td>
                            <td><div class="small-progress"><span class="<?php echo $exceeded ? 'over-budget' : ''; ?>" style="width: <?php echo $percent; ?>%"></span></div></td>
                            <td>
                                <?php if ($exceeded): ?>
                                    <span class="budget-status over-budget"><i class="fa-solid fa-triangle-exclamation"></i> Over by ৳ <?php echo number_format($spent - $limit, 2); ?></span>
                                <?php elseif ($limit <= 0): ?>
                                    <span class="budget-status no-budget">Set budget</span>
                                <?php else: ?>
                                    <span class="budget-status"><i class="fa-solid fa-check"></i> Within budget</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($categoryBudgets)): ?>
                        <tr><td colspan="5">No category budgets yet. Use Add Budget to create one.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
<div class="modal" id="budgetModal">
    <div class="modal-content">
        <div class="modal-header"><h3>Set Budget</h3><button class="close-modal" type="button">&times;</button></div>
        <form method="post" class="form-grid">
            <div class="form-group"><label for="category">Category</label><select name="category" id="category" required><option value="Overall">Overall</option><option>Food & Dining</option><option>Transport</option><option>Shopping</option><option>Bills & Utilities</option><option>Others</option></select></div>
            <div class="form-group"><label for="amount">Monthly Amount (৳)</label><input type="number" name="amount" id="amount" min="0" step="0.01" required></div>
            <div class="modal-actions"><button class="secondary-btn cancel-modal" type="button">Cancel</button><button class="primary-btn" type="submit">Save Budget</button></div>
        </form>
    </div>
</div>
<script>
const modal=document.getElementById('budgetModal');
document.getElementById('addBudget').addEventListener('click',()=>modal.classList.add('show'));
document.querySelector('.close-modal').addEventListener('click',()=>modal.classList.remove('show'));
document.querySelector('.cancel-modal').addEventListener('click',()=>modal.classList.remove('show'));
modal.addEventListener('click',e=>{if(e.target===modal)modal.classList.remove('show');});
setTimeout(()=>document.getElementById('toast')?.remove(),3500);
</script>
</body>
</html>
