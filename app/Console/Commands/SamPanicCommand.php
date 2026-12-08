<?php

namespace App\Console\Commands;

use App\Actions\PanicSam;
use Illuminate\Console\Command;

class SamPanicCommand extends Command
{
    protected $signature = 'sam:panic {--reason=Interruptor de emergencia : Motivo que queda en los borradores rechazados}';

    protected $description = 'Emergency switch: puts Sam in read only and rejects every pending draft.';

    public function handle(PanicSam $panic): int
    {
        $reason = $this->option('reason');

        $panic->handle(null, is_string($reason) ? $reason : '');

        $this->components->warn('Sam is read only again and its pending drafts were rejected.');

        return self::SUCCESS;
    }
}
