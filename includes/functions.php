<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars(scalar_string($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function scalar_string(mixed $value): string
{
    return is_scalar($value) ? (string)$value : '';
}

function redirect(string $url): void
{
    header('Location: ' . $url, true, 303);
    exit;
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token'] ?? '') . '">';
}

function verify_csrf(): void
{
    $submitted = scalar_string($_POST['csrf_token'] ?? '');
    $stored = scalar_string($_SESSION['csrf_token'] ?? '');
    if ($stored === '' || !hash_equals($stored, $submitted)) {
        http_response_code(403);
        exit('The request could not be verified. Reload the page and try again.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function require_login(): void
{
    if (current_user() === null) {
        set_flash('error', 'Please sign in to continue.');
        redirect('index.php?view=login');
    }
}

function require_admin(): void
{
    require_login();
    if (current_user()['role'] !== 'admin') {
        http_response_code(403);
        exit('Administrator access is required.');
    }
}

function entity_label(string $entity): string
{
    $labels = [
        'users' => 'Users',
        'charities' => 'Charities',
        'campaigns' => 'Campaigns',
        'donations' => 'Donations',
    ];
    return $labels[$entity] ?? 'Records';
}

function valid_entity(string $entity): bool
{
    return in_array($entity, ['users', 'charities', 'campaigns', 'donations'], true);
}

function campaign_image_path(string $title): string
{
    if (stripos($title, 'orphan') !== false || stripos($title, 'child') !== false) {
        return 'assets/images/orphan-support.jpg';
    }
    if (stripos($title, 'classroom') !== false || stripos($title, 'school') !== false || stripos($title, 'education') !== false) {
        return 'assets/images/classroom.jpg';
    }
    if (stripos($title, 'garden') !== false || stripos($title, 'plant') !== false) {
        return 'assets/images/community-garden.jpg';
    }
    if (stripos($title, 'meal') !== false || stripos($title, 'food') !== false) {
        return 'assets/images/community-meal.jpg';
    }
    return 'assets/images/community-support.jpg';
}
