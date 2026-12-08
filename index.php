<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

$view = scalar_string($_GET['view'] ?? 'dashboard');
$errors = [];
$old = [];
$record = null;
$entity = scalar_string($_GET['entity'] ?? $_POST['entity'] ?? '');
$editingId = filter_var($_GET['id'] ?? $_POST['id'] ?? null, FILTER_VALIDATE_INT);

if (isset($_GET['api']) && $_GET['api'] === 'campaigns') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $search = trim(scalar_string($_GET['q'] ?? ''));
    $results = list_campaigns($search);
    echo json_encode(
        ['data' => $results, 'meta' => ['count' => count($results)]],
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = scalar_string($_POST['action'] ?? '');

    if ($action === 'login') {
        $login = trim(scalar_string($_POST['login'] ?? ''));
        $password = scalar_string($_POST['password'] ?? '');
        $user = $login === '' ? null : find_user_by_login($login);
        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            unset($user['password_hash']);
            $_SESSION['user'] = $user;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            set_flash('success', 'Welcome back, ' . $user['username'] . '.');
            redirect('index.php');
        }
        $view = 'login';
        $old = ['login' => $login];
        $errors['form'] = 'The username/email or password was not correct.';
    } elseif ($action === 'register') {
        $old = $_POST;
        $old['role'] = 'donor';
        $errors = validate_record('users', $old);
        if (!$errors) {
            save_record('users', $old);
            set_flash('success', 'Your account is ready. Please sign in.');
            redirect('index.php?view=login');
        }
        $view = 'register';
    } elseif ($action === 'logout') {
        require_login();
        $_SESSION = [];
        session_regenerate_id(true);
        set_flash('success', 'You have signed out.');
        redirect('index.php');
    } elseif ($action === 'save_record') {
        require_admin();
        if (!valid_entity($entity)) {
            http_response_code(400);
            exit('Invalid record type.');
        }
        $id = $editingId !== false && $editingId > 0 ? $editingId : null;
        $old = $_POST;
        $errors = validate_record($entity, $old, $id);
        if (!$errors) {
            try {
                $savedId = save_record($entity, $old, $id);
                if ($entity === 'users' && (int)current_user()['user_id'] === $savedId) {
                    $_SESSION['user']['username'] = $old['username'];
                    $_SESSION['user']['email'] = $old['email'];
                    $_SESSION['user']['role'] = $old['role'];
                }
                set_flash('success', entity_label($entity) . ' record saved.');
                redirect('index.php?view=' . rawurlencode($entity));
            } catch (PDOException $exception) {
                error_log('Charity app save failed: ' . $exception->getMessage());
                $errors['form'] = 'The record could not be saved. Check that unique values are not already used.';
            }
        }
        $view = 'form';
    } elseif ($action === 'delete_record') {
        require_admin();
        if (!valid_entity($entity) || $editingId === false || $editingId < 1) {
            http_response_code(400);
            exit('Invalid delete request.');
        }
        if ($entity === 'users' && (int)current_user()['user_id'] === $editingId) {
            set_flash('error', 'You cannot delete the account you are currently using.');
            redirect('index.php?view=users');
        }
        try {
            $deleted = delete_record($entity, $editingId);
            set_flash($deleted ? 'success' : 'error', $deleted ? 'Record deleted.' : 'Record was not found.');
        } catch (PDOException $exception) {
            error_log('Charity app delete failed: ' . $exception->getMessage());
            set_flash('error', 'This record is still in use and cannot be deleted.');
        }
        redirect('index.php?view=' . rawurlencode($entity));
    } elseif ($action === 'donate') {
        require_login();
        $old = $_POST;
        $old['donor_name'] = current_user()['username'];
        $errors = validate_record('donations', $old);
        if (!$errors) {
            try {
                save_record('donations', $old);
                set_flash('success', 'Thank you. Your donation has been recorded.');
                redirect('index.php?view=donations');
            } catch (PDOException $exception) {
                error_log('Charity app donation failed: ' . $exception->getMessage());
                $errors['form'] = 'Your donation could not be recorded. Please try again.';
            }
        }
        $view = 'donate';
    } else {
        http_response_code(400);
        exit('Unknown form action.');
    }
}

$user = current_user();
$flash = take_flash();
$campaigns = [];
$rows = [];
$charities = [];
$campaignChoices = [];

