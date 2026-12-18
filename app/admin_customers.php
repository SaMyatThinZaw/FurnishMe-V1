<?php

declare(strict_types=1);

const ADMIN_CUSTOMER_PAGE_SIZE = 20;
const ADMIN_CUSTOMER_STATUSES = ['all' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'];

function admin_customer_filters(string $search, string $status): array
{
    $where = "role = 'customer'";
    $parameters = [];
    $where .= match ($status) {
        'active' => ' AND is_active = 1',
        'inactive' => ' AND is_active <> 1',
        default => '',
    };

    if ($search !== '') {
        $term = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $parameters = ['username' => $term, 'email' => $term];
        $where .= " AND (username LIKE :username ESCAPE '!' OR email LIKE :email ESCAPE '!'";
        $id = normalize_session_account_id($search);
        if ($id !== null && $id <= 4294967295) {
            $where .= ' OR id = :id';
            $parameters['id'] = $id;
        }
        $where .= ')';
    }

    return [$where, $parameters];
}

function admin_customer_count(PDO $pdo, string $search = '', string $status = 'all'): int
{
    [$where, $parameters] = admin_customer_filters($search, $status);
    $statement = $pdo->prepare('SELECT COUNT(*) FROM users WHERE ' . $where);
    $statement->execute($parameters);

    return (int) $statement->fetchColumn();
}

function admin_customer_page(PDO $pdo, string $search, string $status, int $page): array
{
    [$where, $parameters] = admin_customer_filters($search, $status);

    // Both reads share one snapshot so concurrent registrations cannot split the count and page.
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
    $pdo->beginTransaction();
    try {
        $total = admin_customer_count($pdo, $search, $status);
        $pageCount = max(1, (int) ceil($total / ADMIN_CUSTOMER_PAGE_SIZE));
        $page = min(max(1, $page), $pageCount);
        $customers = [];

        if ($total > 0) {
            $statement = $pdo->prepare(
                'SELECT id, username, email, created_at, is_active FROM users WHERE ' . $where
                . ' ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
            );
            foreach ($parameters as $name => $value) {
                $statement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $statement->bindValue(':limit', ADMIN_CUSTOMER_PAGE_SIZE, PDO::PARAM_INT);
            $statement->bindValue(':offset', ($page - 1) * ADMIN_CUSTOMER_PAGE_SIZE, PDO::PARAM_INT);
            $statement->execute();
            $customers = $statement->fetchAll(PDO::FETCH_ASSOC);
        }

        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    return ['total' => $total, 'page' => $page, 'page_count' => $pageCount, 'customers' => $customers];
}
