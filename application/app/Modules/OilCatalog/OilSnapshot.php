<?php

namespace App\Modules\OilCatalog;

use DateTimeImmutable;
use Generator;
use PDO;
use RuntimeException;
use ZipArchive;

final class OilSnapshot
{
    public const SCOPE = '671f8faa9b095449205ec536';

    /** Only named data files are opened; archive paths are never used as destination paths. */
    public function rows(string $archive, int $maxMib = 1024): Generator
    {
        if (preg_match('~^(?:[a-z][a-z0-9+.\-]*://|[/\\\\]{2})~i', $archive)
            || ! ($path = realpath($archive)) || ! is_file($path) || filesize($path) > $maxMib * 1048576) {
            throw new RuntimeException('Expected a local review ZIP.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Cannot open review ZIP.');
        }
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'oil-catalog-'.getmypid().'-'.bin2hex(random_bytes(16));
        if (! mkdir($dir, 0700)) {
            $zip->close();
            throw new RuntimeException('Cannot create private temporary directory.');
        }
        $file = $dir.DIRECTORY_SEPARATOR.'source.db';
        // Never retain private data or Windows file handles through exception trace arguments.
        $previousTraceArgs = ini_set('zend.exception_ignore_args', '1');
        try {
            $files = [];
            $roots = [];
            if ($zip->numFiles > 100) {
                throw new RuntimeException('Unexpected archive structure.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (! preg_match('~^(eni-review-\d{8}T\d{6}Z)/(eni\.sqlite3|manifest\.json|SHA256SUMS\.txt)$~D', $stat['name'], $match)) {
                    continue;
                }
                $roots[$match[1]] = true;
                $key = $match[2];
                if (isset($files[$key]) || $stat['size'] < 1 || $stat['size'] > ($key === 'eni.sqlite3' ? $maxMib * 1048576 : 65536)) {
                    throw new RuntimeException('Invalid or duplicate archive member.');
                }
                $files[$key] = $stat;
            }
            if (count($roots) !== 1 || count($files) !== 3) {
                throw new RuntimeException('Missing review package data.');
            }
            $checksums = $zip->getFromIndex($files['SHA256SUMS.txt']['index'], 65536);
            $manifestText = $zip->getFromIndex($files['manifest.json']['index'], 65536);
            $this->verifyHash($checksums, 'manifest.json', hash('sha256', $manifestText));
            $manifest = json_decode($manifestText, true, flags: JSON_THROW_ON_ERROR);
            if (($manifest['format_version'] ?? null) !== 1 || ($manifest['schema_version'] ?? null) !== 2) {
                throw new RuntimeException('Unsupported review format.');
            }
            if (disk_free_space($dir) < $files['eni.sqlite3']['size'] + 256 * 1048576) {
                throw new RuntimeException('Insufficient private temporary disk space.');
            }
            $in = $zip->getStream($files['eni.sqlite3']['name']);
            $out = fopen($file, 'xb');
            if (! $out || ! $in) {
                throw new RuntimeException('Cannot open snapshot streams.');
            }
            try {
                $written = stream_copy_to_stream($in, $out, $files['eni.sqlite3']['size'] + 1);
                if ($written !== $files['eni.sqlite3']['size']) {
                    throw new RuntimeException('Incomplete snapshot member.');
                }
            } finally {
                fclose($out);
                fclose($in);
            }
            $this->verifyHash($checksums, 'eni.sqlite3', hash_file('sha256', $file));
            $source = new PDO('sqlite:'.$file, options: [
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $source->exec('PRAGMA trusted_schema=OFF');
            $source->exec('PRAGMA query_only=ON');
            // Older SQLite JSON1 builds don't flag json_valid() as safe in a CHECK.
            // Provide exactly its one-argument JSON predicate on this connection. It
            // reads only the argument, with no I/O, other queries or mutable state.
            // SQLITE_INNOCUOUS (0x200000) is part of SQLite's public function flag ABI.
            $source->sqliteCreateFunction('json_valid', static fn ($json) => $json === null
                ? null : (int) json_validate((string) $json), 1, PDO::SQLITE_DETERMINISTIC | 0x200000);
            yield from $this->read($source, $manifest);
        } finally {
            unset($source);
            $zip->close();
            if (is_file($file)) {
                unlink($file);
            }
            rmdir($dir);
            if ($previousTraceArgs !== false) {
                ini_set('zend.exception_ignore_args', $previousTraceArgs);
            }
        }
    }

    private function verifyHash(string $list, string $name, string $actual): void
    {
        if (preg_match_all('/^([0-9a-f]{64})  '.preg_quote($name, '/').'\r?$/m', $list, $m) !== 1
            || ! hash_equals($m[1][0], $actual)) {
            throw new RuntimeException('Review checksum mismatch.');
        }
    }

    private function read(PDO $db, array $manifest): Generator
    {
        $tables = $db->query("SELECT name FROM pragma_table_list WHERE schema='main' AND type='table'")->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff(['scopes', 'vehicles', 'responses'], $tables)
            || $db->query("SELECT 1 FROM pragma_table_list WHERE type IN ('virtual','shadow') LIMIT 1")->fetchColumn()
            || (int) $db->query('PRAGMA user_version')->fetchColumn() !== 2
            || $db->query('PRAGMA integrity_check(1)')->fetchColumn() !== 'ok'
            || $db->query('PRAGMA foreign_key_check')->fetch() !== false) {
            throw new RuntimeException('Invalid SQLite schema or integrity checks.');
        }
        $scopes = $db->query('SELECT id, dataset, language, category_id FROM scopes')->fetchAll();
        if ($scopes !== [['id' => self::SCOPE, 'dataset' => 'default', 'language' => 'en', 'category_id' => 1]]) {
            throw new RuntimeException('Expected the configured English passenger-car scope.');
        }
        foreach (['vehicles', 'responses'] as $table) {
            $count = (int) $db->query("SELECT count(*) FROM $table")->fetchColumn();
            $scoped = $db->prepare("SELECT count(*) FROM $table WHERE scope = ?");
            $scoped->execute([self::SCOPE]);
            if ($count !== ($manifest['counts']['tables'][$table] ?? null) || $count !== (int) $scoped->fetchColumn()
                || $count > 500000 || ($table === 'vehicles' && $count === 0)) {
                throw new RuntimeException('Snapshot count or scope mismatch.');
            }
        }
        // Validate the fixed-width UTC key before sorting (also for superseded responses).
        foreach ($db->query('SELECT captured_at FROM responses') as $r) {
            $this->stamp($r['captured_at']);
        }
        $sql = <<<'SQL'
            SELECT v.type_id, v.make_id, v.model_id, v.make_name, v.model_name, v.type_name,
                   v.selector_json, v.updated_at, r.captured_at, r.id AS source_response_id,
                   r.status AS response_status, r.response_json, r.checks_json, r.components_count
            FROM vehicles v LEFT JOIN responses r ON r.id = (
                SELECT rr.id FROM responses rr WHERE rr.scope=v.scope AND rr.type_id=v.type_id
                ORDER BY rr.captured_at DESC, rr.id DESC LIMIT 1
            ) ORDER BY v.type_id
            SQL;
        foreach ($db->query($sql) as $r) {
            $selector = json_decode($r['selector_json'], true, flags: JSON_THROW_ON_ERROR);
            foreach (['make', 'model', 'type'] as $level) {
                if (! is_int($r[$level.'_id']) || $r[$level.'_id'] <= 0 || ($selector[$level]['id'] ?? null) !== $r[$level.'_id']) {
                    throw new RuntimeException('Selector identity mismatch.');
                }
            }
            $details = OilCard::details($r, $r);
            yield [
                'id' => self::SCOPE.':'.$r['type_id'],
                'make_id' => $r['make_id'],
                'model_id' => $r['model_id'],
                'make_name' => OilCard::label($r['make_name']),
                'model_name' => $this->modelLabel($r['model_name'], $selector['model']),
                'type_name' => OilCard::label($r['type_name']),
                'year_start' => $this->number($selector['type']['yearStart'] ?? null),
                'year_end' => $this->number($selector['type']['yearEnd'] ?? null),
                'power_kw' => $this->number($selector['type']['powerKW'] ?? null),
                'selector_updated_at' => $this->stamp($r['updated_at']),
                'captured_at' => $r['captured_at'] === null ? null : $this->stamp($r['captured_at']),
                'source_response_id' => $r['source_response_id'],
                ...$details,
            ];
        }
    }

    private function modelLabel(string $name, array $model): string
    {
        $label = OilCard::label($name);
        $code = $model['code'] ?? '';
        if ($code !== '') {
            $code = OilCard::label($code);
            if (strcasecmp($code, $label) !== 0) {
                $label .= ' · '.$code;
            }
        }
        $start = $this->number($model['yearStart'] ?? null);
        $end = $this->number($model['yearEnd'] ?? null);
        if ($start !== null || $end !== null) {
            $label .= ' ('.($start ?? '…').'–'.($end ?? '…').')';
        }

        return OilCard::label($label);
    }

    private function number(mixed $number): ?int
    {
        if ($number === 0 || $number === null) {
            return null;
        }
        if (! is_int($number) || $number < 0 || $number > 65535) {
            throw new RuntimeException('Invalid selector specification.');
        }

        return $number;
    }

    private function stamp(string $raw): string
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.uP', $raw);
        if (! $time || ! str_ends_with($raw, '+00:00') || $time->format('Y-m-d\TH:i:s.uP') !== $raw) {
            throw new RuntimeException('Expected a canonical UTC source timestamp.');
        }

        return $time->format('Y-m-d\TH:i:s.u\Z');
    }
}
