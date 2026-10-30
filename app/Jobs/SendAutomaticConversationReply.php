<?php

namespace App\Jobs;

use App\Services\AutomaticConversationReply;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendAutomaticConversationReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 75;

    public function __construct(public int $runId)
    {
        $this->onConnection('database')->onQueue('ai-replies')->beforeCommit();
    }

    public function handle(AutomaticConversationReply $replies): void
    {
        $replies->process($this->runId);
    }
}
