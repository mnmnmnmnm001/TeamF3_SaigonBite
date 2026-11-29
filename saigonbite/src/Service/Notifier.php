<?php
declare(strict_types=1);

namespace SaigonBite\Service;

/** Collects the messages that would be sent to customers and kitchens. */
final class Notifier
{
    /** @var array<int,array{0:string,1:string}> */
    public array $messages = [];

    public function notify(string $recipient, string $message): void
    {
        $this->messages[] = [$recipient, $message];
    }
}
