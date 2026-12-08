<?php

namespace WPLekhak\Laravel\Console;

use Illuminate\Console\Command;
use WPLekhak\Laravel\Setup\SchemaInspector;

/** Is everything ready to receive articles? */
class CheckCommand extends Command
{
    protected $signature = 'wplekhak:check';

    protected $description = 'Check that this site is ready to receive WPLekhak articles';

    public function handle(SchemaInspector $inspector): int
    {
        $this->components->twoColumnDetail('Saves into', (string) (config('wplekhak.handler') ?: config('wplekhak.model')));
        $this->components->twoColumnDetail('Fields', implode(', ', array_keys(array_filter((array) config('wplekhak.fields')))));
        $this->components->twoColumnDetail('Receives at', url(trim((string) config('wplekhak.routes.prefix', 'api/wplekhak'), '/').'/posts'));

        $problems = $inspector->problems();
        if (! $problems) {
            $this->components->info('Ready: WPLekhak can publish to this site.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->components->error($problem);
        }

        return self::FAILURE;
    }
}
