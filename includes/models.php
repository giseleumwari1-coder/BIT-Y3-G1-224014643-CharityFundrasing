<?php
declare(strict_types=1);

function find_user_by_login(string $login): ?array
{
    $stmt = db()->prepare(
        'SELECT user_id, username, email, password_hash, role
         FROM users WHERE username = :username OR email = :email LIMIT 1'
    );
    $stmt->execute([':username' => $login, ':email' => $login]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function list_campaigns(string $search = ''): array
{
    $sql = 'SELECT c.campaign_id, c.charity_id, c.title, c.target_amount, c.end_date,
                   ch.name AS charity_name,
                   COALESCE(SUM(d.amount), 0) AS raised_amount
            FROM campaigns c
            INNER JOIN charities ch ON ch.charity_id = c.charity_id
            LEFT JOIN donations d ON d.campaign_id = c.campaign_id';
    $params = [];
    if ($search !== '') {
        $sql .= ' WHERE c.title LIKE :title_search OR ch.name LIKE :charity_search';
        $params[':title_search'] = '%' . $search . '%';
        $params[':charity_search'] = '%' . $search . '%';
    }
    $sql .= ' GROUP BY c.campaign_id, c.charity_id, c.title, c.target_amount, c.end_date, ch.name
              ORDER BY c.end_date ASC, c.campaign_id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function list_records(string $entity, ?array $user = null): array
{
    switch ($entity) {
        case 'users':
            return db()->query(
                'SELECT user_id, username, email, role, created_at FROM users ORDER BY user_id DESC'
            )->fetchAll();
        case 'charities':
            return db()->query(
                'SELECT charity_id, name, registration_no, contact_email FROM charities ORDER BY name'
            )->fetchAll();
        case 'campaigns':
            return list_campaigns();
        case 'donations':
            if ($user !== null && $user['role'] !== 'admin') {
                $stmt = db()->prepare(
                    'SELECT d.donation_id, d.campaign_id, d.donor_name, d.amount, d.donated_at,
                            c.title AS campaign_title
                     FROM donations d INNER JOIN campaigns c ON c.campaign_id = d.campaign_id
                     WHERE d.donor_name = :donor_name ORDER BY d.donated_at DESC'
                );
                $stmt->execute([':donor_name' => $user['username']]);
                return $stmt->fetchAll();
            }
            return db()->query(
                'SELECT d.donation_id, d.campaign_id, d.donor_name, d.amount, d.donated_at,
                        c.title AS campaign_title
                 FROM donations d INNER JOIN campaigns c ON c.campaign_id = d.campaign_id
                 ORDER BY d.donated_at DESC'
            )->fetchAll();
    }
    return [];
}

function find_record(string $entity, int $id): ?array
{
    $queries = [
        'users' => 'SELECT user_id, username, email, role FROM users WHERE user_id = :id',
        'charities' => 'SELECT charity_id, name, registration_no, contact_email FROM charities WHERE charity_id = :id',
        'campaigns' => 'SELECT campaign_id, charity_id, title, target_amount, end_date FROM campaigns WHERE campaign_id = :id',
        'donations' => 'SELECT donation_id, campaign_id, donor_name, amount FROM donations WHERE donation_id = :id',
    ];
    if (!isset($queries[$entity])) {
        return null;
    }
    $stmt = db()->prepare($queries[$entity]);
    $stmt->execute([':id' => $id]);
    $record = $stmt->fetch();
    return $record ?: null;
}

function save_record(string $entity, array $data, ?int $id = null): int
{
    if ($entity === 'users') {
        $params = [
            ':username' => $data['username'],
            ':email' => $data['email'],
            ':role' => $data['role'],
        ];
        if ($id === null) {
            $stmt = db()->prepare(
                'INSERT INTO users (username, email, password_hash, role)
                 VALUES (:username, :email, :password_hash, :role)'
            );
            $params[':password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
            $stmt->execute($params);
            return (int)db()->lastInsertId();
        }
        $sql = 'UPDATE users SET username = :username, email = :email, role = :role';
        if ($data['password'] !== '') {
            $sql .= ', password_hash = :password_hash';
            $params[':password_hash'] = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE user_id = :id';
        $params[':id'] = $id;
        db()->prepare($sql)->execute($params);
        return $id;
    }

    if ($entity === 'charities') {
        $params = [
            ':name' => $data['name'],
            ':registration_no' => $data['registration_no'],
            ':contact_email' => $data['contact_email'],
        ];
        if ($id === null) {
            $stmt = db()->prepare(
                'INSERT INTO charities (name, registration_no, contact_email)
                 VALUES (:name, :registration_no, :contact_email)'
            );
            $stmt->execute($params);
            return (int)db()->lastInsertId();
        }
        $params[':id'] = $id;
        db()->prepare(
            'UPDATE charities SET name = :name, registration_no = :registration_no,
             contact_email = :contact_email WHERE charity_id = :id'
        )->execute($params);
        return $id;
    }

    if ($entity === 'campaigns') {
        $params = [
            ':charity_id' => $data['charity_id'],
            ':title' => $data['title'],
            ':target_amount' => $data['target_amount'],
            ':end_date' => $data['end_date'],
        ];
        if ($id === null) {
            $stmt = db()->prepare(
                'INSERT INTO campaigns (charity_id, title, target_amount, end_date)
                 VALUES (:charity_id, :title, :target_amount, :end_date)'
            );
            $stmt->execute($params);
            return (int)db()->lastInsertId();
        }
        $params[':id'] = $id;
        db()->prepare(
            'UPDATE campaigns SET charity_id = :charity_id, title = :title,
             target_amount = :target_amount, end_date = :end_date WHERE campaign_id = :id'
        )->execute($params);
        return $id;
    }

    if ($entity === 'donations') {
        $params = [
            ':campaign_id' => $data['campaign_id'],
            ':donor_name' => $data['donor_name'],
            ':amount' => $data['amount'],
        ];
        if ($id === null) {
            $stmt = db()->prepare(
                'INSERT INTO donations (campaign_id, donor_name, amount)
                 VALUES (:campaign_id, :donor_name, :amount)'
            );
            $stmt->execute($params);
            return (int)db()->lastInsertId();
        }
        $params[':id'] = $id;
        db()->prepare(
            'UPDATE donations SET campaign_id = :campaign_id, donor_name = :donor_name,
             amount = :amount WHERE donation_id = :id'
        )->execute($params);
        return $id;
    }

    throw new InvalidArgumentException('Unsupported record type.');
}

function delete_record(string $entity, int $id): bool
{
    $tables = [
        'users' => ['users', 'user_id'],
        'charities' => ['charities', 'charity_id'],
        'campaigns' => ['campaigns', 'campaign_id'],
        'donations' => ['donations', 'donation_id'],
    ];
    if (!isset($tables[$entity])) {
        throw new InvalidArgumentException('Unsupported record type.');
    }
    [$table, $key] = $tables[$entity];
    $stmt = db()->prepare("DELETE FROM {$table} WHERE {$key} = :id");
    $stmt->execute([':id' => $id]);
    return $stmt->rowCount() === 1;
}

function charity_options(): array
{
    return db()->query('SELECT charity_id, name FROM charities ORDER BY name')->fetchAll();
}

function campaign_options(): array
{
    return db()->query('SELECT campaign_id, title FROM campaigns ORDER BY title')->fetchAll();
}
