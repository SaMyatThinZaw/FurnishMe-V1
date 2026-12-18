<?php

declare(strict_types=1);

require_once __DIR__ . '/catalogue_import.php';
require_once __DIR__ . '/catalogue_text.php';
require_once __DIR__ . '/category_validation.php';

const CATEGORY_CSV_HEADER = ['slug', 'name_en', 'name_my', 'description_en', 'description_my'];

/** Canonical v3 categories.slug collation is also used for comparisons between input rows. */
function category_csv_conflicts(PDO $pdo, array $slugs): array
{
    if ($slugs === []) {
        return [];
    }
    $parameters = [];
    $values = [];
    foreach ($slugs as $index => $slug) {
        $values[] = 'SELECT ? AS row_index, CONVERT(? USING utf8mb4) COLLATE utf8mb4_general_ci AS slug';
        array_push($parameters, $index, $slug);
    }
    $statement = $pdo->prepare('SELECT row_index, (COUNT(*) OVER (PARTITION BY input.slug) > 1) AS repeated,
        EXISTS (SELECT 1 FROM categories c WHERE c.slug = input.slug) AS occupied
        FROM (' . implode(' UNION ALL ', $values) . ') AS input');
    $statement->execute($parameters);
    $conflicts = [];
    foreach ($statement as $row) {
        if ((int) $row['repeated'] === 1) {
            $conflicts[(int) $row['row_index']][] = 'csv_duplicate';
        }
        if ((int) $row['occupied'] === 1) {
            $conflicts[(int) $row['row_index']][] = 'csv_existing';
        }
    }
    return $conflicts;
}

function category_csv_validate(PDO $pdo, array $records): array
{
    $rows = $slugs = $errors = [];
    foreach ($records as $index => $record) {
        $fields = $record['fields'];
        $slug = trim($fields['slug']);
        [$text, $textErrors] = catalogue_normalize_text($fields, true);
        foreach ($textErrors as $field => $message) {
            $errors[$index][] = 'csv_invalid_' . $field;
        }
        // The nonempty placeholder isolates the shared manual validator's slug rules.
        if (category_validation_error('Category', $slug, '') !== null) {
            $errors[$index][] = 'csv_invalid_slug';
        } else {
            $slugs[$index] = $slug;
        }
        $rows[$index] = ['slug' => $slug] + $text;
    }
    foreach (category_csv_conflicts($pdo, $slugs) as $index => $conflicts) {
        $errors[$index] = [...($errors[$index] ?? []), ...$conflicts];
    }
    return ['rows' => $rows, 'errors' => $errors];
}

function category_csv_insert(PDO $pdo, array $rows): void
{
    if (category_csv_conflicts($pdo, array_column($rows, 'slug')) !== []) {
        throw new CatalogueImportConflict();
    }
    usort($rows, static fn (array $a, array $b): int => strcmp($a['slug'], $b['slug']));
    $insert = $pdo->prepare('INSERT INTO categories (slug, name_en, name_my, description_en, description_my)
        VALUES (:slug, :name_en, :name_my, :description_en, :description_my)');
    foreach ($rows as $row) {
        $insert->execute($row);
    }
}
