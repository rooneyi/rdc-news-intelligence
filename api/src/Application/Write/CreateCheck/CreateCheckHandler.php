<?php

declare(strict_types=1);

namespace App\Application\Write\CreateCheck;

use App\Domain\Check\CheckRequest;
use App\Domain\Check\CheckStore;
use App\Domain\Port\MlClientInterface;
use Symfony\Component\HttpFoundation\Response;

final class CreateCheckHandler
{
    public function __construct(
        private readonly CheckStore $checks,
        private readonly MlClientInterface $mlClient,
    ) {
    }

    public function __invoke(CreateCheckCommand $command): Response
    {
        $check = CheckRequest::create($command->query, $command->channel);
        $this->checks->save($check);

        return $this->mlClient->streamCheck(
            $check->query(),
            $command->topK,
            $command->channel->value,
            $command->provinces,
            $command->themes,
        );
    }
}
