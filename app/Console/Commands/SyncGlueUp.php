<?php

namespace App\Console\Commands;

use App\Services\GlueUp\GlueUpClient;
use App\Services\GlueUp\GlueUpSync;
use Illuminate\Console\Command;

class SyncGlueUp extends Command
{
    protected $signature = 'acpm:glueup-sync';

    protected $description = 'Copy members and events from Glue Up';

    public function handle(GlueUpClient $client, GlueUpSync $sync): int
    {
        if (! $client->configured()) {
            return self::SUCCESS;
        }
        $result = $sync->run();
        $this->line(json_encode($result));

        return $result['errors'] ? self::FAILURE : self::SUCCESS;
    }
}
