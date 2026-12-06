<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDatabaseName() !== 'yoke_ppsi_uji') {
    fwrite(STDERR, "Pengujian dibatalkan: database aktif harus yoke_ppsi_uji.\n");
    exit(2);
}

$query = stream_get_contents(STDIN);

try {
    if (preg_match('/^\s*(SELECT|SHOW|EXPLAIN|DESCRIBE)\b/i', $query)) {
        foreach (DB::select($query) as $row) {
            fwrite(STDOUT, implode("\t", array_map(
                static fn ($value): string => $value === null ? 'NULL' : (string) $value,
                (array) $row,
            ))."\n");
        }
    } else {
        DB::unprepared($query);
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