if ($view === 'users' || $view === 'charities' || $view === 'campaigns' || $view === 'donations') {
    if ($view !== 'donations' || ($user && $user['role'] === 'admin')) {
        require_admin();
    } else {
        require_login();
    }
    $rows = list_records($view, $user);
    $entity = $view;
}

if ($view === 'form') {
    require_admin();
    if (!valid_entity($entity)) {
        http_response_code(404);
        exit('Record type not found.');
    }
    if ($editingId !== false && $editingId > 0) {
        $record = find_record($entity, $editingId);
        if (!$record) {
            set_flash('error', 'The requested record was not found.');
            redirect('index.php?view=' . rawurlencode($entity));
        }
    }
}

if ($view === 'donate') {
    require_login();
    $campaignChoices = campaign_options();
    if (!$campaignChoices) {
        set_flash('error', 'There are no campaigns accepting donations yet.');
        redirect('index.php');
    }
}

if ($view === 'dashboard') {
    $campaigns = list_campaigns();
}

if (!in_array($view, ['dashboard', 'login', 'register', 'users', 'charities', 'campaigns', 'donations', 'form', 'donate'], true)) {
    http_response_code(404);
    $view = 'dashboard';
}

$pageTitles = [
    'dashboard' => 'Find a cause',
    'login' => 'Sign in',
    'register' => 'Create an account',
    'users' => 'User accounts',
    'charities' => 'Charities',
    'campaigns' => 'Campaigns',
    'donations' => 'Donations',
    'form' => (($editingId !== false && $editingId > 0) ? 'Edit ' : 'Add ')
        . (['users' => 'User', 'charities' => 'Charity', 'campaigns' => 'Campaign', 'donations' => 'Donation'][$entity] ?? 'Record'),
    'donate' => 'Make a donation',
];
$pageTitle = $pageTitles[$view] ?? 'Charity Fundraising';
$formValue = static function (string $key, array $record, array $old): string {
    return scalar_string($old[$key] ?? $record[$key] ?? '');
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($_SESSION['csrf_token']) ?>">
    <title><?= e($pageTitle) ?> | Kindred</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php"><span class="brand-mark">O</span><span>OCFS<span class="brand-dot">.</span></span></a>
    <nav class="main-nav" aria-label="Main navigation">
        <a href="index.php">Discover</a>
        <?php if ($user): ?>
            <a href="index.php?view=donations">My impact</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a href="index.php?view=campaigns">Manage</a>
            <?php endif; ?>
            <span class="nav-user">Hi, <?= e($user['username']) ?></span>
            <form class="nav-form" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button class="nav-link" type="submit">Sign out</button>
            </form>
        <?php else: ?>
            <a href="index.php?view=login">Sign in</a>
            <a class="button button-small" href="index.php?view=register">Join us</a>
        <?php endif; ?>
    </nav>
</header>

<main class="page-shell">
    <?php if ($flash): ?>
        <div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors['form'])): ?>
        <div class="notice notice-error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <?php if ($view === 'dashboard'): ?>
        <section class="hero">
            <div class="hero-copy">
                <p class="eyebrow">Online Charity Fundraising System</p>
                <h1>Small acts.<br><span>Lasting change.</span></h1>
                <p class="hero-description">Meet the people doing meaningful work and help their ideas reach further.</p>
                <div class="hero-actions">
                    <a class="button" href="#campaigns">Explore campaigns <span aria-hidden="true">↓</span></a>
                    <?php if ($user && $user['role'] === 'admin'): ?>
                        <a class="button button-quiet" href="index.php?view=form&amp;entity=campaigns">Add campaign <span aria-hidden="true">+</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="hero-art">
                <img class="hero-image" src="assets/images/homeimg.jpg" alt="Many hands joining around a globe">
            </div>
        </section>
        <section class="section" id="campaigns">
            <div class="section-heading">
                <div><p class="eyebrow">Make it matter</p><h2>Causes to care about</h2></div>
                <label class="search-wrap"><span class="sr-only">Search campaigns</span><span aria-hidden="true">⌕</span>
                    <input id="campaign-search" type="search" placeholder="Search campaigns" autocomplete="off">
                </label>
            </div>
            <p class="search-status" id="search-status" aria-live="polite"></p>
            <div class="campaign-grid" id="campaign-list">
                <?php foreach ($campaigns as $campaign): ?>
                    <?php $progress = min(100, (float)$campaign['raised_amount'] / (float)$campaign['target_amount'] * 100); ?>
                    <?php
                    $campaignImage = 'assets/images/community-support.jpg';
                    if (stripos($campaign['title'], 'orphan') !== false || stripos($campaign['title'], 'child') !== false) {
                        $campaignImage = 'assets/images/orphan-support.jpg';
                    } elseif (stripos($campaign['title'], 'classroom') !== false || stripos($campaign['title'], 'school') !== false || stripos($campaign['title'], 'education') !== false) {
                        $campaignImage = 'assets/images/classroom.jpg';
                    } elseif (stripos($campaign['title'], 'garden') !== false || stripos($campaign['title'], 'plant') !== false) {
                        $campaignImage = 'assets/images/community-garden.jpg';
                    } elseif (stripos($campaign['title'], 'meal') !== false || stripos($campaign['title'], 'food') !== false) {
                        $campaignImage = 'assets/images/community-meal.jpg';
                    }
                    ?>
                    <article class="campaign-card">
                        <div class="campaign-image">
                            <img src="<?= e($campaignImage) ?>" alt="<?= e($campaign['title']) ?>">
                            <span class="campaign-tag"><?= e($campaign['charity_name']) ?></span>
                        </div>
                        <div class="campaign-body">
                            <h3><?= e($campaign['title']) ?></h3>
                            <div class="progress-track" aria-label="<?= e(round($progress)) ?>% funded"><span style="width: <?= e(number_format($progress, 2, '.', '')) ?>%"></span></div>
                            <div class="campaign-totals"><strong>$<?= e(number_format((float)$campaign['raised_amount'], 2)) ?></strong><span>of $<?= e(number_format((float)$campaign['target_amount'], 2)) ?></span></div>
                            <p class="campaign-deadline">Ends <?= e(date('M j, Y', strtotime($campaign['end_date']))) ?></p>
                            <?php if ($user): ?>
                                <form class="donate-inline" method="post">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="donate">
                                    <input type="hidden" name="campaign_id" value="<?= e($campaign['campaign_id']) ?>">
                                    <label class="sr-only" for="amount-<?= e($campaign['campaign_id']) ?>">Donation amount for <?= e($campaign['title']) ?></label>
                                    <span class="currency">$</span><input id="amount-<?= e($campaign['campaign_id']) ?>" name="amount" type="number" min="0.01" step="0.01" placeholder="Amount" required>
                                    <button class="button button-small" type="submit">Give</button>
                                </form>
                            <?php else: ?>
                                <a class="text-link" href="index.php?view=login">Sign in to support this cause <span aria-hidden="true">→</span></a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
                <?php if (!$campaigns): ?><div class="empty-state"><span>✳</span><h3>Good things are growing</h3><p>Campaigns will appear here as soon as they're ready.</p></div><?php endif; ?>
            </div>
            <noscript><p class="muted">Live search needs JavaScript; all campaigns are shown above.</p></noscript>
        </section>
        <section class="impact-banner"><div><p class="eyebrow">Every contribution counts</p><h2>Be part of someone's<br>brighter tomorrow.</h2></div><a class="button button-light" href="<?= $user ? 'index.php?view=donations' : 'index.php?view=register' ?>">Make your impact</a></section>

    <?php elseif ($view === 'login' || $view === 'register'): ?>
        <section class="auth-layout">
            <div class="auth-aside"><p class="eyebrow">Kindness, in motion</p><h1>Your generosity<br>can go a long way.</h1><p>Join a community turning compassion into real-world change.</p></div>
            <div class="panel auth-panel">
                <p class="eyebrow"><?= $view === 'login' ? 'Welcome back' : 'Start here' ?></p>
                <h2><?= $view === 'login' ? 'Sign in to Kindred' : 'Create your account' ?></h2>
                <p class="muted"><?= $view === 'login' ? 'Continue supporting the causes you love.' : 'Follow your giving and find causes that move you.' ?></p>
                <form method="post" class="stack-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= e($view === 'login' ? 'login' : 'register') ?>">
                    <?php if ($view === 'register'): ?>
                        <label>Username<input name="username" maxlength="50" autocomplete="username" required value="<?= e($old['username'] ?? '') ?>"><?php if (!empty($errors['username'])): ?><small class="field-error"><?= e($errors['username']) ?></small><?php endif; ?></label>
                        <label>Email address<input name="email" type="email" maxlength="120" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>"><?php if (!empty($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?></label>
                    <?php else: ?>
                        <label>Username or email<input name="login" autocomplete="username" required value="<?= e($old['login'] ?? '') ?>"></label>
                    <?php endif; ?>
                    <label>Password<input name="password" type="password" minlength="10" autocomplete="<?= $view === 'login' ? 'current-password' : 'new-password' ?>" required><?php if (!empty($errors['password'])): ?><small class="field-error"><?= e($errors['password']) ?></small><?php endif; ?></label>
                    <button class="button button-wide" type="submit"><?= $view === 'login' ? 'Sign in' : 'Create account' ?></button>
                </form>
                <p class="auth-switch"><?= $view === 'login' ? 'New to Kindred? <a href="index.php?view=register">Create an account</a>' : 'Already have an account? <a href="index.php?view=login">Sign in</a>' ?></p>
            </div>
        </section>

    <?php elseif (in_array($view, ['users', 'charities', 'campaigns', 'donations'], true)): ?>
        <section class="section management">
            <div class="section-heading">
                <div><p class="eyebrow"><?= $user['role'] === 'admin' ? 'Workspace' : 'Your generosity' ?></p><h1><?= e($user['role'] !== 'admin' && $view === 'donations' ? 'My donations' : entity_label($view)) ?></h1></div>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="button" href="index.php?view=form&amp;entity=<?= e($view) ?>">Add <?= e(['users' => 'User', 'charities' => 'Charity', 'campaigns' => 'Campaign', 'donations' => 'Donation'][$view]) ?> <span aria-hidden="true">+</span></a>
                <?php endif; ?>
            </div>
            <?php if ($user['role'] === 'admin'): ?>
                <div class="admin-tabs"><?php foreach (['campaigns', 'charities', 'donations', 'users'] as $tab): ?><a class="<?= $view === $tab ? 'active' : '' ?>" href="index.php?view=<?= e($tab) ?>"><?= e(entity_label($tab)) ?></a><?php endforeach; ?></div>
            <?php endif; ?>
            <?php if ($rows): ?>
                <div class="table-wrap"><table><thead><tr>
                    <?php if ($view === 'users'): ?><th>Username</th><th>Email</th><th>Role</th><th>Joined</th>
                    <?php elseif ($view === 'charities'): ?><th>Charity</th><th>Registration no.</th><th>Contact email</th>
                    <?php elseif ($view === 'campaigns'): ?><th>Campaign</th><th>Charity</th><th>Raised</th><th>Target</th><th>Ends</th>
                    <?php else: ?><th>Campaign</th><th>Donor</th><th>Amount</th><th>Date</th><?php endif; ?>
                    <?php if ($user['role'] === 'admin'): ?><th>Actions</th><?php endif; ?>
                </tr></thead><tbody>
                    <?php foreach ($rows as $row): ?><tr>
                        <?php if ($view === 'users'): ?><td><?= e($row['username']) ?></td><td><?= e($row['email']) ?></td><td><span class="role-pill"><?= e($row['role']) ?></span></td><td><?= e(date('M j, Y', strtotime($row['created_at']))) ?></td>
                        <?php elseif ($view === 'charities'): ?><td class="strong-cell"><?= e($row['name']) ?></td><td><?= e($row['registration_no']) ?></td><td><?= e($row['contact_email']) ?></td>
                        <?php elseif ($view === 'campaigns'): ?><td class="strong-cell"><?= e($row['title']) ?></td><td><?= e($row['charity_name']) ?></td><td>$<?= e(number_format((float)$row['raised_amount'], 2)) ?></td><td>$<?= e(number_format((float)$row['target_amount'], 2)) ?></td><td><?= e(date('M j, Y', strtotime($row['end_date']))) ?></td>
                        <?php else: ?><td class="strong-cell"><?= e($row['campaign_title']) ?></td><td><?= e($row['donor_name']) ?></td><td>$<?= e(number_format((float)$row['amount'], 2)) ?></td><td><?= e(date('M j, Y', strtotime($row['donated_at']))) ?></td><?php endif; ?>
                        <?php if ($user['role'] === 'admin'): ?>
                            <?php $rowId = $row[['users' => 'user_id', 'charities' => 'charity_id', 'campaigns' => 'campaign_id', 'donations' => 'donation_id'][$view]]; ?>
                            <?php $rowName = $row[['users' => 'username', 'charities' => 'name', 'campaigns' => 'title', 'donations' => 'campaign_title'][$view]]; ?>
                            <td><div class="row-actions"><a href="index.php?view=form&amp;entity=<?= e($view) ?>&amp;id=<?= e($rowId) ?>">Edit</a>
                                <form method="post" data-confirm="Delete <?= e($rowName) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="delete_record"><input type="hidden" name="entity" value="<?= e($view) ?>"><input type="hidden" name="id" value="<?= e($rowId) ?>"><button class="delete-link" type="submit">Delete</button></form>
                            </div></td>
                        <?php endif; ?>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
            <?php else: ?><div class="empty-state"><span>✳</span><h3>Nothing here just yet</h3><p><?= $view === 'donations' && $user['role'] !== 'admin' ? 'Your contributions will show up here.' : 'Add a record to get started.' ?></p></div><?php endif; ?>
        </section>

    <?php elseif ($view === 'form'): ?>
        <?php
        $charities = $entity === 'campaigns' ? charity_options() : [];
        $campaignChoices = $entity === 'donations' ? campaign_options() : [];
        ?>
        <section class="form-layout">
            <a class="back-link" href="index.php?view=<?= e($entity) ?>">← Back to <?= e(strtolower(entity_label($entity))) ?></a>
            <div class="panel form-panel">
                <p class="eyebrow">Workspace / <?= e(entity_label($entity)) ?></p>
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($entity === 'campaigns' && !$charities): ?><div class="notice notice-error">Create a charity before adding a campaign.</div><?php endif; ?>
                <form method="post" class="stack-form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="save_record"><input type="hidden" name="entity" value="<?= e($entity) ?>">
                    <?php if ($editingId !== false && $editingId > 0): ?><input type="hidden" name="id" value="<?= e($editingId) ?>"><?php endif; ?>
                    <?php if ($entity === 'users'): ?>
                        <label>Username<input name="username" maxlength="50" required value="<?= e($formValue('username', $record ?? [], $old)) ?>"><?php if (!empty($errors['username'])): ?><small class="field-error"><?= e($errors['username']) ?></small><?php endif; ?></label>
                        <label>Email<input name="email" type="email" maxlength="120" required value="<?= e($formValue('email', $record ?? [], $old)) ?>"><?php if (!empty($errors['email'])): ?><small class="field-error"><?= e($errors['email']) ?></small><?php endif; ?></label>
                        <label>Password<?= $record ? ' (leave blank to keep current password)' : '' ?><input name="password" type="password" minlength="10" <?= $record ? '' : 'required' ?>><?php if (!empty($errors['password'])): ?><small class="field-error"><?= e($errors['password']) ?></small><?php endif; ?></label>
                        <label>Role<select name="role" required><option value="donor" <?= $formValue('role', $record ?? [], $old) === 'donor' ? 'selected' : '' ?>>Donor</option><option value="admin" <?= $formValue('role', $record ?? [], $old) === 'admin' ? 'selected' : '' ?>>Administrator</option></select><?php if (!empty($errors['role'])): ?><small class="field-error"><?= e($errors['role']) ?></small><?php endif; ?></label>
                    <?php elseif ($entity === 'charities'): ?>
                        <label>Charity name<input name="name" maxlength="150" required value="<?= e($formValue('name', $record ?? [], $old)) ?>"><?php if (!empty($errors['name'])): ?><small class="field-error"><?= e($errors['name']) ?></small><?php endif; ?></label>
                        <label>Registration number<input name="registration_no" maxlength="80" required value="<?= e($formValue('registration_no', $record ?? [], $old)) ?>"><?php if (!empty($errors['registration_no'])): ?><small class="field-error"><?= e($errors['registration_no']) ?></small><?php endif; ?></label>
                        <label>Contact email<input name="contact_email" type="email" maxlength="120" required value="<?= e($formValue('contact_email', $record ?? [], $old)) ?>"><?php if (!empty($errors['contact_email'])): ?><small class="field-error"><?= e($errors['contact_email']) ?></small><?php endif; ?></label>
                    <?php elseif ($entity === 'campaigns'): ?>
                        <label>Campaign title<input name="title" maxlength="180" required value="<?= e($formValue('title', $record ?? [], $old)) ?>"><?php if (!empty($errors['title'])): ?><small class="field-error"><?= e($errors['title']) ?></small><?php endif; ?></label>
                        <label>Charity<select name="charity_id" required><option value="">Choose a charity</option><?php foreach ($charities as $charity): ?><option value="<?= e($charity['charity_id']) ?>" <?= $formValue('charity_id', $record ?? [], $old) === (string)$charity['charity_id'] ? 'selected' : '' ?>><?= e($charity['name']) ?></option><?php endforeach; ?></select><?php if (!empty($errors['charity_id'])): ?><small class="field-error"><?= e($errors['charity_id']) ?></small><?php endif; ?></label>
                        <label>Fundraising target<input name="target_amount" type="number" min="0.01" max="999999999" step="0.01" required value="<?= e($formValue('target_amount', $record ?? [], $old)) ?>"><?php if (!empty($errors['target_amount'])): ?><small class="field-error"><?= e($errors['target_amount']) ?></small><?php endif; ?></label>
                        <label>End date<input name="end_date" type="date" required value="<?= e($formValue('end_date', $record ?? [], $old)) ?>"><?php if (!empty($errors['end_date'])): ?><small class="field-error"><?= e($errors['end_date']) ?></small><?php endif; ?></label>
                        <p class="muted form-hint">Raised amount is calculated from recorded donations.</p>
                    <?php else: ?>
                        <label>Campaign<select name="campaign_id" required><option value="">Choose a campaign</option><?php foreach ($campaignChoices as $campaign): ?><option value="<?= e($campaign['campaign_id']) ?>" <?= $formValue('campaign_id', $record ?? [], $old) === (string)$campaign['campaign_id'] ? 'selected' : '' ?>><?= e($campaign['title']) ?></option><?php endforeach; ?></select><?php if (!empty($errors['campaign_id'])): ?><small class="field-error"><?= e($errors['campaign_id']) ?></small><?php endif; ?></label>
                        <label>Donor name<input name="donor_name" maxlength="100" required value="<?= e($formValue('donor_name', $record ?? [], $old)) ?>"><?php if (!empty($errors['donor_name'])): ?><small class="field-error"><?= e($errors['donor_name']) ?></small><?php endif; ?></label>
                        <label>Amount<input name="amount" type="number" min="0.01" max="999999999" step="0.01" required value="<?= e($formValue('amount', $record ?? [], $old)) ?>"><?php if (!empty($errors['amount'])): ?><small class="field-error"><?= e($errors['amount']) ?></small><?php endif; ?></label>
                    <?php endif; ?>
                    <div class="form-actions"><button class="button" type="submit">Save changes</button><a class="button button-quiet" href="index.php?view=<?= e($entity) ?>">Cancel</a></div>
                </form>
            </div>
        </section>

    <?php elseif ($view === 'donate'): ?>
        <section class="form-layout">
            <a class="back-link" href="index.php">← Back to campaigns</a>
            <div class="panel form-panel"><p class="eyebrow">Make a difference</p><h1>Make a donation</h1>
                <form method="post" class="stack-form">
                    <?= csrf_field() ?><input type="hidden" name="action" value="donate">
                    <label>Campaign<select name="campaign_id" required><option value="">Choose a campaign</option><?php foreach ($campaignChoices as $campaign): ?><option value="<?= e($campaign['campaign_id']) ?>" <?= ($old['campaign_id'] ?? '') === (string)$campaign['campaign_id'] ? 'selected' : '' ?>><?= e($campaign['title']) ?></option><?php endforeach; ?></select><?php if (!empty($errors['campaign_id'])): ?><small class="field-error"><?= e($errors['campaign_id']) ?></small><?php endif; ?></label>
                    <label>Amount<input name="amount" type="number" min="0.01" max="999999999" step="0.01" required value="<?= e($old['amount'] ?? '') ?>"><?php if (!empty($errors['amount'])): ?><small class="field-error"><?= e($errors['amount']) ?></small><?php endif; ?></label>
                    <p class="muted">This gift will be recorded under your username, <?= e($user['username']) ?>.</p>
                    <button class="button" type="submit">Confirm donation</button>
                </form>
            </div>
        </section>
    <?php endif; ?>
</main>
<footer class="site-footer"><a class="brand" href="index.php"><span class="brand-mark">O</span><span>OCFS<span class="brand-dot">.</span></span></a><p>Made for good things to grow.</p><span>© <?= e(date('Y')) ?> OCFS Fundraising</span></footer>
</body>
</html>
