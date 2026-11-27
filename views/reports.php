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

$selectedMonth = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('m');
$selectedYear = isset($_GET['year']) ? (int) $_GET['year'] : (int) date('Y');
if ($selectedMonth < 1 || $selectedMonth > 12) {
    $selectedMonth = (int) date('m');
}

$summary = $db->getDashboardSummary($userId, $conn, $selectedMonth, $selectedYear);
$income = (float) ($summary['total_income'] ?? 0);
$expense = (float) ($summary['total_expense'] ?? 0);
$balance = $income - $expense;
$expenseBreakdown = $db->getExpenseBreakdown($userId, $conn, $selectedMonth, $selectedYear);
$monthlyRows = $db->getMonthlyReport($userId, $conn);
$monthYearList = $db->getMonthYearList($userId, $conn);

$months = [];
for ($i = 5; $i >= 0; $i--) {
    $timestamp = strtotime("-$i month");
    $key = date('Y-n', $timestamp);
    $months[$key] = [
        'label' => date('M', $timestamp),
        'income' => 0,
        'expense' => 0
    ];
}
foreach ($monthlyRows as $row) {
    $key = $row['year'] . '-' . (int) $row['month'];
    if (isset($months[$key])) {
        $months[$key]['income'] = (float) $row['income'];
        $months[$key]['expense'] = (float) $row['expense'];
    }
}

$maxMonthly = 1;
foreach ($months as $month) {
    $maxMonthly = max($maxMonthly, $month['income'], $month['expense']);
}

