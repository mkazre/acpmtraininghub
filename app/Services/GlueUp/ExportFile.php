<?php

namespace App\Services\GlueUp;

use OpenSpout\Reader\XLSX\Reader;

/** Reads an Excel export from Glue Up: one header row, a second one for grouped columns (Title: Mr, Mrs, Miss, Ms), then the records. */
class ExportFile
{
    /** @param array<int, array<string, mixed>> $rows */
    private function __construct(public string $type, public array $rows) {}

    public static function read(string $path): self
    {
        $reader = new Reader;
        $header = null;
        $rows = [];
        try {
            $reader->open($path);
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();
                    if ($header === null) {
                        $header = self::names($cells);

                        continue;
                    }
                    $record = [];
                    foreach ($header as $i => $name) {
                        $value = $cells[$i] ?? null;
                        $record[$name] = is_string($value) ? trim($value) : $value;
                    }
                    $rows[] = $record;
                }
                break; // the records are on the first sheet
            }
        } catch (\Throwable $e) {
            report($e);
            throw new GlueUpException('This file could not be read. Please use the Excel file (.xlsx) exactly as Glue Up made it.');
        } finally {
            rescue(fn () => $reader->close(), null, false);
        }

        $has = array_flip($header ?? []);
        $type = match (true) {
            isset($has['contact_id'], $has['expiration_date']) => 'members',
            isset($has['company_id'], $has['company_name']) => 'companies',
            isset($has['contact_id'], $has['email_address']) => 'contacts',
            default => throw new GlueUpException('One of the files is not a contacts, companies or members export from Glue Up.'),
        };
        // Rows without a Glue Up number are the second header row and empty lines
        $id = $type === 'companies' ? 'company_id' : 'contact_id';

        return new self($type, array_values(array_filter($rows, fn ($r) => is_numeric($r[$id] ?? null))));
    }

    /** "Date Created (GMT+2 Harare)" => date_created. A name used twice gets a number: membership_type, membership_type_2. */
    private static function names(array $cells): array
    {
        $names = $count = [];
        $group = null;
        $titles = ['mr', 'mrs', 'miss', 'ms'];
        foreach ($cells as $i => $cell) {
            $name = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(preg_replace('/\([^)]*\)/', '', (string) $cell))), '_');
            if ($name === 'title') {
                $group = 0;
                $name = 'title_mr';
            } elseif ($name === '' && $group !== null && isset($titles[$group + 1])) {
                $name = 'title_'.$titles[++$group];
            } else {
                $group = null;
            }
            if ($name === '') {
                continue;
            }
            $count[$name] = ($count[$name] ?? 0) + 1;
            $names[$i] = $count[$name] > 1 ? $name.'_'.$count[$name] : $name;
        }

        return $names;
    }
}
