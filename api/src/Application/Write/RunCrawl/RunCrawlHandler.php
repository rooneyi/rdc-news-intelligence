<?php

declare(strict_types=1);

namespace App\Application\Write\RunCrawl;

use App\Crawler\CrawlRunner;
use App\Domain\Crawl\CrawlJob;
use App\Domain\Crawl\CrawlJobRepository;

final class RunCrawlHandler
{
    public function __construct(
        private readonly CrawlJobRepository $jobs,
        private readonly CrawlRunner $runner,
    ) {
    }

    /**
     * @return array{status: string, job?: array<string, mixed>, error?: string}
     */
    public function __invoke(RunCrawlCommand $command): array
    {
        if ($this->jobs->hasRunning()) {
            return ['status' => 'busy', 'error' => 'Un crawl est déjà en cours.'];
        }

        $job = CrawlJob::start($command->limit);
        $this->jobs->save($job);

        try {
            $result = $this->runner->run($command->limit, $command->sourceId);
            $job->complete($result['saved'], $result['skipped'], $result['note'] ?? null);
            $this->jobs->save($job);
        } catch (\Throwable $e) {
            $job->fail($e->getMessage());
            $this->jobs->save($job);

            return [
                'status' => 'failed',
                'error' => $e->getMessage(),
                'job' => $this->serialize($job),
            ];
        }

        return ['status' => 'completed', 'job' => $this->serialize($job)];
    }

    /** @return array<string, mixed> */
    private function serialize(CrawlJob $job): array
    {
        return [
            'id' => $job->id(),
            'status' => $job->status(),
            'limit' => $job->limit(),
            'saved' => $job->saved(),
            'skipped' => $job->skipped(),
            'note' => $job->note(),
            'startedAt' => $job->startedAt()->format(\DateTimeInterface::ATOM),
            'endedAt' => $job->endedAt()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
