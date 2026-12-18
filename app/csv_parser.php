<?php

declare(strict_types=1);

const CSV_MAX_BYTES = 1048576;
const CSV_MAX_RECORDS = 500;

final class CsvInputError extends RuntimeException
{
    public function __construct(string $key, public readonly int $record = 0, public readonly int $physicalLine = 0)
    {
        parent::__construct($key);
    }
}

/** Return logical record locations and fields without coercing identifiers to numbers. */
function csv_parse(string $bytes, array $header): array
{
    if (strlen($bytes) > CSV_MAX_BYTES) {
        throw new CsvInputError('csv_file_size');
    }
    if (str_contains($bytes, "\0") || preg_match('//u', $bytes) !== 1) {
        throw new CsvInputError('csv_encoding');
    }
    if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
        $bytes = substr($bytes, 3);
    }
    $bytes = str_replace("\r\n", "\n", $bytes);
    $records = [];
    $seenHeader = false;
    $line = 1;
    $length = strlen($bytes);
    $offset = 0;
    while ($offset < $length) {
        if ($bytes[$offset] === "\n") {
            $offset++;
            $line++;
            continue;
        }
        $start = $line;
        $record = $seenHeader ? count($records) + 1 : 0;
        if ($record > CSV_MAX_RECORDS) {
            throw new CsvInputError('csv_record_limit', $record, $start);
        }
        $fields = [];
        do {
            if (count($fields) >= count($header)) {
                throw new CsvInputError($seenHeader ? 'csv_fields' : 'csv_header', $record, $start);
            }

            if (($bytes[$offset] ?? '') === '"') {
                $offset++;
                $value = '';
                while (true) {
                    $quote = strpos($bytes, '"', $offset);
                    if ($quote === false) {
                        throw new CsvInputError('csv_quotes', $record, $start);
                    }
                    $part = substr($bytes, $offset, $quote - $offset);
                    $line += substr_count($part, "\n");
                    $value .= $part;
                    $offset = $quote + 1;
                    if (($bytes[$offset] ?? '') !== '"') {
                        break;
                    }
                    $value .= '"';
                    $offset++;
                }
            } else {
                $size = strcspn($bytes, ",\"\n\r", $offset);
                $value = substr($bytes, $offset, $size);
                $offset += $size;
            }
            $separator = $bytes[$offset] ?? '';
            if (!in_array($separator, ['', ',', "\n"], true) || str_contains($value, "\r")) {
                throw new CsvInputError('csv_quotes', $record, $start);
            }
            $fields[] = $value;
            $offset++;
        } while ($separator === ',');
        $line++;

        if (!$seenHeader || $fields === $header) {
            if ($fields !== $header || $seenHeader) {
                throw new CsvInputError('csv_header', $record, $start);
            }
            $seenHeader = true;
            continue;
        }
        if (count($fields) !== count($header)) {
            throw new CsvInputError('csv_fields', $record, $start);
        }
        $records[] = ['record' => $record, 'line' => $start, 'fields' => array_combine($header, $fields)];
    }
    if ($records === []) {
        throw new CsvInputError('csv_empty');
    }
    return $records;
}

function csv_read_upload(array $files): string
{
    $file = $files['csv'] ?? null;
    if (count($files) !== 1 || !is_array($file) || !is_int($file['error'] ?? null)
        || !is_string($file['tmp_name'] ?? null)) {
        throw new CsvInputError('csv_upload_error');
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        throw new CsvInputError('csv_file_size');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new CsvInputError('csv_upload_error');
    }
    $bytes = @file_get_contents($file['tmp_name'], false, null, 0, CSV_MAX_BYTES + 1);
    if ($bytes === false) {
        throw new CsvInputError('csv_upload_error');
    }
    return $bytes;
}
