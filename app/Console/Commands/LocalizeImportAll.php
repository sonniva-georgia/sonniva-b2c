<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class LocalizeImportAll extends Command
{
    protected $signature = 'localize:import-all';

    protected $description = 'Import every committed translation file in database/localization, in the right order';

    /**
     * Later item-name batches override earlier ones, so the order matters.
     *
     * @var array<int, array{0: string, 1: array<string, string>}>
     */
    private const FILES = [
        ['database/localization/categories.json', []],
        ['database/localization/dictionary.json', []],
        ['database/localization/items_name_batch1.json', ['--type' => 'items', '--field' => 'name']],
        ['database/localization/items_name_batch2_auto.json', ['--type' => 'items', '--field' => 'name']],
        ['database/localization/items_name_batch3_hand.json', ['--type' => 'items', '--field' => 'name']],
        ['database/localization/items_name_batch4_hand.json', ['--type' => 'items', '--field' => 'name']],
        ['database/localization/items_name_batch5.json', ['--type' => 'items', '--field' => 'name']],
        ['database/localization/item_descriptions.json', ['--type' => 'item-descriptions']],
    ];

    public function handle(): int
    {
        foreach (self::FILES as [$file, $options]) {
            $status = $this->call('localize:import', ['file' => $file, '--review' => true, ...$options]);

            if ($status !== self::SUCCESS) {
                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
