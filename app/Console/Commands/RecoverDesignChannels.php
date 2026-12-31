<?php

namespace App\Console\Commands;

use App\Models\DesignVariant;
use App\Models\Machine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RecoverDesignChannels extends Command
{
    protected $signature = 'designs:recover-channels {machine : Machine public ID}
        {--design= : Limit recovery to one public design ID}
        {--apply : Save the recovered counts}';

    protected $description = 'Recover missing sequin and bead counts from saved machine-screen text for one machine';

    public function handle(): int
    {
        $machine = Machine::where('public_id', $this->argument('machine'))->first();
        if (! $machine) {
            $this->error('Machine not found.');

            return self::FAILURE;
        }

        $apply = $this->option('apply');
        $this->info(($apply ? 'Applying' : 'Preview only').' · '.$machine->name.' ('.$machine->public_id.')');
        $checked = $changed = $unresolved = 0;
        $variants = DesignVariant::query()
            ->where('specification_mode', 'design_property')
            ->whereHas('design', fn ($design) => $design->listed()
                ->when($this->option('design') !== null, fn ($query) => $query->where('public_id', $this->option('design')))
                ->where(fn ($query) => $query
                    ->where('machine_id', $machine->id)
                    ->orWhere(fn ($legacy) => $legacy->whereNull('machine_id')
                        ->whereHas('machineType', fn ($type) => $type->where('machine_id', $machine->id)))));

        $variants->chunkById(100, function ($batch) use ($apply, &$checked, &$changed, &$unresolved) {
            foreach ($batch as $variant) {
                $checked++;
                $data = $variant->machine_screen_data;
                $text = $data['values']['rawVisibleText'] ?? '';
                if (is_string($text)) {
                    // Some extraction responses contain literal escape sequences in the saved text.
                    $text = str_replace(['\r\n', '\n', '\r'], "\n", $text);
                }
                $recovered = [];
                foreach (['sequinUsed' => 'Sequin', 'beadUsed' => 'Bead'] as $key => $label) {
                    if (isset($data['values'][$key])) {
                        continue;
                    }
                    $counts = is_string($text) ? $this->readCounts($text, $label) : null;
                    if ($counts === null) {
                        $unresolved++;
                        continue;
                    }
                    $data['values'][$key] = $counts;
                    $recovered[] = $label.' '.array_sum($counts);
                }
                if (! $recovered) {
                    continue;
                }
                if ($apply && ! DB::transaction(function () use ($variant, $data) {
                    $current = DesignVariant::lockForUpdate()->find($variant->id);
                    if (! $current || $current->getRawOriginal('machine_screen_data') !== $variant->getRawOriginal('machine_screen_data')) {
                        return false;
                    }

                    return $current->update(['machine_screen_data' => $data]);
                })) {
                    $this->warn("Variant {$variant->id} changed during recovery. Skipped.");
                    continue;
                }
                $changed++;
                $this->line("Variant {$variant->id}: ".implode(', ', $recovered));
            }
        });

        $this->info("Checked {$checked} variants. ".($apply ? 'Updated' : 'Recoverable').": {$changed}. Missing or unreadable rows: {$unresolved}.");

        return self::SUCCESS;
    }

    private function readCounts(string $text, string $label): ?array
    {
        if (preg_match_all('/\b'.$label.'\s+Used\s*[:：]?\s*([^\r\n]+)/i', $text, $rows) !== 1) {
            return null;
        }
        $counts = [];
        foreach (preg_split('/\s*[;·,]\s*/u', trim($rows[1][0])) as $entry) {
            if (! preg_match('/^([A-H])\s*[-:]\s*([0-9]{1,10})$/i', $entry, $match)) {
                return null;
            }
            $channel = strtoupper($match[1]);
            if (isset($counts[$channel])) {
                return null;
            }
            $counts[$channel] = (int) $match[2];
        }

        return count($counts) === 8 ? $counts : null;
    }
}
