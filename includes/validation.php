<?php
declare(strict_types=1);

function validate_record(string $entity, array $input, ?int $id = null): array
{
    $errors = [];
    if ($entity === 'users') {
        $username = trim(scalar_string($input['username'] ?? ''));
        $email = trim(scalar_string($input['email'] ?? ''));
        $password = scalar_string($input['password'] ?? '');
        $role = scalar_string($input['role'] ?? 'donor');
        if ($username === '' || strlen($username) > 50) {
            $errors['username'] = 'Enter a username of up to 50 characters.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            $errors['email'] = 'Enter a valid email address (maximum 120 characters).';
        }
        if ($id === null && strlen($password) < 10) {
            $errors['password'] = 'Password must be at least 10 characters.';
        } elseif ($password !== '' && strlen($password) < 10) {
            $errors['password'] = 'Password must be at least 10 characters.';
        }
        if (!in_array($role, ['admin', 'donor'], true)) {
            $errors['role'] = 'Choose a valid user role.';
        }
        if ($username !== '' && strlen($username) <= 50) {
            $stmt = db()->prepare('SELECT user_id FROM users WHERE username = :value AND user_id <> :id');
            $stmt->execute([':value' => $username, ':id' => $id ?? 0]);
            if ($stmt->fetch()) {
                $errors['username'] = 'That username is already in use.';
            }
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $stmt = db()->prepare('SELECT user_id FROM users WHERE email = :value AND user_id <> :id');
            $stmt->execute([':value' => $email, ':id' => $id ?? 0]);
            if ($stmt->fetch()) {
                $errors['email'] = 'That email address is already in use.';
            }
        }
    } elseif ($entity === 'charities') {
        $name = trim(scalar_string($input['name'] ?? ''));
        $registration = trim(scalar_string($input['registration_no'] ?? ''));
        $email = trim(scalar_string($input['contact_email'] ?? ''));
        if ($name === '' || strlen($name) > 150) {
            $errors['name'] = 'Enter a charity name of up to 150 characters.';
        }
        if ($registration === '' || strlen($registration) > 80) {
            $errors['registration_no'] = 'Enter a registration number of up to 80 characters.';
        } else {
            $stmt = db()->prepare(
                'SELECT charity_id FROM charities WHERE registration_no = :value AND charity_id <> :id'
            );
            $stmt->execute([':value' => $registration, ':id' => $id ?? 0]);
            if ($stmt->fetch()) {
                $errors['registration_no'] = 'That registration number is already in use.';
            }
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120) {
            $errors['contact_email'] = 'Enter a valid contact email address.';
        }
    } elseif ($entity === 'campaigns') {
        $title = trim(scalar_string($input['title'] ?? ''));
        $target = filter_var($input['target_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $charityId = filter_var($input['charity_id'] ?? null, FILTER_VALIDATE_INT);
        $endDate = scalar_string($input['end_date'] ?? '');
        if ($title === '' || strlen($title) > 180) {
            $errors['title'] = 'Enter a campaign title of up to 180 characters.';
        }
        if ($target === false || $target <= 0 || $target > 999999999) {
            $errors['target_amount'] = 'Target must be a positive amount.';
        }
        if ($charityId === false || $charityId < 1) {
            $errors['charity_id'] = 'Select a charity.';
        } else {
            $stmt = db()->prepare('SELECT charity_id FROM charities WHERE charity_id = :id');
            $stmt->execute([':id' => $charityId]);
            if (!$stmt->fetch()) {
                $errors['charity_id'] = 'Select an existing charity.';
            }
        }
        $date = DateTime::createFromFormat('Y-m-d', $endDate);
        if (!$date || $date->format('Y-m-d') !== $endDate) {
            $errors['end_date'] = 'Enter a valid end date.';
        }
    } elseif ($entity === 'donations') {
        $amount = filter_var($input['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $campaignId = filter_var($input['campaign_id'] ?? null, FILTER_VALIDATE_INT);
        $donor = trim(scalar_string($input['donor_name'] ?? ''));
        if ($amount === false || $amount <= 0 || $amount > 999999999) {
            $errors['amount'] = 'Donation must be a positive amount.';
        }
        if ($campaignId === false || $campaignId < 1) {
            $errors['campaign_id'] = 'Select a campaign.';
        } else {
            $stmt = db()->prepare('SELECT campaign_id FROM campaigns WHERE campaign_id = :id');
            $stmt->execute([':id' => $campaignId]);
            if (!$stmt->fetch()) {
                $errors['campaign_id'] = 'Select an existing campaign.';
            }
        }
        if ($donor === '' || strlen($donor) > 100) {
            $errors['donor_name'] = 'Enter a donor name of up to 100 characters.';
        }
    }
    return $errors;
}