$colors = ['#060e79', '#2684d9', '#f45151', '#f3b22f', '#65a30d', '#8b5cf6'];
$categoryColors = [];
$gradientParts = [];
$runningDegrees = 0;
foreach ($expenseBreakdown as $index => $item) {
    $amount = (float) $item['total_amount'];
    $degrees = $expense > 0 ? ($amount / $expense) * 360 : 0;
    $color = $colors[$index % count($colors)];
    $categoryColors[$item['category']] = $color;
    $gradientParts[] = "$color {$runningDegrees}deg " . ($runningDegrees + $degrees) . 'deg';
    $runningDegrees += $degrees;
}
$donutGradient = empty($gradientParts) ? '#e5e7eb 0deg 360deg' : implode(', ', $gradientParts);
$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | SpendWise</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../css/app-pages.css">
    <style>
        .report-controls { display: flex; justify-content: flex-end; margin-bottom: 16px; }
        .month-select { height: 40px; min-width: 190px; border: 1px solid #060e79; border-radius: 7px; background: #fff; color: #060e79; padding: 0 10px; }
        .report-summary { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 16px; }
        .summary-card { min-height: 118px; padding: 18px 20px; }
        .summary-card .label { color: #6b7280; font-size: 11px; font-weight: 600; }
        .summary-card .amount { margin-top: 10px; font-size: 22px; font-weight: 700; color: #0c0f46; }
        .summary-card.expense .amount { color: #dc2626; }
        .summary-card .note { margin-top: 8px; color: #9ca3af; font-size: 10px; }
        .charts-grid { display: grid; grid-template-columns: 1.35fr 0.65fr; gap: 16px; }
        .chart-card { padding: 18px 20px; min-height: 340px; }
        .chart-card h3 { font-size: 13px; }
        .chart-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
        .legend { display: flex; gap: 14px; color: #6b7280; font-size: 10px; }
        .legend span { display: flex; align-items: center; gap: 5px; }
        .legend i { width: 8px; height: 8px; border-radius: 2px; }
        .bar-chart { height: 270px; display: flex; align-items: flex-end; gap: 18px; padding: 10px 8px 0; border-bottom: 1px solid #e5e7eb; }
        .month-column { flex: 1; height: 100%; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; gap: 7px; }
        .bars { height: 235px; display: flex; align-items: flex-end; gap: 5px; }
        .bar { width: 16px; min-height: 2px; border-radius: 4px 4px 0 0; }
        .bar.income { background: #060e79; }
        .bar.expense { background: #2684d9; }
        .month-label { font-size: 9px; color: #6b7280; height: 14px; }
        .donut-wrap { display: flex; flex-direction: column; align-items: center; gap: 20px; }
        .report-donut { width: 155px; height: 155px; border-radius: 50%; background: conic-gradient(<?php echo $donutGradient; ?>); display: flex; align-items: center; justify-content: center; }
        .report-donut-center { width: 92px; height: 92px; border-radius: 50%; background: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .report-donut-center strong { font-size: 12px; color: #0c0f46; }
        .report-donut-center span { margin-top: 3px; font-size: 8px; color: #9ca3af; }
        .category-list { width: 100%; }
        .category-item { display: flex; align-items: center; justify-content: space-between; padding: 7px 0; font-size: 10px; }
        .category-name { display: flex; align-items: center; gap: 6px; color: #374151; }
        .category-dot { width: 7px; height: 7px; border-radius: 50%; }
        .category-value { color: #6b7280; }
        @media (max-width: 900px) {
            .charts-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 750px) {
            .report-summary { grid-template-columns: 1fr; }
            .bar-chart { gap: 4px; }
            .bar { width: 10px; }
        }
    </style>
</head>
<body>
<div class="dashboard">
    <aside class="sidebar">
        <div class="logo"><i class="fa-solid fa-wallet"></i><span>SpendWise</span></div>
        <nav class="nav">
            <a href="dashboard.php" class="nav-item"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="transactions.php" class="nav-item"><i class="fa-solid fa-arrow-right-arrow-left"></i><span>Transactions</span></a>
            <a href="budget.php" class="nav-item"><i class="fa-solid fa-chart-pie"></i><span>Budget</span></a>
            <a href="reports.php" class="nav-item active"><i class="fa-solid fa-chart-column"></i><span>Reports</span></a>
            <a href="settings.php" class="nav-item"><i class="fa-solid fa-gear"></i><span>Settings</span></a>
        </nav>
        <div class="logout"><a href="../logout.php" class="nav-item"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a></div>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <h1>Reports</h1>
            <div class="topbar-right">
                <button class="notification" type="button"><i class="fa-regular fa-bell"></i></button>
                <div class="profile">
                    <div class="avatar"><?php echo strtoupper(substr($_SESSION['user_name'] ?? 'U', 0, 1)); ?></div>
                    <div class="profile-details"><strong><?php echo htmlspecialchars($_SESSION['user_name'] ?? 'User'); ?></strong><small>Premium</small></div>
                </div>
            </div>
        </header>
        <section class="page">
            <div class="report-controls">
                <select class="month-select" id="reportMonth">
                    <option value="<?php echo date('Y-m'); ?>">Current Month (<?php echo date('F Y'); ?>)</option>
                    <?php foreach ($monthYearList as $record):
                        $month = (int) $record['month'];
                        $year = (int) $record['year'];
                        $value = $year . '-' . str_pad((string) $month, 2, '0', STR_PAD_LEFT);
                        $selected = $month === $selectedMonth && $year === $selectedYear ? 'selected' : '';
                    ?>
                        <option value="<?php echo $value; ?>" <?php echo $selected; ?>><?php echo date('F Y', mktime(0, 0, 0, $month, 1, $year)); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="report-summary">
                <div class="card summary-card"><div class="label">Total Balance</div><div class="amount">৳ <?php echo number_format($balance, 2); ?></div><div class="note">Income minus expenses</div></div>
                <div class="card summary-card"><div class="label">Total Income</div><div class="amount">৳ <?php echo number_format($income, 2); ?></div><div class="note">Selected month</div></div>
                <div class="card summary-card expense"><div class="label">Total Expense</div><div class="amount">৳ <?php echo number_format($expense, 2); ?></div><div class="note">Selected month</div></div>
            </div>
            <div class="charts-grid">
                <div class="card chart-card">
                    <div class="chart-header">
                        <h3>Income vs Expense</h3>
                        <div class="legend"><span><i style="background:#060e79"></i>Income</span><span><i style="background:#2684d9"></i>Expense</span></div>
                    </div>
                    <div class="bar-chart">
                        <?php foreach ($months as $month):
                            $incomeHeight = round(($month['income'] / $maxMonthly) * 235);
                            $expenseHeight = round(($month['expense'] / $maxMonthly) * 235);
                        ?>
                            <div class="month-column">
                                <div class="bars">
                                    <div class="bar income" style="height: <?php echo $incomeHeight; ?>px" title="Income: ৳<?php echo number_format($month['income'], 2); ?>"></div>
                                    <div class="bar expense" style="height: <?php echo $expenseHeight; ?>px" title="Expense: ৳<?php echo number_format($month['expense'], 2); ?>"></div>
                                </div>
                                <div class="month-label"><?php echo $month['label']; ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="card chart-card">
                    <div class="chart-header"><h3>Expense Breakdown</h3></div>
                    <div class="donut-wrap">
                        <div class="report-donut"><div class="report-donut-center"><strong>৳ <?php echo number_format($expense, 2); ?></strong><span>Total Expense</span></div></div>
                        <div class="category-list">
                            <?php if (!empty($expenseBreakdown)): ?>
                                <?php foreach ($expenseBreakdown as $item):
                                    $amount = (float) $item['total_amount'];
                                    $percent = $expense > 0 ? round(($amount / $expense) * 100) : 0;
                                ?>
                                    <div class="category-item">
                                        <div class="category-name"><span class="category-dot" style="background:<?php echo $categoryColors[$item['category']]; ?>"></span><?php echo htmlspecialchars($item['category']); ?></div>
                                        <div class="category-value">৳ <?php echo number_format($amount, 2); ?> (<?php echo $percent; ?>%)</div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="category-item">No expenses for this month.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>
</div>
<script>
document.getElementById('reportMonth').addEventListener('change', function () {
    const [year, month] = this.value.split('-');
    window.location.href = 'reports.php?month=' + month + '&year=' + year;
});
</script>
</body>
</html>
