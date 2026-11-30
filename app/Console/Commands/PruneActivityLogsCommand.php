<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

/** Deletes activity log lines older than the retention period (default 5 years). */
class PruneActivityLogsCommand extends Command
{
    protected $signature = 'activity-logs:prune
        {--years=5 : simpan log sebanyak tahun ini, yang lebih tua dihapus}
        {--execute : benar-benar hapus (tanpa ini hanya pratinjau)}';

    protected $description = 'Hapus log aktivitas yang lebih tua dari masa simpan (default 5 tahun)';

    public function handle(): int
    {
        $years = (int) $this->option('years');
        if ($years < 1) {
            $this->error('--years minimal 1.');

            return self::FAILURE;
        }

        $cutoff = now()->subYears($years)->startOfDay();
        $query = ActivityLog::query()->where('created_at', '<', $cutoff);
        $count = $query->count();

        $this->info('Log lebih tua dari '.$cutoff->format('d M Y').' ('.$years.' tahun): '.number_format($count, 0, ',', '.').' baris.');
        if (! $this->option('execute')) {
            $this->line('Pratinjau saja. Tambahkan --execute untuk menghapus.');

            return self::SUCCESS;
        }

        $deleted = 0;
        do {
            $batch = ActivityLog::query()->where('created_at', '<', $cutoff)->limit(5000)->delete();
            $deleted += $batch;
        } while ($batch > 0);

        $this->info(number_format($deleted, 0, ',', '.').' baris dihapus.');

        return self::SUCCESS;
    }
}
